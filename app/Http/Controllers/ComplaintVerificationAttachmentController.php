<?php

namespace App\Http\Controllers;

use App\Models\Complaint;
use App\Models\ComplaintResolutionAttachment;
use App\Policies\ComplaintPolicy;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ComplaintVerificationAttachmentController extends Controller
{
    /**
     * Safe raster image MIME types allowed for inline thumbnail rendering.
     * Non-image files (PDF, DOCX, videos, etc.) are always served as attachment downloads
     * to prevent stored-XSS or script execution in the browser origin.
     */
    private const SAFE_INLINE_MIMES = [
        'image/jpeg',
        'image/png',
        'image/gif',
        'image/webp',
    ];

    /**
     * Stream an authorized verification submission attachment from the private (local) disk.
     */
    public function show(
        Request $request,
        Complaint $complaint,
        ComplaintResolutionAttachment $attachment
    ): StreamedResponse {
        // Strict IDOR guard: attachment and its parent submission must belong to this complaint
        $attachment->loadMissing('submission');
        if (
            (int) $attachment->complaint_id !== (int) $complaint->id
            || !$attachment->submission
            || (int) $attachment->submission->complaint_id !== (int) $complaint->id
        ) {
            abort(404);
        }

        $user = Auth::user();
        if (!$user || !ComplaintPolicy::canDownloadVerificationAttachment($user, $complaint, $attachment)) {
            abort(403, 'You are not authorized to access this verification attachment.');
        }

        $relativePath = (string) $attachment->file_path;

        // Path traversal and namespace confinement guard
        if (
            $relativePath === ''
            || str_contains($relativePath, "\0")
            || str_contains($relativePath, '..')
            || str_contains($relativePath, '\\')
            || str_starts_with($relativePath, '/')
            || !str_starts_with($relativePath, 'verification-attachments/')
        ) {
            abort(404);
        }

        $disk = Storage::disk('local');
        if (!$disk->exists($relativePath)) {
            abort(404);
        }

        // Realpath confinement check inside the private verification-attachments root
        $baseDir = realpath($disk->path('verification-attachments'));
        $fullPath = realpath($disk->path($relativePath));
        if ($baseDir === false || $fullPath === false || !str_starts_with($fullPath, $baseDir . DIRECTORY_SEPARATOR)) {
            abort(404);
        }

        $detectedMime = $disk->mimeType($relativePath) ?: 'application/octet-stream';
        $dispositionType = ($request->boolean('inline') && in_array($detectedMime, self::SAFE_INLINE_MIMES, true))
            ? 'inline'
            : 'attachment';

        $safeDownloadName = $this->sanitizeFilename($attachment->original_name ?: basename($relativePath));

        // Delegate Content-Disposition to Laravel/Symfony makeDisposition() for RFC 5987 Unicode & ASCII fallback support
        return $disk->response($relativePath, $safeDownloadName, [
            'Content-Type' => $detectedMime,
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'private, no-store, no-cache, must-revalidate',
            'Pragma' => 'no-cache',
        ], $dispositionType);
    }

    protected function sanitizeFilename(string $name): string
    {
        $base = basename($name);
        $clean = preg_replace('/[^\w.\- ()]/u', '_', $base) ?? 'evidence';
        $clean = trim($clean, ". \t\n\r\0\x0B");

        return $clean !== '' ? mb_substr($clean, 0, 180, 'UTF-8') : 'evidence';
    }
}
