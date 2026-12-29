<?php

namespace App\Models;

use App\Traits\HasUuid;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Carbon\Carbon;

class Complaint extends Model
{
    use HasUuid;

    public const STATUS_PENDING = 0;
    public const STATUS_RESOLVED = 1;
    public const STATUS_REJECTED = 2;
    public const STATUS_REOPENED = 3;
    // Note: filter code 4 is reserved for the virtual Overdue filter in scopeFilter().
    public const STATUS_AWAITING_VERIFICATION = 5;

    public const VERIFICATION_PENDING = 'pending';
    public const VERIFICATION_RETURNED = 'returned';
    public const VERIFICATION_APPROVED = 'approved';

    /**
     * The attributes that are mass assignable.
     *
     * @var array
     */
    protected $fillable = [
        'complaint_no',
        'name',
        'cnic',
        'mobile',
        'category_id',
        'description',
        'location',
        'attachment',
        'department_id',
        'transfer_from',
        'transfer_from_by',
        'transfer_from_at',
        'source_id',
        'complaint_status',
        'verification_status',
        'pre_verification_status',
        'latest_submission_id',
        'submitted_for_verification_by',
        'submitted_for_verification_at',
        'verified_by',
        'verified_at',
        'verified_via_override',
        'verification_return_count',
        'complaint_at',
        'created_by',
        'assigned_by',
        'assigned_at',
        'rejected_by',
        'resolved_by',
        'resolved_at',
        'resolved_attachment',
        'resolved_attachment_2',
        'remarks',
        'reopened_remarks',
        'reopened_by',
        'reopened_at',
        'reopen_resolved_attachment',
        'reopen_resolved_attachment_2',
        'reopen_resolved_remarks',
        'feedback_type',
        'feedback',
        'feedback_at',
    ];

    protected function casts(): array
    {
        return [
            'submitted_for_verification_at' => 'datetime',
            'verified_at' => 'datetime',
            'verified_via_override' => 'boolean',
            'verification_return_count' => 'integer',
        ];
    }

    public function scopeRoleFilter($query, $user)
    {
        if (!$user || $user->hasUnrestrictedCmsComplaintAccess()) {
            return $query;
        }

        $isDepartment = $user->hasRole('Department') || $user->role == 'Department';
        $isComplaintSource = $user->hasRole('Complaint_Sources') || $user->role == 'Complaint_Sources';
        $activeSupervisedIds = $user->activeSupervisedSourceIds();
        $inFlightSupervisedIds = $user->inFlightSupervisedSourceIds();
        $isSupervisorCapable = $user->can('Complaints Verify Resolution');

        if (
            $isDepartment
            || $isComplaintSource
            || !empty($activeSupervisedIds)
            || !empty($inFlightSupervisedIds)
            || $isSupervisorCapable
        ) {
            $query->where(function ($q) use (
                $user,
                $isDepartment,
                $isComplaintSource,
                $activeSupervisedIds,
                $inFlightSupervisedIds
            ) {
                $matchedAny = false;

                if ($isDepartment) {
                    $deptIds = $user->departments()->pluck('departments.id')->toArray();
                    if (!empty($deptIds)) {
                        $q->orWhereIn('department_id', $deptIds);
                    } else {
                        $q->orWhereRaw('1 = 0');
                    }
                    $matchedAny = true;
                }

                if ($isComplaintSource) {
                    if ($user->source_id) {
                        $q->orWhere('source_id', $user->source_id);
                    } else {
                        $q->orWhereRaw('1 = 0');
                    }
                    $matchedAny = true;
                }

                if (!empty($activeSupervisedIds)) {
                    $q->orWhereIn('source_id', $activeSupervisedIds);
                    $matchedAny = true;
                }

                if (!empty($inFlightSupervisedIds)) {
                    $q->orWhere(function ($sub) use ($inFlightSupervisedIds) {
                        $sub->whereIn('source_id', $inFlightSupervisedIds)
                            ->where('complaint_status', self::STATUS_AWAITING_VERIFICATION);
                    });
                    $matchedAny = true;
                }

                if (!$matchedAny) {
                    $q->whereRaw('1 = 0');
                }
            });
        }

        return $query;
    }

