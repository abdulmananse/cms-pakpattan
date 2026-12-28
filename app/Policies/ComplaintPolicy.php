<?php

namespace App\Policies;

use App\Models\Complaint;
use App\Models\User;

class ComplaintPolicy
{
    /**
     * Determine whether the user can view a General CMS complaint.
     * Enforces strict cross-source isolation for supervisors and source-scoped users.
     */
    public function view(User $user, Complaint $complaint): bool
    {
        if ($user->hasUnrestrictedCmsComplaintAccess()) {
            return true;
        }

        if ($user->hasRole('Complainant') || $user->role === 'Complainant') {
            return (int) $complaint->created_by === (int) $user->id;
        }

        if ($user->hasRole('Department') || $user->role === 'Department') {
            if ($complaint->department_id && $user->departments()->whereKey($complaint->department_id)->exists()) {
                return true;
            }
        }

        if ($user->hasRole('Complaint_Sources') || $user->role === 'Complaint_Sources') {
            if ($user->source_id && (int) $user->source_id === (int) $complaint->source_id) {
                return true;
            }
        }

        if ($this->canViewAsSourceSupervisor($user, $complaint)) {
            return true;
        }

        return false;
    }

    /**
     * Determine whether the user can submit a department reply/resolution.
     * Note: Controller must also enforce status guards directly so Super Admin
     * cannot bypass status checks via Gate::before.
     */
    public function submitResolution(User $user, Complaint $complaint): bool
    {
        if (!$user->can('Complaints Resolved')) {
            return false;
        }

        if (!in_array((int) $complaint->complaint_status, [Complaint::STATUS_PENDING, Complaint::STATUS_REOPENED], true)) {
            return false;
        }

        if (empty($complaint->department_id)) {
            return false;
        }

        return $user->departments()->whereKey($complaint->department_id)->exists();
    }

    /**
     * Determine whether the user can review (approve/return) a complaint awaiting verification.
     * Note: Controller calls canReviewVerification() directly so status=5 is always enforced
     * even for Super Admin (whose Gate::before would otherwise bypass policy methods).
     */
    public function verifyResolution(User $user, Complaint $complaint): bool
    {
        return self::canReviewVerification($user, $complaint);
    }

    /**
     * Authoritative check (not bypassed by Gate::before) for whether a user may
     * approve or return a complaint currently awaiting supervisor verification.
     */
    public static function canReviewVerification(User $user, Complaint $complaint): bool
    {
        if ((int) $complaint->complaint_status !== Complaint::STATUS_AWAITING_VERIFICATION) {
            return false;
        }

        $complaint->loadMissing('source', 'latestSubmission');

        if ($user->hasRole('Super Admin')) {
            return true;
        }

        if (!$user->can('Complaints Verify Resolution')) {
            return false;
        }

        $source = $complaint->sourceModel();
        if (!$source || empty($source->primary_supervisor_id)) {
            return false;
        }

        if ((int) $source->primary_supervisor_id !== (int) $user->id) {
            return false;
        }

        // Prevent self-approval if a user happens to be both department submitter and source supervisor
        if ($complaint->latestSubmission && (int) $complaint->latestSubmission->submitted_by === (int) $user->id) {
            return false;
        }

        return true;
    }

    /**
     * Determine whether a verification decision by this user constitutes
     * an emergency Super Admin override (i.e., Super Admin acting when not the designated supervisor).
     */
    public static function isSuperAdminOverride(User $user, Complaint $complaint): bool
    {
        if (!$user->hasRole('Super Admin')) {
            return false;
        }

        $source = $complaint->sourceModel();

        return (int) ($source?->primary_supervisor_id ?? 0) !== (int) $user->id;
    }

    /**
     * Determine whether user may view complaint specifically because they are the
     * primary supervisor of its source (either active verification or in-flight status 5).
     */
    public function canViewAsSourceSupervisor(User $user, Complaint $complaint): bool
    {
        $source = $complaint->sourceModel();

        if (!$source || (int) $source->primary_supervisor_id !== (int) $user->id) {
            return false;
        }

        if ((bool) $source->requires_verification) {
            return true;
        }

        // In-flight complaints remain visible to the source's supervisor even if verification was disabled
        return (int) $complaint->complaint_status === Complaint::STATUS_AWAITING_VERIFICATION;
    }
}
