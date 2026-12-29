<?php

namespace App\Http\Controllers\Revenue;

use App\Enums\RevenueComplaintStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\Revenue\AddRevenueCommentRequest;
use App\Http\Requests\Revenue\CloseRevenueComplaintRequest;
use App\Http\Requests\Revenue\ForwardRevenueComplaintRequest;
use App\Http\Requests\Revenue\ReopenRevenueComplaintRequest;
use App\Http\Requests\Revenue\SendBackRevenueComplaintRequest;
use App\Models\RevenueComplaint;
use App\Models\RevenueComplaintLog;
use App\Models\User;
use App\Services\Revenue\RevenueAttachmentStorage;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

class RevenueComplaintActionController extends Controller
{
    public function __construct(protected RevenueAttachmentStorage $attachmentStorage)
    {
    }
    /**
     * Forward the complaint to another authorized Revenue officer.
     */
    public function forward(ForwardRevenueComplaintRequest $request, RevenueComplaint $revenue_complaint)
    {
        $user = Auth::user();
        $recipient = User::findOrFail($request->recipient_id);
        $storedPrivatePaths = [];

        try {
            $result = DB::transaction(function () use ($request, $revenue_complaint, $user, $recipient, &$storedPrivatePaths) {
                /** @var RevenueComplaint $locked */
                $locked = RevenueComplaint::whereKey($revenue_complaint->id)
                    ->lockForUpdate()
                    ->firstOrFail();

                if (!$locked->canBeForwardedBy($user)) {
                    return [
                        'ok' => false,
                        'message' => 'This complaint can no longer be forwarded because its status or custody has changed.',
                    ];
                }

                if ((int) $recipient->id === (int) $locked->current_holder_id) {
                    return [
                        'ok' => false,
                        'message' => 'Cannot forward the complaint to yourself.',
                    ];
                }

                $stack = $locked->custody_stack ?? [];
                $stack[] = (int) $recipient->id;

                $locked->custody_stack = $stack;
                $locked->current_holder_id = $recipient->id;
                $locked->status = RevenueComplaintStatus::IN_PROCESS;
                $locked->save();

                $log = RevenueComplaintLog::create([
                    'revenue_complaint_id' => $locked->id,
                    'user_id' => $user->id,
                    'action' => 'forwarded',
                    'from_user_id' => $user->id,
                    'to_user_id' => $recipient->id,
                    'comments' => $request->instructions,
                ]);

                if ($request->hasFile('attachments')) {
                    foreach ($request->file('attachments') as $file) {
                        $this->attachmentStorage->storePrivate(
                            $file,
                            $locked,
                            $log,
                            $user->id,
                            'forwarding',
                            $storedPrivatePaths
                        );
                    }
                }

                return ['ok' => true];
            });
        } catch (\Throwable $e) {
            $this->attachmentStorage->cleanupStoredFiles($storedPrivatePaths);
            throw $e;
        }

        if (!$result['ok']) {
            return redirect()->route('revenue-matters.complaints.show', $revenue_complaint)
                ->with('error', $result['message']);
        }

        return redirect()->route('revenue-matters.complaints.show', $revenue_complaint)
            ->with('success', "Complaint forwarded to {$recipient->official_label} successfully.");
    }

    /**
     * Send the complaint back to the previous holder in the custody stack.
     */
    public function sendBack(SendBackRevenueComplaintRequest $request, RevenueComplaint $revenue_complaint)
    {
        $user = Auth::user();
        $storedPrivatePaths = [];

        try {
            $result = DB::transaction(function () use ($request, $revenue_complaint, $user, &$storedPrivatePaths) {
                /** @var RevenueComplaint $locked */
                $locked = RevenueComplaint::whereKey($revenue_complaint->id)
                    ->lockForUpdate()
                    ->firstOrFail();

                $stack = $locked->custody_stack ?? [];

                if (count($stack) <= 1) {
                    return [
                        'ok' => false,
                        'message' => 'Cannot send back: You are the root creator of this complaint.',
                    ];
                }

                if (!$locked->canBeSentBackBy($user)) {
                    return [
                        'ok' => false,
                        'message' => 'This complaint can no longer be sent back because its status or custody has changed.',
                    ];
                }

                // Pop current holder from custody stack
                array_pop($stack);
                $previousHolderId = (int) end($stack);

                $locked->custody_stack = array_values($stack);
                $locked->current_holder_id = $previousHolderId;
                $locked->status = RevenueComplaintStatus::IN_PROCESS;
                $locked->save();

                $log = RevenueComplaintLog::create([
                    'revenue_complaint_id' => $locked->id,
                    'user_id' => $user->id,
                    'action' => 'sent_back',
                    'from_user_id' => $user->id,
                    'to_user_id' => $previousHolderId,
                    'comments' => $request->report,
                ]);

                if ($request->hasFile('attachments')) {
                    foreach ($request->file('attachments') as $file) {
                        $this->attachmentStorage->storePrivate(
                            $file,
                            $locked,
                            $log,
                            $user->id,
                            'send_back',
                            $storedPrivatePaths
                        );
                    }
                }

                return [
                    'ok' => true,
                    'previous_holder_id' => $previousHolderId,
                ];
            });
        } catch (\Throwable $e) {
            $this->attachmentStorage->cleanupStoredFiles($storedPrivatePaths);
            throw $e;
        }

        if (!$result['ok']) {
            return redirect()->route('revenue-matters.complaints.show', $revenue_complaint)
                ->with('error', $result['message']);
        }

        $prevUser = User::find($result['previous_holder_id']);
        $prevLabel = $prevUser ? $prevUser->official_label : 'previous holder';

        return redirect()->route('revenue-matters.complaints.show', $revenue_complaint)
            ->with('success', "Complaint sent back to {$prevLabel} successfully.");
    }

