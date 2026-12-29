<?php

namespace App\Policies;

use App\Models\Complaint;
use App\Models\ComplaintResolutionAttachment;
use App\Models\ComplaintResolutionSubmission;
use App\Models\User;

class ComplaintPolicy
{
    /**
     * Determine whether the user has legitimate internal staff access to a General CMS complaint.
     * Does NOT grant access merely because the user created/owns the complaint as a Complainant.
     * Enforces strict cross-department and cross-source isolation.
     */
    public function viewInternal(User $user, Complaint $complaint): bool
    {
        if ($user->hasUnrestrictedCmsComplaintAccess()) {
            return true;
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
     * Determine whether the user can view a General CMS complaint via the citizen-facing interface.
     * Grants access to legitimate internal staff (viewInternal) OR to a Complainant viewing their own complaint.
     */
    public function view(User $user, Complaint $complaint): bool
    {
        if ($this->viewInternal($user, $complaint)) {
            return true;
        }

        return ($user->hasRole('Complainant') || $user->role === 'Complainant')
            && (int) $complaint->created_by === (int) $user->id;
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

        // Enforce self-approval/self-review prohibition consistently for all users, including Super Admin
        $pendingSubmission = $complaint->latestSubmission;
        if (!$pendingSubmission || !$pendingSubmission->isPending()) {
            $pendingSubmission = $complaint->resolutionSubmissions()
                ->where('review_status', ComplaintResolutionSubmission::REVIEW_PENDING)
                ->orderByDesc('submission_no')
                ->first();
        }
        if ($pendingSubmission && (int) $pendingSubmission->submitted_by === (int) $user->id) {
            return false;
        }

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

    /**
     * Policy entry point for downloading a private verification submission attachment.
     */
    public function downloadVerificationAttachment(
        User $user,
        Complaint $complaint,
        ComplaintResolutionAttachment $attachment
    ): bool {
        return self::canDownloadVerificationAttachment($user, $complaint, $attachment);
    }

    /**
     * Authoritative server-side check (immune to Gate::before bypasses on malformed bindings)
     * for downloading a private verification attachment.
     *
     * Rules:
     * - Attachment and submission must belong to the given complaint.
     * - Super Admin: allowed for any verification attachment belonging to this complaint.
     * - Citizen (Complainant): allowed ONLY for their own complaint and ONLY for attachments
     *   belonging to an APPROVED submission (preserving historical approved evidence across
     *   reopen/resubmission cycles while permanently denying pending and returned submissions).
     * - Internal staff (Admin, Control Room, designated source supervisor, assigned department user,
     *   assigned Complaint_Sources user): allowed only if they pass ComplaintPolicy::view()
     *   (strict cross-source and department ownership isolation).
     */
    public static function canDownloadVerificationAttachment(
        User $user,
        Complaint $complaint,
        ComplaintResolutionAttachment $attachment
    ): bool {
        $attachment->loadMissing('submission');

        if (
            (int) $attachment->complaint_id !== (int) $complaint->id
            || !$attachment->submission
            || (int) $attachment->submission->complaint_id !== (int) $complaint->id
        ) {
            return false;
        }

        if ($user->hasRole('Super Admin')) {
            return true;
        }

        $policy = new self();
        if (!$policy->view($user, $complaint)) {
            return false;
        }

        if (!$policy->viewInternal($user, $complaint)) {
            // Citizen / creator-only access: strictly limited to APPROVED submissions of their own complaint,
            // preserving historical approved evidence even if the complaint is later reopened or resubmitted,
            // while permanently denying pending and returned submissions.
            return (int) $complaint->created_by === (int) $user->id
                && $attachment->submission->isApproved();
        }

        return true;
    }
}
