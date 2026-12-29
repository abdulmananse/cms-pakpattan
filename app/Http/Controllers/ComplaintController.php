<?php

namespace App\Http\Controllers;

use App\Http\Requests\ApproveComplaintVerificationRequest;
use App\Http\Requests\ComplaintRequest;
use App\Http\Requests\ReturnComplaintVerificationRequest;
use App\Http\Requests\SubmitComplaintResolutionRequest;
use App\Models\Category;
use App\Models\Complaint;
use App\Models\ComplaintResolutionAttachment;
use App\Models\ComplaintResolutionSubmission;
use App\Models\Source;
use App\Policies\ComplaintPolicy;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Session;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Yajra\DataTables\Facades\DataTables;

class ComplaintController extends Controller
{
    /**
     * Display a listing of the resource.
     *
     * @return \Illuminate\Http\Response
     */
    public function index(Request $request)
    {
        if ($request->ajax()) {
            $user = Auth::user();
            $complaints = Complaint::with('category', 'department', 'source', 'complaint_by')
                ->roleFilter($user)
                ->filter($request);

            if (!$request->filled('order')) {
                $complaints->orderBy('updated_at', 'desc');
            }

            return Datatables::of($complaints)
                ->addColumn('complaint_status', function ($complaint) {
                    return getComplaintStatusBadge($complaint);
                })
                ->addColumn('action', function ($complaint) use ($user) {
                    $action = '<td><div class="overlay-edit">';

                    if ($user->can('Complaints Show')) {
                        $action .= '<a href="' . route('complaints.show', $complaint->uuid) . '" class="btn btn-icon btn-secondary"><i class="feather icon-eye"></i></a>';
                    }
                    $action .= '</div></td>';

                    return $action;
                })
                ->rawColumns(['complaint_status', 'action'])
                ->make(true);
        }

        return view('complaints.index');
    }

    /**
     * Show the form for creating a new resource.
     *
     * @return \Illuminate\Http\Response
     */
    public function create()
    {
        $categories = getActiveCategories();
        $departments = getActiveDepartments();
        $sources = Source::active()->where('id', '!=', 1)->orderBy('ordering')->pluck('name', 'id');

        return view('complaints.create', get_defined_vars());
    }

    /**
     * Store a newly created resource in storage.
     *
     * @param  ComplaintRequest  $request
     * @return \Illuminate\Http\Response
     */
    public function store(ComplaintRequest $request)
    {
        $userId = Auth::id();
        $category = Category::find($request->category);

        $complaintData = $request->validated();

        $lastId = Complaint::max('id') + 1;
        $complaintNo = $category->code . '-' . str_pad($lastId, 3, '0', STR_PAD_LEFT);
        $complaintData['cnic'] = $request->username;
        $complaintData['category_id'] = $category->id;
        $complaintData['source_id'] = $request->source;
        $complaintData['complaint_no'] = $complaintNo;
        $complaintData['complaint_at'] = date('Y-m-d', strtotime($request->date)) . ' ' . date('H:i:s');

        $complaintData['assigned_by'] = $userId;
        $complaintData['assigned_at'] = date('Y-m-d H:i:s');
        $complaintData['created_by'] = $userId;

        if ($request->hasFile('attachment')) {
            $extension = $request->file('attachment')->getClientOriginalExtension();
            $fileName = $complaintNo . '.' . $extension;
            $request->file('attachment')->storeAs('complaints', $fileName, 'public');
            $complaintData['attachment'] = $fileName;
        }

        $complaint = Complaint::create($complaintData);

        if ($complaint) {
            complaintLog($complaint, 'creation');
            complaintLog($complaint, 'assigned');
        }

        Session::flash('success', 'Complaint submitted successfully your complaint number is (' . $complaintNo . ')');

        return redirect()->route('complaints.index');
    }

