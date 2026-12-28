@php
    $videoExt = ['mp4', 'mov', 'avi', 'mkv', 'webm'];
@endphp

<div class="card mt-3">
    <div class="card-header d-flex justify-content-between align-items-center" style="background: #334155; color: #fff;">
        <span>
            <i class="feather icon-clock me-1"></i>
            Resolution &amp; Supervisor Verification Audit History
        </span>
        <span class="badge bg-light text-dark">
            {{ $complaint->resolutionSubmissions->count() }} Submission Cycle(s)
        </span>
    </div>

    <div class="card-body">
        @if($complaint->resolutionSubmissions->isEmpty())
            <p class="text-muted mb-0">
                No department resolution replies have been submitted for supervisor verification yet.
            </p>
        @else
            @foreach($complaint->resolutionSubmissions as $sub)
                @php
                    $borderClass = match($sub->review_status) {
                        'approved' => 'border-success',
                        'returned' => 'border-danger',
                        default => 'border-primary',
                    };
                    $statusBadge = match($sub->review_status) {
                        'approved' => '<span class="badge bg-success">Approved</span>',
                        'returned' => '<span class="badge bg-danger">Returned to Department</span>',
                        default => '<span class="badge bg-primary">Awaiting Supervisor Review</span>',
                    };
                @endphp

                <div class="border border-2 {{ $borderClass }} rounded p-3 mb-3 bg-white">
                    <div class="d-flex flex-wrap justify-content-between align-items-center mb-2 pb-2 border-bottom">
                        <div>
                            <strong class="me-2">Submission #{{ $sub->submission_no }}</strong>
                            @if((int) $sub->pre_submission_status === \App\Models\Complaint::STATUS_REOPENED)
                                <span class="badge bg-warning text-dark me-1">Reopened Cycle</span>
                            @endif
                            {!! $statusBadge !!}
                            @if($sub->is_super_admin_override)
                                <span class="badge bg-warning text-dark ms-1">
                                    <i class="feather icon-alert-triangle me-1"></i>Super Admin Override
                                </span>
                            @endif
                        </div>
                        <small class="text-muted">
                            Submitted: {{ $sub->submitted_at ? $sub->submitted_at->format('d M Y, h:i A') : '—' }}
                        </small>
                    </div>

                    <div class="row g-2 mb-2">
                        <div class="col-md-6">
                            <small class="text-muted d-block">Submitted By</small>
                            <strong>{{ optional($sub->submittedByUser)->official_label ?? '—' }}</strong>
                            @if($sub->department)
                                <span class="text-muted">({{ $sub->department->name }})</span>
                            @endif
                        </div>
                        <div class="col-md-6">
                            <small class="text-muted d-block">Assigned Supervisor at Submission</small>
                            <strong>{{ optional($sub->assignedSupervisor)->official_label ?? '—' }}</strong>
                        </div>
                    </div>

                    <div class="mb-2">
                        <small class="text-muted d-block">Department Reply / Remarks</small>
                        <div class="p-2 bg-light rounded border urduLabel" style="white-space: pre-wrap;">{{ $sub->department_remarks }}</div>
                    </div>

                    @if($sub->attachments->isNotEmpty())
                        <div class="mb-2">
                            <small class="text-muted d-block mb-1">Evidence Attachments ({{ $sub->attachments->count() }})</small>
                            <div class="d-flex flex-wrap gap-2">
                                @foreach($sub->attachments as $att)
                                    @php
                                        $fileUrl = asset('storage/complaints/' . $att->file_path);
                                    @endphp
                                    <a href="{{ $fileUrl }}" target="_blank" class="btn btn-sm btn-outline-secondary d-inline-flex align-items-center">
                                        <i class="feather icon-paperclip me-1"></i>
                                        <span>{{ $att->original_name }}</span>
                                        <small class="text-muted ms-1">({{ $att->formattedSize() }})</small>
                                    </a>
                                @endforeach
                            </div>
                        </div>
                    @endif

                    @if(!$sub->isPending())
                        <div class="mt-3 pt-2 border-top {{ $sub->isApproved() ? 'bg-success bg-opacity-10' : 'bg-danger bg-opacity-10' }} p-2 rounded">
                            <div class="d-flex flex-wrap justify-content-between align-items-center mb-1">
                                <div>
                                    <strong>
                                        {{ $sub->isApproved() ? 'Approved By:' : 'Returned By:' }}
                                    </strong>
                                    {{ optional($sub->reviewedByUser)->official_label ?? '—' }}
                                    @if($sub->is_super_admin_override)
                                        <span class="badge bg-warning text-dark ms-1">Super Admin Emergency Override</span>
                                    @elseif($sub->assigned_supervisor_id && (int) $sub->assigned_supervisor_id !== (int) $sub->reviewed_by)
                                        <span class="badge bg-info ms-1">Reassigned Supervisor</span>
                                    @endif
                                </div>
                                <small class="text-muted">
                                    Reviewed: {{ $sub->reviewed_at ? $sub->reviewed_at->format('d M Y, h:i A') : '—' }}
                                </small>
                            </div>
                            @if($sub->supervisor_remarks)
                                <div class="mt-1 urduLabel" style="white-space: pre-wrap;">
                                    <strong>{{ $sub->isApproved() ? 'Verification Remarks:' : 'Return Instructions:' }}</strong>
                                    {{ $sub->supervisor_remarks }}
                                </div>
                            @endif
                        </div>
                    @endif
                </div>
            @endforeach
        @endif

        @if($complaint->logs->isNotEmpty())
            <div class="mt-3 pt-2 border-top">
                <h6 class="fw-bold text-secondary mb-2">Chronological Complaint Event Log</h6>
                <div class="table-responsive">
                    <table class="table table-sm table-bordered mb-0">
                        <thead class="table-light">
                            <tr>
                                <th>Timestamp</th>
                                <th>Event</th>
                                <th>User</th>
                                <th>Department</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach($complaint->logs as $log)
                                <tr>
                                    <td>{{ $log->created_at ? $log->created_at->format('d M Y, h:i A') : '—' }}</td>
                                    <td>
                                        {{ $log->label() }}
                                        @if(in_array($log->type, ['override_verify_approved', 'override_verify_returned'], true))
                                            <span class="badge bg-warning text-dark ms-1">Override</span>
                                        @endif
                                    </td>
                                    <td>{{ optional($log->user)->name ?? 'System' }}</td>
                                    <td>{{ optional($log->department)->name ?? '—' }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </div>
        @endif
    </div>
</div>