    /**
     * Add a progress note or comment to the complaint.
     */
    public function addComment(AddRevenueCommentRequest $request, RevenueComplaint $revenue_complaint)
    {
        $user = Auth::user();
        $storedPrivatePaths = [];

        try {
            DB::transaction(function () use ($request, $revenue_complaint, $user, &$storedPrivatePaths) {
                $log = RevenueComplaintLog::create([
                    'revenue_complaint_id' => $revenue_complaint->id,
                    'user_id' => $user->id,
                    'action' => 'comment_added',
                    'comments' => $request->comment,
                ]);

                if ($request->hasFile('attachments')) {
                    foreach ($request->file('attachments') as $file) {
                        $this->attachmentStorage->storePrivate(
                            $file,
                            $revenue_complaint,
                            $log,
                            $user->id,
                            'comment',
                            $storedPrivatePaths
                        );
                    }
                }
            });
        } catch (\Throwable $e) {
            $this->attachmentStorage->cleanupStoredFiles($storedPrivatePaths);
            throw $e;
        }

        return redirect()->route('revenue-matters.complaints.show', $revenue_complaint)
            ->with('success', 'Progress comment recorded successfully.');
    }

    /**
     * Close the complaint.
     */
    public function close(CloseRevenueComplaintRequest $request, RevenueComplaint $revenue_complaint)
    {
        $user = Auth::user();
        $storedPrivatePaths = [];

        try {
            $result = DB::transaction(function () use ($request, $revenue_complaint, $user, &$storedPrivatePaths) {
                /** @var RevenueComplaint $locked */
                $locked = RevenueComplaint::whereKey($revenue_complaint->id)
                    ->lockForUpdate()
                    ->firstOrFail();

                if (!$locked->canBeClosedBy($user)) {
                    return [
                        'ok' => false,
                        'message' => 'This complaint can no longer be closed because its status or custody has changed.',
                    ];
                }

                $locked->status = RevenueComplaintStatus::CLOSED;
                $locked->closed_by = $user->id;
                $locked->closed_at = now();
                $locked->closing_comments = $request->closing_comments;
                $locked->save();

                $log = RevenueComplaintLog::create([
                    'revenue_complaint_id' => $locked->id,
                    'user_id' => $user->id,
                    'action' => 'closed',
                    'comments' => $request->closing_comments,
                ]);

                if ($request->hasFile('attachment')) {
                    $this->attachmentStorage->storePrivate(
                        $request->file('attachment'),
                        $locked,
                        $log,
                        $user->id,
                        'closing',
                        $storedPrivatePaths
                    );
                }

                return [
                    'ok' => true,
                    'complaint_number' => $locked->complaint_number,
                ];
            });
        } catch (\Throwable $e) {
            $this->attachmentStorage->cleanupStoredFiles($storedPrivatePaths);
            throw $e;
        }

        if (!$result['ok']) {
            return redirect()->route('revenue-matters.complaints.show', $revenue_complaint)
                ->with('error', $result['message']);
        }

        return redirect()->route('revenue-matters.complaints.show', $revenue_complaint)
            ->with('success', "Complaint {$result['complaint_number']} closed successfully.");
    }

    /**
     * Reopen a closed complaint.
     */
    public function reopen(ReopenRevenueComplaintRequest $request, RevenueComplaint $revenue_complaint)
    {
        $user = Auth::user();

        $result = DB::transaction(function () use ($request, $revenue_complaint, $user) {
            /** @var RevenueComplaint $locked */
            $locked = RevenueComplaint::whereKey($revenue_complaint->id)
                ->lockForUpdate()
                ->firstOrFail();

            if (!$locked->canBeReopenedBy($user)) {
                return [
                    'ok' => false,
                    'message' => 'This complaint can no longer be reopened because its status has changed.',
                ];
            }

            $locked->status = RevenueComplaintStatus::IN_PROCESS;
            $locked->reopened_by = $user->id;
            $locked->reopened_at = now();
            $locked->reopening_reason = $request->reopening_reason;
            $locked->current_holder_id = $user->id;
            // Start a new active custody stack with the reopening user (Amendment 5)
            $locked->custody_stack = [$user->id];
            $locked->save();

            RevenueComplaintLog::create([
                'revenue_complaint_id' => $locked->id,
                'user_id' => $user->id,
                'action' => 'reopened',
                'comments' => $request->reopening_reason,
            ]);

            return [
                'ok' => true,
                'complaint_number' => $locked->complaint_number,
            ];
        });

        if (!$result['ok']) {
            return redirect()->route('revenue-matters.complaints.show', $revenue_complaint)
                ->with('error', $result['message']);
        }

        return redirect()->route('revenue-matters.complaints.show', $revenue_complaint)
            ->with('success', "Complaint {$result['complaint_number']} reopened successfully.");
    }
}