    /**
     * Display the specified resource.
     *
     * @param  \App\Models\Complaint $complaint
     * @return \Illuminate\Http\Response
     */
    public function show(Complaint $complaint)
    {
        Gate::authorize('viewInternal', $complaint);

        $complaint->load([
            'category',
            'department',
            'transfer_from_department',
            'source.primarySupervisor',
            'complaint_by',
            'assigned_user',
            'resolved_user',
            'reopened_user',
            'verifiedUser',
            'submittedForVerificationUser',
            'latestSubmission.attachments',
            'latestSubmission.submittedByUser',
            'latestSubmission.reviewedByUser',
            'latestSubmission.assignedSupervisor',
            'resolutionSubmissions.attachments',
            'resolutionSubmissions.submittedByUser',
            'resolutionSubmissions.assignedSupervisor',
            'resolutionSubmissions.reviewedByUser',
            'resolutionSubmissions.department',
            'logs.user',
            'logs.department',
        ]);

        $user = Auth::user();
        $departments = getActiveDepartments();

        $userDepartmentIds = $user->departments()->pluck('departments.id')->all();
        $canSubmitResolution = $user->can('Complaints Resolved')
            && in_array((int) $complaint->complaint_status, [Complaint::STATUS_PENDING, Complaint::STATUS_REOPENED], true)
            && !empty($complaint->department_id)
            && in_array((int) $complaint->department_id, array_map('intval', $userDepartmentIds), true);

        $complaintSource = $complaint->sourceModel();
        $requiresVerification = $complaint->requiresSupervisorVerification();
        $canReviewVerification = ComplaintPolicy::canReviewVerification($user, $complaint);
        $isSuperAdminOverride = $canReviewVerification && ComplaintPolicy::isSuperAdminOverride($user, $complaint);

        $showVerificationHistory = $requiresVerification
            || $complaint->isAwaitingVerification()
            || $complaint->resolutionSubmissions->isNotEmpty();

        $approvedVerificationAttachments = (int) $complaint->complaint_status === Complaint::STATUS_RESOLVED
            ? ($complaint->resolutionSubmissions
                ->where('review_status', ComplaintResolutionSubmission::REVIEW_APPROVED)
                ->sortByDesc('submission_no')
                ->first()?->attachments ?? collect())
            : collect();

        return view('complaints.show', get_defined_vars());
    }

    /**
     * Assign complaint to department
     *
     * @param  Request $request
     * @param  \App\Models\Complaint $complaint
     * @return \Illuminate\Http\Response
     */
    public function assigned(Request $request, Complaint $complaint)
    {
        Gate::authorize('viewInternal', $complaint);

        if ($complaint->isAwaitingVerification()) {
            Session::flash('error', 'Cannot assign or re-assign a complaint while it is awaiting supervisor verification.');
            return redirect()->back();
        }

        if ($request->filled('department_id')) {
            $type = $complaint->department_id == null ? 'assigned' : 'reassigned';

            $complaint->department_id = $request->department_id;
            $complaint->assigned_by = Auth::id();
            $complaint->assigned_at = date('Y-m-d H:i:s');
            $complaint->save();

            complaintLog($complaint, $type);

            Session::flash('success', 'Complaint successfully ' . $type . '!');
            return redirect()->route('complaints.index');
        }

        Session::flash('error', 'Complaint not assigned!');
        return redirect()->back();
    }

    /**
     * Transfer complaint to department
     *
     * @param  Request $request
     * @param  \App\Models\Complaint $complaint
     * @return \Illuminate\Http\Response
     */
    public function transfer(Request $request, Complaint $complaint)
    {
        Gate::authorize('viewInternal', $complaint);

        $user = Auth::user();
        if (
            !$user->hasUnrestrictedCmsComplaintAccess()
            && ($user->hasRole('Department') || $user->role === 'Department')
            && (empty($complaint->department_id) || !$user->departments()->whereKey($complaint->department_id)->exists())
        ) {
            abort(403, 'You can only transfer complaints currently assigned to your department.');
        }

        if ($complaint->isAwaitingVerification()) {
            Session::flash('error', 'Cannot transfer a complaint while it is awaiting supervisor verification.');
            return redirect()->back();
        }

        if ($request->filled('transfer_department_id')) {
            $complaint->transfer_from = $complaint->department_id;
            $complaint->transfer_from_by = $complaint->assigned_by;
            $complaint->transfer_from_at = $complaint->assigned_at;

            $complaint->department_id = $request->transfer_department_id;
            $complaint->assigned_by = Auth::id();
            $complaint->assigned_at = date('Y-m-d H:i:s');
            $complaint->save();

            complaintLog($complaint, 'transfer');

            Session::flash('success', 'Complaint successfully transferred!');
            return redirect()->route('complaints.index');
        }

        Session::flash('error', 'Complaint not assigned!');
        return redirect()->back();
    }

