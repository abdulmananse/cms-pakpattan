<?php

namespace App\Services\Revenue;

use App\Models\RevenueComplaint;
use App\Models\RevenueComplaintAttachment;
use App\Models\RevenueComplaintLog;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class RevenueAttachmentStorage
{
    public const PRIVATE_ROOT = 'revenue-matters/private';

    public const LEGACY_PUBLIC_ROOT = 'revenue-matters';

    public const ALLOWED_CATEGORIES = [
        'initial',
        'forwarding',
        'send_back',
        'comment',
        'closing',
    ];

    public const ALLOWED_UPLOAD_EXTENSIONS = [
        'pdf',
        'jpg',
        'jpeg',
        'png',
        'doc',
        'docx',
    ];

    /**
     * Explicit allowlist of safe raster image MIME types permitted for inline rendering.
     * PDFs, Office docs, SVGs, HTML, scripts, etc. are NEVER rendered inline.
     */
    public const SAFE_INLINE_MIMES = [
        'image/jpeg',
        'image/png',
        'image/gif',
        'image/webp',
    ];

    /**
     * Dangerous MIME types explicitly blocked even if disguised with an allowed extension.
     */
    private const BLOCKED_MIMES = [
        'image/svg+xml',
        'text/html',
        'application/xhtml+xml',
        'text/javascript',
        'application/javascript',
        'application/x-httpd-php',
        'text/x-php',
        'application/x-php',
        'application/x-sh',
        'application/x-executable',
        'application/x-msdownload',
    ];

    /**
     * Store a Land Revenue attachment on Laravel's private (local) disk with
     * server-generated safe filenames and immediate cleanup registration before DB insert.
     *
     * @param  array<int, string>  $storedPrivatePaths
     */
    public function storePrivate(
        UploadedFile $file,
        RevenueComplaint $complaint,
        ?RevenueComplaintLog $log,
        int $userId,
        string $category,
        array &$storedPrivatePaths
    ): RevenueComplaintAttachment {
        if (!in_array($category, self::ALLOWED_CATEGORIES, true)) {
            throw new \InvalidArgumentException("Invalid revenue attachment category: {$category}");
        }

        $detectedMime = strtolower((string) ($file->getMimeType() ?: $file->getClientMimeType() ?: 'application/octet-stream'));
        if (in_array($detectedMime, self::BLOCKED_MIMES, true)) {
            throw ValidationException::withMessages([
                'attachments' => 'The uploaded file type is not permitted.',
            ]);
        }

        // Derive extension strictly from content-detected MIME type first
        $guessedExt = strtolower((string) ($file->extension() ?: ''));
        if (!in_array($guessedExt, self::ALLOWED_UPLOAD_EXTENSIONS, true)) {
            // Allow .doc/.docx only when MIME corresponds to Office/OLE/ZIP and client extension matches
            $clientExt = strtolower((string) $file->getClientOriginalExtension());
            $officeMimes = [
                'application/msword',
                'application/vnd.ms-office',
                'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
                'application/zip',
            ];
            if (in_array($clientExt, ['doc', 'docx'], true) && in_array($detectedMime, $officeMimes, true)) {
                $guessedExt = $clientExt;
            } else {
                throw ValidationException::withMessages([
                    'attachments' => 'Only PDF, JPG, JPEG, PNG, DOC, and DOCX files are allowed.',
                ]);
            }
        }

        $directory = self::PRIVATE_ROOT . '/' . (int) $complaint->id . '/' . $category;
        $logPart = (int) ($log?->id ?? 0);
        $fileName = 'rev_' . (int) $complaint->id . '_' . $logPart . '_' . strtolower(Str::random(12)) . '.' . $guessedExt;

        $storedPath = $file->storeAs($directory, $fileName, 'local');
        if ($storedPath === false || $storedPath === '') {
            throw new \RuntimeException('Failed to store Land Revenue attachment on private storage.');
        }

        // Register immediately after disk write and BEFORE DB insert so any DB failure cleans up orphans
        $storedPrivatePaths[] = $storedPath;

        return RevenueComplaintAttachment::create([
            'revenue_complaint_id' => $complaint->id,
            'revenue_complaint_log_id' => $log?->id,
            'user_id' => $userId,
            'file_path' => $storedPath,
            'original_name' => $this->sanitizeOriginalName((string) $file->getClientOriginalName()),
            'file_size' => $file->getSize(),
            'mime_type' => $detectedMime,
            'attachment_type' => $category,
        ]);
    }

    /**
     * Delete any newly stored private files after a failed upload/transaction.
     *
     * @param  array<int, string>  $paths
     */
    public function cleanupStoredFiles(array $paths): void
    {
        $disk = Storage::disk('local');
        foreach ($paths as $path) {
            if (is_string($path) && $path !== '' && str_starts_with($path, self::PRIVATE_ROOT . '/')) {
                $disk->delete($path);
            }
        }
    }

    /**
     * Normalize a legacy stored path without permitting path traversal.
     */
    public static function normalizeLegacyRelativePath(string $rawPath): ?string
    {
        $trimmed = trim($rawPath);
        if (
            $trimmed === ''
            || str_contains($trimmed, "\0")
            || str_contains($trimmed, '..')
            || str_contains($trimmed, '\\')
        ) {
            return null;
        }

        $normalized = ltrim($trimmed, '/');
        if (str_starts_with($normalized, 'storage/')) {
            $normalized = substr($normalized, strlen('storage/'));
        } elseif (str_starts_with($normalized, 'public/')) {
            $normalized = substr($normalized, strlen('public/'));
        }

        if ($normalized === '' || str_contains($normalized, '..')) {
            return null;
        }

        return $normalized;
    }

    /**
     * Check whether a relative path is syntactically safe and inside the private Revenue root.
     */
    public static function isSafePrivatePath(string $path): bool
    {
        return $path !== ''
            && !str_contains($path, "\0")
            && !str_contains($path, '..')
            && !str_contains($path, '\\')
            && !str_starts_with($path, '/')
            && str_starts_with($path, self::PRIVATE_ROOT . '/');
    }

    /**
     * Check whether a relative path is syntactically safe and inside the legacy public Revenue root.
     */
    public static function isSafeLegacyPublicPath(string $path): bool
    {
        return $path !== ''
            && !str_contains($path, "\0")
            && !str_contains($path, '..')
            && !str_contains($path, '\\')
            && !str_starts_with($path, '/')
            && str_starts_with($path, self::LEGACY_PUBLIC_ROOT . '/')
            && !str_starts_with($path, self::PRIVATE_ROOT . '/');
    }

    public static function normalizeCategory(?string $category): string
    {
        $cat = strtolower(trim((string) $category));
        return in_array($cat, self::ALLOWED_CATEGORIES, true) ? $cat : 'initial';
    }

    protected function sanitizeOriginalName(string $rawName): string
    {
        $base = basename(str_replace('\\', '/', $rawName));
        $base = trim($base);

        return $base !== '' ? mb_substr($base, 0, 255, 'UTF-8') : 'attachment';
    }
}
