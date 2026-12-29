<?php

namespace App\Models;

use App\Traits\HasUuid;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class ComplaintResolutionSubmission extends Model
{
    use HasUuid;

    public const REVIEW_PENDING = 'pending';
    public const REVIEW_APPROVED = 'approved';
    public const REVIEW_RETURNED = 'returned';

    protected $table = 'complaint_resolution_submissions';

    protected $fillable = [
        'complaint_id',
        'submission_no',
        'source_id',
        'department_id',
        'pre_submission_status',
        'submitted_by',
        'submitted_at',
        'department_remarks',
        'review_status',
        'assigned_supervisor_id',
        'reviewed_by',
        'reviewed_at',
        'is_super_admin_override',
        'supervisor_remarks',
    ];

    protected function casts(): array
    {
        return [
            'submitted_at' => 'datetime',
            'reviewed_at' => 'datetime',
            'is_super_admin_override' => 'boolean',
            'submission_no' => 'integer',
            'pre_submission_status' => 'integer',
        ];
    }

    public function complaint(): BelongsTo
    {
        return $this->belongsTo(Complaint::class);
    }

    public function source(): BelongsTo
    {
        return $this->belongsTo(Source::class);
    }

    public function department(): BelongsTo
    {
        return $this->belongsTo(Department::class);
    }

    public function submittedByUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'submitted_by');
    }

    public function assignedSupervisor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'assigned_supervisor_id');
    }

    public function reviewedByUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewed_by');
    }

    public function attachments(): HasMany
    {
        return $this->hasMany(ComplaintResolutionAttachment::class, 'submission_id')->orderBy('slot');
    }

    public function isPending(): bool
    {
        return $this->review_status === self::REVIEW_PENDING;
    }

    public function isApproved(): bool
    {
        return $this->review_status === self::REVIEW_APPROVED;
    }

    public function isReturned(): bool
    {
        return $this->review_status === self::REVIEW_RETURNED;
    }
}