    /**
     * Reject Complaint
     *
     * @param  Complaint $complaint
     * @return \Illuminate\Http\Response
     */
    public function rejected(Complaint $complaint)
    {
        Gate::authorize('viewInternal', $complaint);

        if ($complaint->isAwaitingVerification()) {
            return response()->json([
                'status' => false,
                'message' => 'Cannot reject a complaint while it is awaiting supervisor verification.',
            ], 422);
        }

        $complaint->complaint_status = Complaint::STATUS_REJECTED;
        $complaint->rejected_by = Auth::id();
        $complaint->save();

        complaintLog($complaint, 'rejected');

        return ['status' => true];
    }

    /**
     * Handle department resolution submission.
     * - If source verification is disabled: preserves existing direct resolution flow unchanged.
     * - If source verification is enabled: records submission & versioned evidence in a transaction
     *   and moves complaint to Awaiting Supervisor Verification (status 5).
     *
     * @param  SubmitComplaintResolutionRequest $request
     * @param  Complaint $complaint
     * @return \Illuminate\Http\Response
     */
    public function resolved(SubmitComplaintResolutionRequest $request, Complaint $complaint)
    {
        $user = Auth::user();

        // Enforce server-side department ownership check
        if (empty($complaint->department_id) || !$user->departments()->whereKey($complaint->department_id)->exists()) {
            abort(403, 'Only users assigned to the complaint\'s current department can submit a resolution.');
        }

        $storedPrivatePaths = [];

        try {
            $result = DB::transaction(function () use ($request, $complaint, $user, &$storedPrivatePaths) {
            /** @var Complaint $locked */
            $locked = Complaint::whereKey($complaint->id)
                ->lockForUpdate()
                ->with('source')
                ->firstOrFail();

            if (!in_array((int) $locked->complaint_status, [Complaint::STATUS_PENDING, Complaint::STATUS_REOPENED], true)) {
                return [
                    'ok' => false,
                    'status_code' => 422,
                    'message' => $locked->isAwaitingVerification()
                        ? 'This complaint is already awaiting supervisor verification.'
                        : 'This complaint cannot be resolved in its current status.',
                ];
            }

            // Re-verify department membership under the row lock
            if (empty($locked->department_id) || !$user->departments()->whereKey($locked->department_id)->exists()) {
                abort(403, 'Only users assigned to the complaint\'s current department can submit a resolution.');
            }

            // -----------------------------------------------------------------
            // PATH A: Verification ENABLED for this source -> Supervisor Review
            // -----------------------------------------------------------------
            if ($locked->requiresSupervisorVerification()) {
                $previousStatus = (int) $locked->complaint_status;
                $nextSubmissionNo = ((int) $locked->resolutionSubmissions()->max('submission_no')) + 1;
                $submittedAt = now();

                $submission = ComplaintResolutionSubmission::create([
                    'complaint_id' => $locked->id,
                    'submission_no' => $nextSubmissionNo,
                    'source_id' => $locked->source_id,
                    'department_id' => $locked->department_id,
                    'pre_submission_status' => $previousStatus,
                    'submitted_by' => $user->id,
                    'submitted_at' => $submittedAt,
                    'department_remarks' => $request->input('remarks'),
                    'review_status' => ComplaintResolutionSubmission::REVIEW_PENDING,
                    'assigned_supervisor_id' => $locked->sourceModel()?->primary_supervisor_id,
                ]);

                $this->storeVerificationAttachment($request, 'attachment', 1, $locked, $submission, $user->id, $storedPrivatePaths);
                $this->storeVerificationAttachment($request, 'attachment_2', 2, $locked, $submission, $user->id, $storedPrivatePaths);

                $locked->pre_verification_status = $previousStatus;
                $locked->complaint_status = Complaint::STATUS_AWAITING_VERIFICATION;
                $locked->verification_status = Complaint::VERIFICATION_PENDING;
                $locked->latest_submission_id = $submission->id;
                $locked->submitted_for_verification_by = $user->id;
                $locked->submitted_for_verification_at = $submittedAt;
                $locked->save();

                $logType = $nextSubmissionNo > 1 ? 'verification_resubmitted' : 'verification_submitted';
                complaintLog($locked, $logType, $submission->id);

                return [
                    'ok' => true,
                    'mode' => 'verification',
                    'message' => 'Resolution reply and evidence submitted for supervisor verification.',
                ];
            }

            // -----------------------------------------------------------------
            // PATH B: Verification DISABLED -> Legacy Direct Resolution (Unchanged)
            // -----------------------------------------------------------------
            if ((int) $locked->complaint_status === Complaint::STATUS_REOPENED) {
                if ($request->hasFile('attachment')) {
                    $extension = $request->file('attachment')->getClientOriginalExtension();
                    $fileName = $locked->complaint_no . '_rr.' . $extension;
                    $request->file('attachment')->storeAs('complaints', $fileName, 'public');
                    $locked->reopen_resolved_attachment = $fileName;
                }

                if ($request->hasFile('attachment_2')) {
                    $extension = $request->file('attachment_2')->getClientOriginalExtension();
                    $fileName = $locked->complaint_no . '_rr2.' . $extension;
                    $request->file('attachment_2')->storeAs('complaints', $fileName, 'public');
                    $locked->reopen_resolved_attachment_2 = $fileName;
                }

                $locked->reopen_resolved_remarks = $request->remarks;
                complaintLog($locked, 'reopen_resolved');
            } else {
                if ($request->hasFile('attachment')) {
                    $extension = $request->file('attachment')->getClientOriginalExtension();
                    $fileName = $locked->complaint_no . '_r.' . $extension;
                    $request->file('attachment')->storeAs('complaints', $fileName, 'public');
                    $locked->resolved_attachment = $fileName;
                }

                if ($request->hasFile('attachment_2')) {
                    $extension = $request->file('attachment_2')->getClientOriginalExtension();
                    $fileName = $locked->complaint_no . '_r2.' . $extension;
                    $request->file('attachment_2')->storeAs('complaints', $fileName, 'public');
                    $locked->resolved_attachment_2 = $fileName;
                }

                $locked->remarks = $request->remarks;
                complaintLog($locked, 'resolved');
            }

            $locked->complaint_status = Complaint::STATUS_RESOLVED;
            $locked->resolved_by = $user->id;
            $locked->resolved_at = date('Y-m-d H:i:s');
            $locked->save();

            return [
                'ok' => true,
                'mode' => 'direct',
                'message' => 'Complaint successfully resolved!',
            ];
            });
        } catch (\Throwable $e) {
            foreach ($storedPrivatePaths as $path) {
                Storage::disk('local')->delete($path);
            }
            throw $e;
        }

        if (!$result['ok']) {
            Session::flash('error', $result['message']);
            return redirect()->route('complaints.show', $complaint->uuid);
        }

        Session::flash('success', $result['message']);

        if ($result['mode'] === 'verification') {
            return redirect()->route('complaints.show', $complaint->uuid);
        }

        return redirect()->route('complaints.index');
    }

