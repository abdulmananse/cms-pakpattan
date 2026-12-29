<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ComplaintResolutionAttachment extends Model
{
    protected $table = 'complaint_resolution_attachments';

    protected $fillable = [
        'submission_id',
        'complaint_id',
        'file_path',
        'original_name',
        'mime_type',
        'file_size',
        'slot',
        'uploaded_by',
    ];

    protected function casts(): array
    {
        return [
            'file_size' => 'integer',
            'slot' => 'integer',
        ];
    }

    public function submission(): BelongsTo
    {
        return $this->belongsTo(ComplaintResolutionSubmission::class, 'submission_id');
    }

    public function complaint(): BelongsTo
    {
        return $this->belongsTo(Complaint::class);
    }

    public function uploader(): BelongsTo
    {
        return $this->belongsTo(User::class, 'uploaded_by');
    }

    public function formattedSize(): string
    {
        $bytes = (int) ($this->file_size ?? 0);
        if ($bytes >= 1048576) {
            return number_format($bytes / 1048576, 2) . ' MB';
        }
        if ($bytes >= 1024) {
            return number_format($bytes / 1024, 1) . ' KB';
        }
        return $bytes . ' B';
    }

    public function isSafeImage(): bool
    {
        $ext = strtolower(pathinfo((string) $this->file_path, PATHINFO_EXTENSION));
        return in_array($ext, ['jpg', 'jpeg', 'png', 'gif', 'webp'], true);
    }

    public function downloadUrl(Complaint $complaint, bool $inline = false): string
    {
        $params = [
            'complaint' => $complaint->uuid,
            'attachment' => $this->id,
        ];

        if ($inline && $this->isSafeImage()) {
            $params['inline'] = 1;
        }

        return route('complaints.verification.attachments.show', $params);
    }
}
