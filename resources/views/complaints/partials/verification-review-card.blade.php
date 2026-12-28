@php
    $pendingSubmission = $complaint->latestSubmission;
    $videoExt = ['mp4', 'mov', 'avi', 'mkv', 'webm'];
@endphp

<div class="card border-primary mt-3 mb-3">
    <div class="card-header d-flex justify-content-between align-items-center" style="background: #1e40af; color: #fff;">
        <span>
            <i class="feather icon-shield me-1"></i>
            Supervisor Resolution Verification Review
            @if($pendingSubmission)
                <span class="badge bg-light text-dark ms-2">Submission #{{ $pendingSubmission->submission_no }}</span>
            @endif
        </span>
        @if($isSuperAdminOverride)
            <span class="badge bg-warning text-dark">
                <i class="feather icon-alert-triangle me-1"></i> Emergency Super Admin Override
            </span>
        @endif
    </div>

    <div class="card-body">
        @if($isSuperAdminOverride)
            <div class="alert alert-warning mb-3">
                <i class="feather icon-alert-triangle me-1"></i>
                <strong>Super Admin Emergency Override Mode:</strong>
                The designated primary supervisor for <strong>{{ optional($complaintSource ?? $complaint->sourceModel())->name }}</strong> is
                <strong>{{ optional(($complaintSource ?? $complaint->sourceModel())?->primarySupervisor)->official_label ?? 'Not Assigned' }}</strong>.
                Any Approve or Return action you perform here will be permanently recorded in the audit history as a
                <strong>Super Admin Override</strong>, and written remarks are mandatory.
            </div>
        @endif

        @if($pendingSubmission)
            <div class="bg-light border rounded p-3 mb-4">
                <div class="row mb-2">
                    <div class="col-md-4">
                        <small class="text-muted d-block">Submitted By (Department User)</small>
                        <strong>{{ optional($pendingSubmission->submittedByUser)->official_label ?? '—' }}</strong>
                    </div>
                    <div class="col-md-4">
                        <small class="text-muted d-block">Department</small>
                        <strong>{{ optional($pendingSubmission->department)->name ?? optional($complaint->department)->name ?? '—' }}</strong>
                    </div>
                    <div class="col-md-4">
                        <small class="text-muted d-block">Submitted At</small>
                        <strong>{{ $pendingSubmission->submitted_at ? $pendingSubmission->submitted_at->format('d M Y, h:i A') : '—' }}</strong>
                    </div>
                </div>

                <div class="mt-2">
                    <small class="text-muted d-block">Department Resolution Remarks</small>
                    <div class="p-2 bg-white border rounded urduLabel" style="white-space: pre-wrap;">{{ $pendingSubmission->department_remarks }}</div>
                </div>

                @if($pendingSubmission->attachments->isNotEmpty())
                    <div class="mt-3">
                        <small class="text-muted d-block mb-1">Submitted Supporting Evidence ({{ $pendingSubmission->attachments->count() }})</small>
                        <div class="d-flex flex-wrap gap-3 attachments">
                            @foreach($pendingSubmission->attachments as $att)
                                @php
                                    $ext = strtolower(pathinfo($att->file_path, PATHINFO_EXTENSION));
                                    $downloadUrl = $att->downloadUrl($complaint);
                                    $inlineUrl = $att->downloadUrl($complaint, true);
                                @endphp
                                <div class="text-center border rounded p-2 bg-white">
                                    <a href="{{ $downloadUrl }}" target="_blank" class="d-block">
                                        @if($ext === 'pdf')
                                            <img src="{{ asset('images/pdf_icon.png') }}" alt="PDF" style="width: 90px;" />
                                        @elseif(in_array($ext, ['doc', 'docx']))
                                            <img src="{{ asset('images/doc_icon.jpg') }}" alt="Document" style="width: 90px;" />
                                        @elseif(in_array($ext, ['ppt', 'pptx']))
                                            <img src="{{ asset('images/pptx_icon.png') }}" alt="Presentation" style="width: 90px;" />
                                        @elseif(in_array($ext, $videoExt))
                                            <img src="{{ asset('images/vlc_icon.png') }}" alt="Video" style="width: 90px;" />
                                        @elseif($att->isSafeImage())
                                            <img src="{{ $inlineUrl }}" alt="{{ $att->original_name }}" style="width: 120px;" />
                                        @else
                                            <span class="btn btn-sm btn-outline-secondary my-3">
                                                <i class="feather icon-download me-1"></i>Download File
                                            </span>
                                        @endif
                                    </a>
                                    <small class="d-block text-muted mt-1" style="max-width: 140px; overflow: hidden; text-overflow: ellipsis; white-space: nowrap;" title="{{ $att->original_name }}">
                                        {{ $att->original_name }}
                                    </small>
                                    <small class="text-muted">({{ $att->formattedSize() }})</small>
                                </div>
                            @endforeach
                        </div>
                    </div>
                @endif
            </div>
        @endif

        <div class="row g-3">
            {{-- Approve Form --}}
            <div class="col-md-6">
                <div class="border border-success rounded p-3 h-100 bg-white">
                    <h5 class="text-success fw-bold mb-2">
                        <i class="feather icon-check-circle me-1"></i>
                        {{ $isSuperAdminOverride ? 'Approve Resolution (Super Admin Override)' : 'Approve & Mark Resolved' }}
                    </h5>
                    <form method="POST" action="{{ route('complaints.verification.approve', $complaint->uuid) }}">
                        @csrf
                        <div class="form-group mb-3">
                            <label for="approve_supervisor_remarks" class="form-label {{ $isSuperAdminOverride ? 'required-input' : '' }}">
                                {{ $isSuperAdminOverride ? 'Override Justification / Remarks (Mandatory)' : 'Verification Remarks (Optional)' }}
                            </label>
                            <textarea
                                name="supervisor_remarks"
                                id="approve_supervisor_remarks"
                                class="form-control"
                                rows="3"
                                maxlength="2000"
                                placeholder="{{ $isSuperAdminOverride ? 'Explain why Super Admin emergency override approval is being used...' : 'Optional approval remarks...' }}"
                                {{ $isSuperAdminOverride ? 'required minlength=5' : '' }}
                            >{{ old('supervisor_remarks') }}</textarea>
                        </div>
                        <button type="submit" class="btn btn-success" onclick="return confirm('Confirm approval? This complaint will be marked Resolved.');">
                            <i class="feather icon-check me-1"></i>
                            {{ $isSuperAdminOverride ? 'Approve as Super Admin Override' : 'Approve & Resolve Complaint' }}
                        </button>
                    </form>
                </div>
            </div>

            {{-- Return Form --}}
            <div class="col-md-6">
                <div class="border border-danger rounded p-3 h-100 bg-white">
                    <h5 class="text-danger fw-bold mb-2">
                        <i class="feather icon-corner-up-left me-1"></i>
                        {{ $isSuperAdminOverride ? 'Return to Department (Super Admin Override)' : 'Return to Department for Revision' }}
                    </h5>
                    <form method="POST" action="{{ route('complaints.verification.return', $complaint->uuid) }}">
                        @csrf
                        <div class="form-group mb-3">
                            <label for="return_supervisor_remarks" class="form-label required-input">
                                Mandatory Return Remarks / Instructions
                            </label>
                            <textarea
                                name="supervisor_remarks"
                                id="return_supervisor_remarks"
                                class="form-control"
                                rows="3"
                                maxlength="2000"
                                minlength="5"
                                required
                                placeholder="Specify why the resolution is insufficient and what action/evidence is required from the department..."
                            >{{ old('supervisor_remarks') }}</textarea>
                        </div>
                        <button type="submit" class="btn btn-danger" onclick="return confirm('Return this complaint to the concerned department for revision?');">
                            <i class="feather icon-rotate-ccw me-1"></i>
                            {{ $isSuperAdminOverride ? 'Return as Super Admin Override' : 'Return to Department' }}
                        </button>
                    </form>
                </div>
            </div>
        </div>
    </div>
</div>