    /**
     * Supervisor (or Super Admin emergency override) approves a submitted resolution.
     */
    public function approveVerification(ApproveComplaintVerificationRequest $request, Complaint $complaint)
    {
        $user = Auth::user();

        if (!ComplaintPolicy::canReviewVerification($user, $complaint)) {
            abort(403, 'You are not authorized to verify or approve this complaint.');
        }

        $result = DB::transaction(function () use ($request, $complaint, $user) {
            /** @var Complaint $locked */
            $locked = Complaint::whereKey($complaint->id)
                ->lockForUpdate()
                ->with(['source', 'latestSubmission.attachments'])
                ->firstOrFail();

            if (!ComplaintPolicy::canReviewVerification($user, $locked)) {
                abort(403, 'You are not authorized to verify or approve this complaint.');
            }

            $submission = $locked->latestSubmission;
            if (!$submission || !$submission->isPending()) {
                $submission = $locked->resolutionSubmissions()
                    ->with('attachments')
                    ->where('review_status', ComplaintResolutionSubmission::REVIEW_PENDING)
                    ->orderByDesc('submission_no')
                    ->first();
            }

            if (!$submission) {
                return [
                    'ok' => false,
                    'message' => 'No pending department resolution submission was found for this complaint.',
                ];
            }

            $isOverride = ComplaintPolicy::isSuperAdminOverride($user, $locked);
            $reviewedAt = now();

            $submission->review_status = ComplaintResolutionSubmission::REVIEW_APPROVED;
            $submission->reviewed_by = $user->id;
            $submission->reviewed_at = $reviewedAt;
            $submission->is_super_admin_override = $isOverride;
            $submission->supervisor_remarks = $request->filled('supervisor_remarks')
                ? $request->input('supervisor_remarks')
                : null;
            $submission->save();

            // Sync final approved remarks to legacy complaint columns for exports and summary views.
            // Verification attachments remain exclusively on the private (local) disk and are served
            // only through the authenticated ComplaintVerificationAttachmentController route.
            if ((int) $submission->pre_submission_status === Complaint::STATUS_REOPENED) {
                $locked->reopen_resolved_remarks = Str::limit($submission->department_remarks, 495, '...');
            } else {
                $locked->remarks = Str::limit($submission->department_remarks, 1245, '...');
            }

            $locked->complaint_status = Complaint::STATUS_RESOLVED;
            $locked->verification_status = Complaint::VERIFICATION_APPROVED;
            $locked->resolved_by = $submission->submitted_by;
            $locked->resolved_at = $reviewedAt;
            $locked->verified_by = $user->id;
            $locked->verified_at = $reviewedAt;
            $locked->verified_via_override = $isOverride;
            $locked->save();

            $logType = $isOverride ? 'override_verify_approved' : 'verification_approved';
            complaintLog($locked, $logType, $submission->id);

            return [
                'ok' => true,
                'message' => $isOverride
                    ? 'Complaint resolution approved and marked Resolved (recorded as Super Admin Override).'
                    : 'Complaint resolution verified and marked Resolved.',
            ];
        });

        Session::flash($result['ok'] ? 'success' : 'error', $result['message']);
        return redirect()->route('complaints.show', $complaint->uuid);
    }

