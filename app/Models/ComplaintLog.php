<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ComplaintLog extends Model
{
    protected $table = 'complaint_logs';

    protected $fillable = [
        'complaint_id',
        'complaint_no',
        'type',
        'user_id',
        'department_id',
        'submission_id',
    ];

    public function complaint(): BelongsTo
    {
        return $this->belongsTo(Complaint::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function department(): BelongsTo
    {
        return $this->belongsTo(Department::class);
    }

    public function submission(): BelongsTo
    {
        return $this->belongsTo(ComplaintResolutionSubmission::class, 'submission_id');
    }

    public function label(): string
    {
        return match ($this->type) {
            'creation' => 'Complaint Created',
            'assigned' => 'Assigned to Department',
            'reassigned' => 'Re-Assigned to Department',
            'transfer' => 'Transferred to Department',
            'rejected' => 'Complaint Rejected',
            'resolved' => 'Complaint Resolved',
            'reopened' => 'Complaint Reopened',
            'reopen_resolved' => 'Reopened Complaint Resolved',
            'feedback' => 'Feedback Submitted',
            'verification_submitted' => 'Submitted for Supervisor Verification',
            'verification_resubmitted' => 'Revised Reply Resubmitted for Verification',
            'verification_approved' => 'Resolution Approved by Supervisor',
            'verification_returned' => 'Returned to Department by Supervisor',
            'override_verify_approved' => 'Resolution Approved (Super Admin Override)',
            'override_verify_returned' => 'Returned to Department (Super Admin Override)',
            default => ucwords(str_replace('_', ' ', (string) $this->type)),
        };
    }
}
