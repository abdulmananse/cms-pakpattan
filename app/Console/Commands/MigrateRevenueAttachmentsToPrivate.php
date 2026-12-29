<?php

namespace App\Console\Commands;

use App\Models\RevenueComplaintAttachment;
use App\Services\Revenue\RevenueAttachmentStorage;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

class MigrateRevenueAttachmentsToPrivate extends Command
{
    protected $signature = 'revenue:migrate-attachments
        {--execute : Copy legacy public files to private storage, verify size & SHA-256 checksums, and update DB paths (default mode is dry-run)}
        {--cleanup-public : Separate explicit step to preview or remove verified legacy public files AFTER migration is reviewed}
        {--confirm : Required together with --cleanup-public to actually delete verified legacy public files}';

    protected $description = 'Safely migrate existing publicly stored Land Revenue attachments to private local storage (dry-run by default).';

    public function handle(): int
    {
        $execute = (bool) $this->option('execute');
        $cleanupPublic = (bool) $this->option('cleanup-public');
        $confirmCleanup = (bool) $this->option('confirm');

        if ($execute && $cleanupPublic) {
            $this->error('Cannot combine --execute and --cleanup-public. Run migration first, verify results, then run cleanup separately.');
            return self::FAILURE;
        }

        if ($cleanupPublic) {
            return $this->runCleanup($confirmCleanup);
        }

        return $this->runMigration($execute);
    }