    /**
     * Supervisor (or Super Admin emergency override) returns a submitted resolution to the department.
     */
    public function returnVerification(ReturnComplaintVerificationRequest $request, Complaint $complaint)
    {
        $user = Auth::user();

        if (!ComplaintPolicy::canReviewVerification($user, $complaint)) {
            abort(403, 'You are not authorized to return this complaint.');
        }

        $result = DB::transaction(function () use ($request, $complaint, $user) {
            /** @var Complaint $locked */
            $locked = Complaint::whereKey($complaint->id)
                ->lockForUpdate()
                ->with(['source', 'latestSubmission'])
                ->firstOrFail();

            if (!ComplaintPolicy::canReviewVerification($user, $locked)) {
                abort(403, 'You are not authorized to return this complaint.');
            }

            $submission = $locked->latestSubmission;
            if (!$submission || !$submission->isPending()) {
                $submission = $locked->resolutionSubmissions()
                    ->where('review_status', ComplaintResolutionSubmission::REVIEW_PENDING)
                    ->orderByDesc('submission_no')
                    ->first();
            }

            if (!$submission) {
                return [
                    'ok' => false,
                    'message' => 'No pending department resolution submission was found for this complaint.',
                ];
            }

            $isOverride = ComplaintPolicy::isSuperAdminOverride($user, $locked);
            $reviewedAt = now();

            $submission->review_status = ComplaintResolutionSubmission::REVIEW_RETURNED;
            $submission->reviewed_by = $user->id;
            $submission->reviewed_at = $reviewedAt;
            $submission->is_super_admin_override = $isOverride;
            $submission->supervisor_remarks = $request->input('supervisor_remarks');
            $submission->save();

            // Restore exact operational status (0 Pending/Assigned or 3 Reopened)
            $restoreStatus = in_array((int) $locked->pre_verification_status, [Complaint::STATUS_PENDING, Complaint::STATUS_REOPENED], true)
                ? (int) $locked->pre_verification_status
                : Complaint::STATUS_PENDING;

            $locked->complaint_status = $restoreStatus;
            $locked->verification_status = Complaint::VERIFICATION_RETURNED;
            $locked->verification_return_count = ((int) $locked->verification_return_count) + 1;
            $locked->save();

            $logType = $isOverride ? 'override_verify_returned' : 'verification_returned';
            complaintLog($locked, $logType, $submission->id);

            return [
                'ok' => true,
                'message' => $isOverride
                    ? 'Complaint returned to department for revision (recorded as Super Admin Override).'
                    : 'Complaint returned to the concerned department with your instructions.',
            ];
        });

        Session::flash($result['ok'] ? 'success' : 'error', $result['message']);
        return redirect()->route('complaints.show', $complaint->uuid);
    }

