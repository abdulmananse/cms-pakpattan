<?php

namespace App\Models;

use App\Services\Revenue\RevenueAttachmentStorage;
use Illuminate\Database\Eloquent\Model;

class RevenueComplaintAttachment extends Model
{
    protected $fillable = [
        'revenue_complaint_id',
        'revenue_complaint_log_id',
        'user_id',
        'file_path',
        'original_name',
        'file_size',
        'mime_type',
        'attachment_type',
    ];

    public function complaint()
    {
        return $this->belongsTo(RevenueComplaint::class, 'revenue_complaint_id');
    }

    public function log()
    {
        return $this->belongsTo(RevenueComplaintLog::class, 'revenue_complaint_log_id');
    }

    public function user()
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function isPrivatePath(): bool
    {
        return RevenueAttachmentStorage::isSafePrivatePath((string) $this->file_path);
    }

    public function isSafeImage(): bool
    {
        $extension = strtolower(pathinfo((string) $this->file_path, PATHINFO_EXTENSION));
        return in_array($extension, ['jpg', 'jpeg', 'png', 'gif', 'webp'], true);
    }

    public function downloadUrl(?RevenueComplaint $complaint = null, bool $inline = false): string
    {
        $targetComplaint = $complaint ?? $this->complaint;
        if (!$targetComplaint) {
            return '#';
        }

        $params = [
            'revenue_complaint' => $targetComplaint->uuid,
            'attachment' => $this->id,
        ];

        if ($inline && $this->isSafeImage()) {
            $params['inline'] = 1;
        }

        return route('revenue-matters.complaints.attachments.show', $params);
    }

    public function getUrlAttribute(): string
    {
        return $this->downloadUrl();
    }

    public function isImage(): bool
    {
        return $this->isSafeImage();
    }

    public function formattedSize(): string
    {
        if (!$this->file_size) {
            return '';
        }

        $units = ['B', 'KB', 'MB', 'GB'];
        $power = $this->file_size > 0 ? floor(log($this->file_size, 1024)) : 0;
        return number_format($this->file_size / pow(1024, $power), 2) . ' ' . ($units[$power] ?? 'B');
    }
}