    protected function runMigration(bool $execute): int
    {
        $modeLabel = $execute ? 'EXECUTE (copy + verify + DB update; originals retained)' : 'DRY-RUN (read-only; no files or DB rows modified)';
        $this->info("Land Revenue Attachments Private Storage Migration — Mode: {$modeLabel}");

        $publicDisk = Storage::disk('public');
        $localDisk = Storage::disk('local');

        $attachments = RevenueComplaintAttachment::orderBy('id')->get();

        $counts = [
            'scanned' => $attachments->count(),
            'migrated' => 0,
            'skipped' => 0,
            'missing' => 0,
            'failed' => 0,
        ];

        foreach ($attachments as $att) {
            $rawPath = (string) $att->file_path;

            // Already in private namespace
            if (RevenueAttachmentStorage::isSafePrivatePath($rawPath)) {
                if ($localDisk->exists($rawPath)) {
                    $counts['skipped']++;
                    $this->line("  [SKIP] ID={$att->id} (complaint={$att->revenue_complaint_id}, type={$att->attachment_type}) already private: {$rawPath}");
                } else {
                    $counts['missing']++;
                    $this->warn("  [MISSING] ID={$att->id} private DB path not found on local disk: {$rawPath}");
                }
                continue;
            }

            // Normalize and validate legacy path
            $legacyPath = RevenueAttachmentStorage::normalizeLegacyRelativePath($rawPath);
            if ($legacyPath === null || !RevenueAttachmentStorage::isSafeLegacyPublicPath($legacyPath)) {
                $counts['failed']++;
                $this->error("  [FAIL] ID={$att->id} unsafe or unrecognized legacy path format: {$rawPath}");
                continue;
            }

            if (!$publicDisk->exists($legacyPath)) {
                $counts['missing']++;
                $this->warn("  [MISSING] ID={$att->id} (complaint={$att->revenue_complaint_id}, type={$att->attachment_type}) source file not found on public disk: {$legacyPath}");
                continue;
            }

            // Confine source realpath inside public/revenue-matters
            $publicBaseDir = realpath($publicDisk->path(RevenueAttachmentStorage::LEGACY_PUBLIC_ROOT));
            $sourceFullPath = realpath($publicDisk->path($legacyPath));
            if (
                $publicBaseDir === false
                || $sourceFullPath === false
                || !str_starts_with($sourceFullPath, $publicBaseDir . DIRECTORY_SEPARATOR)
                || !is_file($sourceFullPath)
            ) {
                $counts['failed']++;
                $this->error("  [FAIL] ID={$att->id} source path failed realpath confinement check: {$legacyPath}");
                continue;
            }

            $sourceSize = @filesize($sourceFullPath);
            $sourceHash = @hash_file('sha256', $sourceFullPath);
            if ($sourceSize === false || $sourceHash === false) {
                $counts['failed']++;
                $this->error("  [FAIL] ID={$att->id} unable to read size/checksum for source file: {$legacyPath}");
                continue;
            }

            $destPath = $this->buildPrivateDestinationPath($att, $legacyPath);

            if (!$execute) {
                $counts['migrated']++;
                $shortHash = substr($sourceHash, 0, 12);
                $this->line("  [DRY-RUN] ID={$att->id} (complaint={$att->revenue_complaint_id}, type={$att->attachment_type}) {$legacyPath} -> {$destPath} (size={$sourceSize}, sha256={$shortHash}...)");
                continue;
            }

            $createdDestNow = false;

            try {
                // Never overwrite an existing private file with differing content
                if ($localDisk->exists($destPath)) {
                    $existingFull = realpath($localDisk->path($destPath));
                    $existingSize = $existingFull !== false ? @filesize($existingFull) : false;
                    $existingHash = $existingFull !== false ? @hash_file('sha256', $existingFull) : false;

                    if ($existingSize !== $sourceSize || $existingHash === false || !hash_equals($sourceHash, $existingHash)) {
                        $counts['failed']++;
                        $this->error("  [FAIL] ID={$att->id} destination already exists with different content (refusing to overwrite): {$destPath}");
                        continue;
                    }
                } else {
                    $readStream = $publicDisk->readStream($legacyPath);
                    if (!is_resource($readStream)) {
                        throw new \RuntimeException("Unable to open read stream for {$legacyPath}");
                    }

                    try {
                        $written = $localDisk->writeStream($destPath, $readStream);
                    } finally {
                        if (is_resource($readStream)) {
                            fclose($readStream);
                        }
                    }

                    if ($written === false) {
                        throw new \RuntimeException("Failed writing private copy to {$destPath}");
                    }

                    $createdDestNow = true;
                }

                // Verify copied file exists, is confined inside private root, and matches size + SHA-256
                $privateBaseDir = realpath($localDisk->path(RevenueAttachmentStorage::PRIVATE_ROOT));
                $destFullPath = realpath($localDisk->path($destPath));
                if (
                    $privateBaseDir === false
                    || $destFullPath === false
                    || !str_starts_with($destFullPath, $privateBaseDir . DIRECTORY_SEPARATOR)
                ) {
                    throw new \RuntimeException("Destination path failed private root confinement check: {$destPath}");
                }

                $destSize = @filesize($destFullPath);
                $destHash = @hash_file('sha256', $destFullPath);
                if ($destSize !== $sourceSize || $destHash === false || !hash_equals($sourceHash, $destHash)) {
                    throw new \RuntimeException("Verification mismatch (size/SHA-256) for {$destPath}");
                }

                // Update DB row ONLY after successful verification
                DB::transaction(function () use ($att, $destPath, $destSize, $localDisk) {
                    /** @var RevenueComplaintAttachment $locked */
                    $locked = RevenueComplaintAttachment::whereKey($att->id)->lockForUpdate()->firstOrFail();
                    $locked->file_path = $destPath;
                    if (empty($locked->file_size)) {
                        $locked->file_size = $destSize;
                    }
                    if (empty($locked->mime_type)) {
                        $locked->mime_type = $localDisk->mimeType($destPath) ?: 'application/octet-stream';
                    }
                    $locked->save();
                });

                $counts['migrated']++;
                $shortHash = substr($destHash, 0, 12);
                $this->info("  [OK] ID={$att->id} verified & updated -> {$destPath} (size={$destSize}, sha256={$shortHash}...)");
            } catch (\Throwable $e) {
                if ($createdDestNow) {
                    $localDisk->delete($destPath);
                }
                $counts['failed']++;
                $this->error("  [FAIL] ID={$att->id} error: {$e->getMessage()}");
            }
        }

        $this->newLine();
        $this->table(
            ['Metric', 'Count'],
            [
                ['Total DB records scanned', $counts['scanned']],
                [$execute ? 'Migrated & verified' : 'Eligible for migration (dry-run)', $counts['migrated']],
                ['Skipped (already private)', $counts['skipped']],
                ['Missing source files', $counts['missing']],
                ['Failed', $counts['failed']],
                ['Original public files deleted', 0],
            ]
        );

        if (!$execute && $counts['migrated'] > 0) {
            $this->comment('Dry-run complete. Re-run with --execute to copy files to private storage and update DB records.');
        } elseif ($execute && $counts['migrated'] > 0) {
            $this->comment('Original public files were intentionally retained. After verifying downloads, run `php artisan revenue:migrate-attachments --cleanup-public` to preview cleanup.');
        }

        return $counts['failed'] > 0 ? self::FAILURE : self::SUCCESS;
    }