    public function scopeFilter($query, $request)
    {
        if ($request->filled('status')) {

            $statuses = explode(',', $request->status);

            $query->where(function ($q) use ($statuses) {

                foreach ($statuses as $status) {

                    $q->orWhere(function ($sub) use ($status) {

                        if ($status == 99) {
                            // Pending
                            $sub->where('complaint_status', 0)
                                ->whereNull('department_id');

                        } elseif ($status == 0) {
                            // Fresh
                            $sub->where('complaint_status', 0)
                                ->whereRaw('created_at >= DATE_SUB(NOW(), INTERVAL 5 DAY)');

                        } elseif ($status == 4) {
                            // Overdue
                            $sub->where('complaint_status', 0)
                                ->where('department_id', '>', 0)
                                ->whereRaw('assigned_at < DATE_SUB(NOW(), INTERVAL 5 DAY)');

                        } elseif ($status == 5) {
                            // Awaiting Supervisor Verification
                            $sub->where('complaint_status', self::STATUS_AWAITING_VERIFICATION);

                        } elseif ($status == 6) {
                            // Returned for Revision by Supervisor
                            $sub->whereIn('complaint_status', [self::STATUS_PENDING, self::STATUS_REOPENED])
                                ->where('verification_status', self::VERIFICATION_RETURNED);

                        } else {
                            // Normal statuses (1,2,3...)
                            $sub->where('complaint_status', $status);
                        }

                    });
                }

            });
        }

        // if($request->filled('status')) {
            
        //     if ($request->status == 99) { // Pending
        //         $query->where('complaint_status', 0)->whereNull('department_id');
        //     } elseif ($request->status == 0) { // Fresh
        //         $query->where('complaint_status', $request->status)
        //                 ->where('assigned_at', '>', Carbon::now()->subDays(5));
        //     } elseif ($request->status == 4) { // Overdue
        //         $query->where('complaint_status', 0)
        //             ->where('department_id', '>', 0)
        //             // ->where('assigned_at', '<', Carbon::now()->subDays(5));
        //             ->whereRaw('assigned_at < DATE_SUB(NOW(), INTERVAL 5 DAY)');
        //     } else {
        //         $query->where('complaint_status', $request->status);
        //     }
        // }

        if($request->filled('c')) {
            $query->whereIn('category_id', explode(',', $request->c));
        }
        if($request->filled('d')) {
            $query->whereIn('department_id', explode(',', $request->d));
        }
        if($request->filled('s')) {
            $query->whereIn('source_id', explode(',', $request->s));
        }

        $query->when(($request->filled('date') && $request->date != 'all'), function ($query) use ($request) {
            $date = explode(',', $request->date);
            $startDate = date('Y-m-d', strtotime($date[0]));
            $query->where('created_at', '>=', $startDate . ' 00:00:00');

            if(@$date[1]) {
                $endDate = date('Y-m-d', strtotime($date[1]));
                $query->where('created_at', '<=', $endDate . ' 23:59:59');
            }

            return $query;
        });

        return $query;
    }

    public function getMobileAttribute($value)
    {
        return ($value == null) ? null : (mb_substr($value, 0, 1) == 3 ? '0' . $value : $value);
    }

    public function category(): BelongsTo
    {
        return $this->belongsTo(Category::class);
    }
    
    public function department(): BelongsTo
    {
        return $this->belongsTo(Department::class);
    }
    
    public function transfer_from_department(): BelongsTo
    {
        return $this->belongsTo(Department::class, 'transfer_from');
    }
    
    public function source(): BelongsTo
    {
        return $this->belongsTo(Source::class);
    }

    public function complaint_by(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }
    
    public function assigned_user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'assigned_by');
    }
   
    public function resolved_user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'resolved_by');
    }
    
    public function reopened_user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reopened_by');
    }

    public function verifiedUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'verified_by');
    }

    public function submittedForVerificationUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'submitted_for_verification_by');
    }

    public function latestSubmission(): BelongsTo
    {
        return $this->belongsTo(ComplaintResolutionSubmission::class, 'latest_submission_id');
    }

    public function resolutionSubmissions(): HasMany
    {
        return $this->hasMany(ComplaintResolutionSubmission::class, 'complaint_id')
            ->orderBy('submission_no', 'asc');
    }

    public function approvedSubmissions(): HasMany
    {
        return $this->hasMany(ComplaintResolutionSubmission::class, 'complaint_id')
            ->where('review_status', ComplaintResolutionSubmission::REVIEW_APPROVED)
            ->orderByDesc('submission_no');
    }

    public function latestApprovedSubmission(): ?ComplaintResolutionSubmission
    {
        if ($this->relationLoaded('approvedSubmissions')) {
            return $this->approvedSubmissions->first();
        }

        return $this->approvedSubmissions()->with('attachments')->first();
    }

    public function logs(): HasMany
    {
        return $this->hasMany(ComplaintLog::class, 'complaint_id')
            ->orderBy('created_at', 'asc');
    }

    /**
     * Safely resolve the related Source model without colliding with any legacy
     * `complaints.source` column present in older migration schemas.
     */
    public function sourceModel(): ?Source
    {
        if ($this->relationLoaded('source')) {
            $rel = $this->getRelation('source');
            if ($rel instanceof Source || $rel === null) {
                return $rel;
            }
        }

        if (empty($this->source_id)) {
            return null;
        }

        $source = $this->source()->first();
        $this->setRelation('source', $source);

        return $source;
    }

    public function requiresSupervisorVerification(): bool
    {
        return (bool) ($this->sourceModel()?->requires_verification ?? false);
    }

    public function isAwaitingVerification(): bool
    {
        return (int) $this->complaint_status === self::STATUS_AWAITING_VERIFICATION;
    }

    public function isReturnedForRevision(): bool
    {
        return in_array((int) $this->complaint_status, [self::STATUS_PENDING, self::STATUS_REOPENED], true)
            && $this->verification_status === self::VERIFICATION_RETURNED;
    }
}
