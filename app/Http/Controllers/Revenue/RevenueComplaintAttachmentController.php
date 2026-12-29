<?php

namespace App\Http\Controllers\Revenue;

use App\Http\Controllers\Controller;
use App\Models\RevenueComplaint;
use App\Models\RevenueComplaintAttachment;
use App\Services\Revenue\RevenueAttachmentStorage;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

class RevenueComplaintAttachmentController extends Controller
{
    /**
     * Stream an authorized Land Revenue complaint attachment.
     *
     * Security guarantees:
     * - Enforces complaint-to-attachment (and optional log-to-complaint) ownership to block IDOR.
     * - Enforces the existing RevenueComplaintPolicy::view() rules without weakening access controls.
     * - Prevents path traversal via syntactic guards + realpath() confinement.
     * - Detects MIME type from the stored file on disk (never trusting client/DB MIME).
     * - Serves only safe raster images inline when ?inline=1 is requested; forces attachment otherwise.
     * - Sets X-Content-Type-Options: nosniff, private/no-store cache headers, and RFC 5987 Unicode-safe Content-Disposition.
     */
    public function show(
        Request $request,
        RevenueComplaint $revenue_complaint,
        RevenueComplaintAttachment $attachment
    ): StreamedResponse {
        // 1. Strict IDOR & ownership integrity guard BEFORE serving or checking policy
        if ((int) $attachment->revenue_complaint_id !== (int) $revenue_complaint->id) {
            abort(404);
        }

        if ($attachment->revenue_complaint_log_id !== null) {
            $attachment->loadMissing('log');
            if (!$attachment->log || (int) $attachment->log->revenue_complaint_id !== (int) $revenue_complaint->id) {
                abort(404);
            }
        }

        // 2. Enforce existing RevenueComplaintPolicy::view() authorization
        $user = Auth::user();
        if (!$user || $user->cannot('view', $revenue_complaint)) {
            abort(403, 'You do not have permission to access this Revenue complaint attachment.');
        }

        // 3. Resolve target disk & enforce strict path traversal + realpath confinement
        $rawPath = (string) $attachment->file_path;
        [$diskName, $relativePath, $allowedRoot] = $this->resolveStorageLocation($rawPath);

        if ($diskName === null || $relativePath === null || $allowedRoot === null) {
            abort(404);
        }

        $disk = Storage::disk($diskName);
        if (!$disk->exists($relativePath)) {
            abort(404);
        }

        $baseDir = realpath($disk->path($allowedRoot));
        $fullPath = realpath($disk->path($relativePath));
        if ($baseDir === false || $fullPath === false || !str_starts_with($fullPath, $baseDir . DIRECTORY_SEPARATOR)) {
            abort(404);
        }

        // 4. Safe MIME detection from stored file on disk
        $detectedMime = $disk->mimeType($relativePath) ?: 'application/octet-stream';
        $dispositionType = ($request->boolean('inline') && in_array($detectedMime, RevenueAttachmentStorage::SAFE_INLINE_MIMES, true))
            ? 'inline'
            : 'attachment';

        $safeDownloadName = $this->sanitizeFilename($attachment->original_name ?: basename($relativePath));

        // 5. Delegate Content-Disposition to Symfony makeDisposition() for RFC 5987 Unicode + ASCII fallback
        return $disk->response($relativePath, $safeDownloadName, [
            'Content-Type' => $detectedMime,
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'private, no-store, no-cache, must-revalidate',
            'Pragma' => 'no-cache',
        ], $dispositionType);
    }

    /**
     * Resolve whether an attachment lives in private local storage or (pre-migration only)
     * legacy public revenue-matters storage, rejecting any path outside allowed roots.
     *
     * @return array{0: ?string, 1: ?string, 2: ?string}
     */
    protected function resolveStorageLocation(string $rawPath): array
    {
        if (RevenueAttachmentStorage::isSafePrivatePath($rawPath)) {
            return ['local', $rawPath, RevenueAttachmentStorage::PRIVATE_ROOT];
        }

        $normalizedLegacy = RevenueAttachmentStorage::normalizeLegacyRelativePath($rawPath);
        if ($normalizedLegacy === null) {
            return [null, null, null];
        }

        if (RevenueAttachmentStorage::isSafePrivatePath($normalizedLegacy)) {
            return ['local', $normalizedLegacy, RevenueAttachmentStorage::PRIVATE_ROOT];
        }

        if (RevenueAttachmentStorage::isSafeLegacyPublicPath($normalizedLegacy)) {
            if (Storage::disk('local')->exists($normalizedLegacy)) {
                return ['local', $normalizedLegacy, RevenueAttachmentStorage::LEGACY_PUBLIC_ROOT];
            }

            if (Storage::disk('public')->exists($normalizedLegacy)) {
                return ['public', $normalizedLegacy, RevenueAttachmentStorage::LEGACY_PUBLIC_ROOT];
            }
        }

        return [null, null, null];
    }

    protected function sanitizeFilename(string $name): string
    {
        $base = basename(str_replace('\\', '/', $name));
        $clean = preg_replace('/[^\w.\- ()]/u', '_', $base) ?? 'attachment';
        $clean = trim($clean, ". \t\n\r\0\x0B");

        return $clean !== '' ? mb_substr($clean, 0, 180, 'UTF-8') : 'attachment';
    }
}