    /**
     * Separate explicit cleanup step: removes legacy public files ONLY when
     * (1) no DB row still references them, AND
     * (2) the exact corresponding RevenueComplaintAttachment record has a deterministic
     *     migrated private copy (matching buildPrivateDestinationPath()), which is a regular
     *     file confined inside the real private root (no symlinks/escapes) with matching size + SHA-256.
     */
    protected function runCleanup(bool $confirm): int
    {
        $modeLabel = $confirm ? 'CLEANUP CONFIRMED (deleting verified legacy public files)' : 'CLEANUP DRY-RUN (preview only; pass --confirm to delete)';
        $this->info("Land Revenue Legacy Public Attachment Cleanup — Mode: {$modeLabel}");

        $publicDisk = Storage::disk('public');
        $localDisk = Storage::disk('local');

        $publicFiles = $publicDisk->exists(RevenueAttachmentStorage::LEGACY_PUBLIC_ROOT)
            ? $publicDisk->allFiles(RevenueAttachmentStorage::LEGACY_PUBLIC_ROOT)
            : [];

        $privateBaseDir = $localDisk->exists(RevenueAttachmentStorage::PRIVATE_ROOT)
            ? realpath($localDisk->path(RevenueAttachmentStorage::PRIVATE_ROOT))
            : false;

        // Collect all DB-referenced paths (both raw and normalized) and index ONLY verified,
        // confined regular private files keyed by their exact relative private file_path.
        $dbAttachments = RevenueComplaintAttachment::orderBy('id')->get();
        $referencedPublicPaths = [];
        /** @var array<string, array{attachment: RevenueComplaintAttachment, full_path: string, size: int, hash: string}> $verifiedPrivateByPath */
        $verifiedPrivateByPath = [];

        foreach ($dbAttachments as $att) {
            $raw = (string) $att->file_path;
            $referencedPublicPaths[$raw] = true;
            $norm = RevenueAttachmentStorage::normalizeLegacyRelativePath($raw);
            if ($norm !== null) {
                $referencedPublicPaths[$norm] = true;
            }

            if ($privateBaseDir === false || !RevenueAttachmentStorage::isSafePrivatePath($raw) || !$localDisk->exists($raw)) {
                continue;
            }

            $rawPrivDiskPath = $localDisk->path($raw);
            if (is_link($rawPrivDiskPath)) {
                $this->warn("  [SKIP PRIVATE SYMLINK] ID={$att->id} private path is a symlink and cannot verify cleanup: {$raw}");
                continue;
            }

            $privFull = realpath($rawPrivDiskPath);
            if (
                $privFull === false
                || !str_starts_with($privFull, $privateBaseDir . DIRECTORY_SEPARATOR)
                || !is_file($privFull)
            ) {
                $this->warn("  [SKIP PRIVATE ESCAPE] ID={$att->id} private path failed private root confinement check: {$raw}");
                continue;
            }

            $size = @filesize($privFull);
            $hash = @hash_file('sha256', $privFull);
            if ($size !== false && $hash !== false) {
                $verifiedPrivateByPath[$raw] = [
                    'attachment' => $att,
                    'full_path' => $privFull,
                    'size' => $size,
                    'hash' => $hash,
                ];
            }
        }

        $stats = [
            'scanned' => count($publicFiles),
            'eligible_or_deleted' => 0,
            'preserved_referenced' => 0,
            'preserved_unverified' => 0,
            'failed' => 0,
        ];

        $publicBaseDir = $publicDisk->exists(RevenueAttachmentStorage::LEGACY_PUBLIC_ROOT)
            ? realpath($publicDisk->path(RevenueAttachmentStorage::LEGACY_PUBLIC_ROOT))
            : false;

        foreach ($publicFiles as $pubPath) {
            if (isset($referencedPublicPaths[$pubPath])) {
                $stats['preserved_referenced']++;
                $this->warn("  [KEEP - IN DB] {$pubPath}");
                continue;
            }

            $rawPubDiskPath = $publicDisk->path($pubPath);
            if (is_link($rawPubDiskPath)) {
                $stats['failed']++;
                $this->error("  [FAIL] Public path is a symlink (refusing to process): {$pubPath}");
                continue;
            }

            $pubFull = realpath($rawPubDiskPath);
            if (
                $publicBaseDir === false
                || $pubFull === false
                || !str_starts_with($pubFull, $publicBaseDir . DIRECTORY_SEPARATOR)
                || !is_file($pubFull)
            ) {
                $stats['failed']++;
                $this->error("  [FAIL] Path failed confinement check: {$pubPath}");
                continue;
            }

            $pubSize = @filesize($pubFull);
            $pubHash = @hash_file('sha256', $pubFull);
            if ($pubSize === false || $pubHash === false) {
                $stats['failed']++;
                $this->error("  [FAIL] Unable to verify public file: {$pubPath}");
                continue;
            }

            // Identify the exact corresponding RevenueComplaintAttachment record whose
            // deterministic buildPrivateDestinationPath($att, $pubPath) matches its stored file_path.
            $matchedPrivate = null;
            foreach ($verifiedPrivateByPath as $privatePath => $entry) {
                $expectedPrivatePath = $this->buildPrivateDestinationPath($entry['attachment'], $pubPath);
                if ($privatePath !== $expectedPrivatePath) {
                    continue;
                }

                // Re-verify regular file + private root confinement + exact size & SHA-256 match
                $recheckedRawPath = $localDisk->path($privatePath);
                $recheckedRealPath = realpath($recheckedRawPath);
                if (
                    is_link($recheckedRawPath)
                    || $privateBaseDir === false
                    || $recheckedRealPath === false
                    || !str_starts_with($recheckedRealPath, $privateBaseDir . DIRECTORY_SEPARATOR)
                    || !is_file($recheckedRealPath)
                ) {
                    continue;
                }

                if ($entry['size'] === $pubSize && hash_equals($entry['hash'], $pubHash)) {
                    $matchedPrivate = $privatePath;
                    break;
                }
            }

            if ($matchedPrivate === null) {
                $stats['preserved_unverified']++;
                $this->warn("  [KEEP - NO EXACT VERIFIED PRIVATE COPY] {$pubPath}");
                continue;
            }

            if (!$confirm) {
                $stats['eligible_or_deleted']++;
                $this->line("  [DRY-RUN DELETE] {$pubPath} (verified exact private copy: {$matchedPrivate})");
                continue;
            }

            if ($publicDisk->delete($pubPath)) {
                $stats['eligible_or_deleted']++;
                $this->info("  [DELETED] {$pubPath} (verified exact private copy retained: {$matchedPrivate})");
            } else {
                $stats['failed']++;
                $this->error("  [FAIL] Could not delete {$pubPath}");
            }
        }

        $this->newLine();
        $this->table(
            ['Cleanup Metric', 'Count'],
            [
                ['Public files scanned', $stats['scanned']],
                [$confirm ? 'Deleted (verified)' : 'Eligible for deletion (dry-run)', $stats['eligible_or_deleted']],
                ['Preserved (still referenced in DB)', $stats['preserved_referenced']],
                ['Preserved (no exact verified private copy)', $stats['preserved_unverified']],
                ['Failed', $stats['failed']],
            ]
        );

        return $stats['failed'] > 0 ? self::FAILURE : self::SUCCESS;
    }

    protected function buildPrivateDestinationPath(RevenueComplaintAttachment $attachment, string $legacyPath): string
    {
        $category = RevenueAttachmentStorage::normalizeCategory($attachment->attachment_type);
        $ext = strtolower(pathinfo($legacyPath, PATHINFO_EXTENSION));
        $safeExt = preg_replace('/[^a-z0-9]/', '', $ext) ?: 'bin';
        $safeExt = substr($safeExt, 0, 10);

        $deterministicSuffix = substr(hash('sha256', $legacyPath), 0, 12);

        return RevenueAttachmentStorage::PRIVATE_ROOT
            . '/' . (int) $attachment->revenue_complaint_id
            . '/' . $category
            . '/migrated_' . (int) $attachment->id . '_' . $deterministicSuffix . '.' . $safeExt;
    }
}