    /**
     * Reopen Complaint
     *
     * @param  Request  $request
     * @param  Complaint $complaint
     * @return \Illuminate\Http\Response
     */
    public function reopened(Request $request, Complaint $complaint)
    {
        Gate::authorize('viewInternal', $complaint);

        if ((int) $complaint->complaint_status !== Complaint::STATUS_RESOLVED) {
            Session::flash('error', 'Only resolved complaints can be reopened.');
            return redirect()->back();
        }

        $complaint->complaint_status = Complaint::STATUS_REOPENED;
        $complaint->verification_status = null;
        $complaint->pre_verification_status = null;
        $complaint->reopened_remarks = $request->reopen_remarks;
        $complaint->reopened_by = Auth::id();
        $complaint->reopened_at = date('Y-m-d H:i:s');
        $complaint->save();

        complaintLog($complaint, 'reopened');

        Session::flash('success', 'Complaint successfully reopened!');
        return redirect()->route('complaints.index');
    }

    /**
     * Feedback Complaint
     *
     * @param  Request  $request
     * @param  Complaint $complaint
     * @return \Illuminate\Http\Response
     */
    public function feedback(Request $request, Complaint $complaint)
    {
        Gate::authorize('viewInternal', $complaint);

        if ((int) $complaint->complaint_status !== Complaint::STATUS_RESOLVED) {
            Session::flash('error', 'Feedback can only be recorded after a complaint is finally resolved.');
            return redirect()->back();
        }

        $request->validate([
            'feedback_type' => 'required|string',
            'feedback' => 'nullable|required_if:feedback_type,Not Satisfied,Other|string|max:500',
        ]);

        $complaint->feedback_type = $request->feedback_type;
        $complaint->feedback = ($request->feedback_type === 'Not Satisfied' || $request->feedback_type === 'Other') ? $request->feedback : null;
        $complaint->feedback_at = now();
        $complaint->save();

        complaintLog($complaint, 'feedback');

        Session::flash('success', 'Complaint feedback submitted successfully!');
        return redirect()->route('complaints.index');
    }

    /**
     * Persist an immutable, versioned supporting evidence file on the private (local) disk
     * so unapproved replies and attachments are never directly accessible via public storage.
     */
    protected function storeVerificationAttachment(
        Request $request,
        string $inputName,
        int $slot,
        Complaint $complaint,
        ComplaintResolutionSubmission $submission,
        int $userId,
        array &$storedPrivatePaths
    ): ?string {
        if (!$request->hasFile($inputName)) {
            return null;
        }

        $file = $request->file($inputName);
        $allowedExtensions = ['jpg', 'jpeg', 'png', 'gif', 'webp', 'pdf', 'doc', 'docx', 'ppt', 'pptx', 'mp4', 'mov', 'avi', 'mkv', 'webm'];
        $guessedExt = strtolower((string) ($file->extension() ?: $file->getClientOriginalExtension()));
        $safeExt = in_array($guessedExt, $allowedExtensions, true) ? $guessedExt : 'bin';

        $directory = 'verification-attachments/' . (int) $complaint->id;
        $fileName = 'v' . (int) $submission->id . '_' . $slot . '_' . strtolower(Str::random(8)) . '.' . $safeExt;
        $storedPath = $file->storeAs($directory, $fileName, 'local');

        if ($storedPath === false || $storedPath === '') {
            throw new \RuntimeException('Failed to store verification attachment on private storage.');
        }

        // Register immediately after disk write and BEFORE DB insert so any DB exception triggers cleanup
        $storedPrivatePaths[] = $storedPath;

        ComplaintResolutionAttachment::create([
            'submission_id' => $submission->id,
            'complaint_id' => $complaint->id,
            'file_path' => $storedPath,
            'original_name' => basename((string) $file->getClientOriginalName()),
            'mime_type' => $file->getMimeType() ?: $file->getClientMimeType(),
            'file_size' => $file->getSize(),
            'slot' => $slot,
            'uploaded_by' => $userId,
        ]);

        return $storedPath;
    }

    public function edit(Complaint $complaint)
    {
    }

    public function update(Request $request, Complaint $complaint)
    {
    }

    public function destroy(Complaint $complaint)
    {
    }
}
