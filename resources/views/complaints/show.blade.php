<x-admin-layout>

    <style>
        .card {
            border-radius: 15px;
            box-shadow: 0 4px 8px rgba(0,0,0,0.05);
        }
        .card-header {
            padding: 15px 15px;
            background: #399268;
            color: white;
            border-radius: 15px 15px 0 0;
            font-size: 1.25rem;
            font-weight: 600;
        }
        .table th {
            width: 200px;
            background-color: #f1f3f5;
        }
        .attachments img {
            width: 150px;
            height: auto;
            border-radius: 10px;
            margin: 5px;
            border: 1px solid #dee2e6;
            transition: transform 0.3s ease;
            cursor: pointer;
        }
        .attachments img:hover {
            transform: scale(1.05);
        }
    </style>

    <!-- [ Main Content ] start -->
    <div class="pcoded-main-container">
        <div class="pcoded-wrapper">
            <div class="pcoded-content">
                <div class="pcoded-inner-content">
                    
                    <!-- [ breadcrumb ] start -->
                    <x-breadcrumb title="Complaint Details" :breadcrumbs="[
                        ['name' => 'Complaints', 'allow' => true, 'link' => route('complaints.index')],
                        ['name' => 'Complaint Details', 'allow' => true, 'link' => '#'],
                    ]" />
                    <!-- [ breadcrumb ] end -->
                    
                    <div class="main-body">
                        <div class="page-wrapper">
                            <!-- [ Main Content ] start -->
                            <div class="row">
                                <!-- [ basic-table ] start -->
                                <div class="col-xl-12">

                                    <div class="card">
                                        <div class="card-header text-center">
                                            Complaint Details
                                        </div>
                                        <div class="card-body">
                                            @if(Session::has('success'))
                                                <div class="alert alert-success alert-dismissible fade show" role="alert">
                                                    {{ Session::get('success') }}
                                                    <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
                                                </div>
                                            @endif
                                            @if(Session::has('error'))
                                                <div class="alert alert-danger alert-dismissible fade show" role="alert">
                                                    {{ Session::get('error') }}
                                                    <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
                                                </div>
                                            @endif
                                            @if(Session::has('warning'))
                                                <div class="alert alert-warning alert-dismissible fade show" role="alert">
                                                    {{ Session::get('warning') }}
                                                    <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
                                                </div>
                                            @endif
                                            @if($errors->any())
                                                <div class="alert alert-danger alert-dismissible fade show" role="alert">
                                                    <ul class="mb-0">
                                                        @foreach($errors->all() as $error)
                                                            <li>{{ $error }}</li>
                                                        @endforeach
                                                    </ul>
                                                    <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
                                                </div>
                                            @endif

                                            @if($complaint->isReturnedForRevision() && $complaint->latestSubmission && $complaint->latestSubmission->isReturned())
                                                <div class="alert alert-danger border-start border-danger border-4">
                                                    <h6 class="fw-bold mb-1">
                                                        <i class="feather icon-corner-up-left me-1"></i>
                                                        Returned by Supervisor for Revision (Submission #{{ $complaint->latestSubmission->submission_no }})
                                                        @if($complaint->latestSubmission->is_super_admin_override)
                                                            <span class="badge bg-warning text-dark ms-1">Super Admin Override</span>
                                                        @endif
                                                    </h6>
                                                    <div class="small text-muted mb-1">
                                                        Returned by <strong>{{ optional($complaint->latestSubmission->reviewedByUser)->official_label ?? 'Supervisor' }}</strong>
                                                        on {{ $complaint->latestSubmission->reviewed_at ? $complaint->latestSubmission->reviewed_at->format('d M Y, h:i A') : '—' }}
                                                    </div>
                                                    <div class="urduLabel" style="white-space: pre-wrap;">{{ $complaint->latestSubmission->supervisor_remarks }}</div>
                                                </div>
                                            @endif

                                            @if($complaint->isAwaitingVerification() && !$canReviewVerification)
                                                <div class="alert alert-info border-start border-primary border-4">
                                                    <i class="feather icon-clock me-1"></i>
                                                    <strong>Awaiting Supervisor Verification:</strong>
                                                    Department reply (Submission #{{ optional($complaint->latestSubmission)->submission_no ?? 1 }}) was submitted on
                                                    <strong>{{ $complaint->submitted_for_verification_at ? $complaint->submitted_for_verification_at->format('d M Y, h:i A') : '—' }}</strong>
                                                    and is pending review by
                                                    <strong>{{ optional($complaintSource?->primarySupervisor)->official_label ?? 'Designated Source Supervisor' }}</strong>.
                                                    Direct resolution is disabled until supervisor approval.
                                                </div>
                                            @endif

                                            <table class="table table-bordered align-middle">
                                            <tbody>
                                                <tr>
                                                    <th>Complaint #</th>
                                                    <td>{{ $complaint->complaint_no }}</td>
                                                    <th>Complaint Time</th>
                                                    <td>{{ date('d M h:i A', strtotime($complaint->complaint_at)) }}</td>
                                                </tr>
                                                
                                                <tr>
                                                    <th>Name</th>
                                                    <td>{{ $complaint->name }}</td>
                                                    <th>Category</th>
                                                    <td>{{ optional($complaint->category)->name }}</td>
                                                </tr>

                                                <tr>
                                                    @if($complaint->cnic)
                                                    <th>CNIC</th>
                                                    <td>{{ addDashesInCNIC($complaint->cnic) }}</td>
                                                    @endif
                                                    @if($complaint->mobile)
                                                    <th>Mobile</th>
                                                    <td>{{ addDashInMobile($complaint->mobile) }}</td>
                                                    @endif
                                                </tr>
                                                <tr>
                                                    <th>Description</th>
                                                    <td colspan="3" class="urduLabel">{{ $complaint->description }}</td>
                                                </tr>
                                                <tr>
                                                    <th>Location</th>
                                                    <td class="urduLabel">{{ $complaint->location }}</td>
                                                    <th>Source</th>
                                                    <td>{{ optional($complaint->source)->name }}</td>
                                                </tr>
                                                <tr>
                                                    <th>Complaint By</th>
                                                    <td>{{ optional($complaint->complaint_by)->name }}</td>
                                                    <th>Complaint Status</th>
                                                    <td>{!! getComplaintStatusBadge($complaint) !!}</td>
                                                </tr>
                                                <tr>
                                                    <th>Attachments</th>
                                                    <td class="attachments" colspan="3" >
                                                        @if($complaint->attachment)
                                                            @php
                                                                $ext = strtolower(pathinfo($complaint->attachment, PATHINFO_EXTENSION));
                                                                $videoExt = ['mp4', 'mov', 'avi', 'mkv', 'webm'];
                                                            @endphp
                                                            <a href="{{ asset('storage/complaints/' . $complaint->attachment) }}" target="_blank">
                                                                @if($ext === 'pdf')
                                                                    <img src="{{ asset('images/pdf_icon.png') }}" alt="PDF" />
                                                                @elseif($ext === 'docx')
                                                                    <img src="{{ asset('images/doc_icon.jpg') }}" alt="Doc" />
                                                                @elseif($ext === 'pptx')
                                                                    <img src="{{ asset('images/pptx_icon.png') }}" alt="PPTX" />
                                                                @elseif(in_array($ext, $videoExt))
                                                                    <img src="{{ asset('images/vlc_icon.png') }}" alt="Video" />
                                                                @else
                                                                    <img src="{{ asset('storage/complaints/' . $complaint->attachment) }}" />
                                                                @endif
                                                            </a>
                                                        @endif

                                                        
           
                                                        @if(in_array($complaint->complaint_status, [1, 3]) && $complaint->resolved_attachment)
                                                            
                                                            @if($complaint->attachment)
                                                            <img src="{{ asset('images/arrow.png') }}" alt="Arrow" style="border:none;width:50px;" />
                                                            @endif
                                                            
                                                            @php
                                                                $resolvedExt = strtolower(pathinfo($complaint->resolved_attachment, PATHINFO_EXTENSION));
                                                                $videoExt = ['mp4', 'mov', 'avi', 'mkv', 'webm'];
                                                            @endphp
                                                            <a href="{{ asset('storage/complaints/' . $complaint->resolved_attachment) }}" target="_blank" class="_ms-1">
                                                                @if($resolvedExt === 'pdf')
                                                                    <img src="{{ asset('images/pdf_icon.png') }}" alt="PDF" />
                                                                @elseif($resolvedExt === 'docx')
                                                                    <img src="{{ asset('images/doc_icon.jpg') }}" alt="Doc" />
                                                                @elseif($resolvedExt === 'pptx')
                                                                    <img src="{{ asset('images/pptx_icon.png') }}" alt="PPTX" />
                                                                @elseif(in_array($resolvedExt, $videoExt))
                                                                    <img src="{{ asset('images/vlc_icon.png') }}" alt="Video" />
                                                                @else
                                                                    <img src="{{ asset('storage/complaints/' . $complaint->resolved_attachment) }}"  />
                                                                @endif
                                                            </a>
                                                        @endif

                                                        @if(in_array($complaint->complaint_status, [1, 3]) && $complaint->resolved_attachment_2)
                                                            @php
                                                                $resolvedExt = strtolower(pathinfo($complaint->resolved_attachment_2, PATHINFO_EXTENSION));
                                                                $videoExt = ['mp4', 'mov', 'avi', 'mkv', 'webm'];
                                                            @endphp
                                                            <a href="{{ asset('storage/complaints/' . $complaint->resolved_attachment_2) }}" target="_blank" class="_ms-2">
                                                                @if($resolvedExt === 'pdf')
                                                                    <img src="{{ asset('images/pdf_icon.png') }}" alt="PDF" />
                                                                @elseif($resolvedExt === 'docx')
                                                                    <img src="{{ asset('images/doc_icon.jpg') }}" alt="Doc" />
                                                                @elseif($resolvedExt === 'pptx')
                                                                    <img src="{{ asset('images/pptx_icon.png') }}" alt="PPTX" />
                                                                @elseif(in_array($resolvedExt, $videoExt))
                                                                    <img src="{{ asset('images/vlc_icon.png') }}" alt="Video" />
                                                                @else
                                                                    <img src="{{ asset('storage/complaints/' . $complaint->resolved_attachment_2) }}" />
                                                                @endif
                                                            </a>
                                                        @endif

                                                        @if($complaint->complaint_status == 1 && $complaint->reopen_resolved_attachment)
                                                            
                                                            <img src="{{ asset('images/arrow.png') }}" alt="Arrow" style="border:none;width:50px;" />
                                                            
                                                            @php
                                                                $resolvedExt = strtolower(pathinfo($complaint->reopen_resolved_attachment, PATHINFO_EXTENSION));
                                                                $videoExt = ['mp4', 'mov', 'avi', 'mkv', 'webm'];
                                                            @endphp
                                                            <a href="{{ asset('storage/complaints/' . $complaint->reopen_resolved_attachment) }}" target="_blank" class="_ms-1">
                                                                @if($resolvedExt === 'pdf')
                                                                    <img src="{{ asset('images/pdf_icon.png') }}" alt="PDF" />
                                                                @elseif($resolvedExt === 'docx')
                                                                    <img src="{{ asset('images/doc_icon.jpg') }}" alt="Doc" />
                                                                @elseif($resolvedExt === 'pptx')
                                                                    <img src="{{ asset('images/pptx_icon.png') }}" alt="PPTX" />
                                                                @elseif(in_array($resolvedExt, $videoExt))
                                                                    <img src="{{ asset('images/vlc_icon.png') }}" alt="Video" />
                                                                @else
                                                                    <img src="{{ asset('storage/complaints/' . $complaint->reopen_resolved_attachment) }}"  />
                                                                @endif
                                                            </a>
                                                        @endif

                                                        @if($complaint->complaint_status == 1 && $complaint->reopen_resolved_attachment_2)
                                                            @php
                                                                $resolvedExt = strtolower(pathinfo($complaint->reopen_resolved_attachment_2, PATHINFO_EXTENSION));
                                                                $videoExt = ['mp4', 'mov', 'avi', 'mkv', 'webm'];
                                                            @endphp
                                                            <a href="{{ asset('storage/complaints/' . $complaint->reopen_resolved_attachment_2) }}" target="_blank" class="_ms-2">
                                                                @if($resolvedExt === 'pdf')
                                                                    <img src="{{ asset('images/pdf_icon.png') }}" alt="PDF" />
                                                                @elseif($resolvedExt === 'docx')
                                                                    <img src="{{ asset('images/doc_icon.jpg') }}" alt="Doc" />
                                                                @elseif($resolvedExt === 'pptx')
                                                                    <img src="{{ asset('images/pptx_icon.png') }}" alt="PPTX" />
                                                                @elseif(in_array($resolvedExt, $videoExt))
                                                                    <img src="{{ asset('images/vlc_icon.png') }}" alt="Video" />
                                                                @else
                                                                    <img src="{{ asset('storage/complaints/' . $complaint->reopen_resolved_attachment_2) }}" />
                                                                @endif
                                                            </a>
                                                        @endif

                                                        @if($complaint->complaint_status == 1 && isset($approvedVerificationAttachments) && $approvedVerificationAttachments->isNotEmpty())
                                                            @if($complaint->attachment || $complaint->resolved_attachment)
                                                                <img src="{{ asset('images/arrow.png') }}" alt="Arrow" style="border:none;width:50px;" />
                                                            @endif
                                                            @foreach($approvedVerificationAttachments as $att)
                                                                @php
                                                                    $resolvedExt = strtolower(pathinfo($att->file_path, PATHINFO_EXTENSION));
                                                                    $videoExt = ['mp4', 'mov', 'avi', 'mkv', 'webm'];
                                                                @endphp
                                                                <a href="{{ $att->downloadUrl($complaint) }}" target="_blank" class="_ms-1" title="{{ $att->original_name }}">
                                                                    @if($resolvedExt === 'pdf')
                                                                        <img src="{{ asset('images/pdf_icon.png') }}" alt="PDF" />
                                                                    @elseif(in_array($resolvedExt, ['doc', 'docx']))
                                                                        <img src="{{ asset('images/doc_icon.jpg') }}" alt="Doc" />
                                                                    @elseif(in_array($resolvedExt, ['ppt', 'pptx']))
                                                                        <img src="{{ asset('images/pptx_icon.png') }}" alt="PPTX" />
                                                                    @elseif(in_array($resolvedExt, $videoExt))
                                                                        <img src="{{ asset('images/vlc_icon.png') }}" alt="Video" />
                                                                    @elseif($att->isSafeImage())
                                                                        <img src="{{ $att->downloadUrl($complaint, true) }}" alt="{{ $att->original_name }}" />
                                                                    @else
                                                                        <span class="btn btn-sm btn-outline-secondary">
                                                                            <i class="feather icon-download me-1"></i>{{ $att->original_name }}
                                                                        </span>
                                                                    @endif
                                                                </a>
                                                            @endforeach
                                                        @endif

                                                    </td>
                                                </tr>
                                                @if($complaint->transfer_from > 0)
                                                <tr>
                                                    <th>Transfer From</th>
                                                    <td>{{ optional($complaint->transfer_from_department)->name }}</td>
                                                    <th>Transfer By</th>
                                                    <td>{{ optional($complaint->assigned_user)->name }}</td>
                                                </tr>
                                                @endif
                                                
                                                @if($complaint->department_id > 0)
                                                <tr>
                                                    <th>Department</th>
                                                    <td>{{ optional($complaint->department)->name }}</td>
                                                    <th>Assigned By</th>
                                                    <td>{{ optional($complaint->assigned_user)->name }} 
                                                        @if($complaint->assigned_at)
                                                        ({{ date('d M h:i A', strtotime($complaint->assigned_at)) }})
                                                        @endif
                                                    </td>
                                                </tr>
                                                @endif

                                                @if($showVerificationHistory)
                                                <tr>
                                                    <th>Source Verification</th>
                                                    <td>
                                                        @if($requiresVerification)
                                                            <span class="badge bg-primary">Enabled</span>
                                                        @else
                                                            <span class="badge bg-secondary">Disabled (Historical/In-Flight)</span>
                                                        @endif
                                                        @if($complaint->verification_return_count > 0)
                                                            <span class="badge bg-warning text-dark ms-1">Returned {{ $complaint->verification_return_count }}x</span>
                                                        @endif
                                                    </td>
                                                    <th>Primary Supervisor</th>
                                                    <td>{{ optional($complaintSource?->primarySupervisor)->official_label ?? '—' }}</td>
                                                </tr>
                                                @if($complaint->verified_at)
                                                <tr>
                                                    <th>Verified &amp; Approved By</th>
                                                    <td>
                                                        {{ optional($complaint->verifiedUser)->official_label ?? '—' }}
                                                        @if($complaint->verified_via_override)
                                                            <span class="badge bg-warning text-dark ms-1">Super Admin Override</span>
                                                        @endif
                                                    </td>
                                                    <th>Verified At</th>
                                                    <td>{{ $complaint->verified_at->format('d M Y, h:i A') }}</td>
                                                </tr>
                                                @endif
                                                @endif

                                                @if(in_array($complaint->complaint_status, [1, 3]))
                                                <tr>
                                                    <th>Resolved By</th>
                                                    <td>{{ optional($complaint->resolved_user)->name }}</td>
                                                    <th>Resolved At</th>
                                                    <td>{{ date('d M h:i A', strtotime($complaint->resolved_at)) }}</td>
                                                </tr>
                                                <tr>
                                                    <th>Remarks</th>
                                                    <td colspan="3" class="urduLabel">{{ $complaint->remarks }}</td>
                                                </tr>
                                                @endif

                                                @if($complaint->reopened_remarks != NULL)
                                                <tr>
                                                    <th>Reopened By</th>
                                                    <td>{{ optional($complaint->reopened_user)->name }}</td>
                                                    <th>Reopened Remarks</th>
                                                    <td class="urduLabel">{{ $complaint->reopened_remarks }}</td>
                                                </tr>
                                                @endif

                                                @if($complaint->reopen_resolved_remarks != NULL)
                                                <tr>
                                                    <th>Reopened Resolved Remarks</th>
                                                    <td colspan="3" class="urduLabel">{{ $complaint->reopen_resolved_remarks }}</td>
                                                </tr>
                                                @endif

                                                @if($complaint->feedback_type != NULL)
                                                <tr>
                                                    <th>Feedback</th>
                                                    <td colspan="3" class="urduLabel">
                                                        {{ $complaint->feedback_type }} ({{ date('d M h:i A', strtotime($complaint->feedback_at)) }})<br/>
                                                        {{ $complaint->feedback }}
                                                    </td>
                                                </tr>
                                                @endif

                                            </tbody>
                                            </table>
                                        </div>
                                        
                                        @canany(['Complaints Assigned', 'Complaints Rejected'])
                                            @if($complaint->complaint_status == 0 && $complaint->department_id == NULL)
                                            {{ html()->form('POST', route('complaints.assigned', $complaint->uuid))->id('formValidation')->open() }}
                                                <div class="card-body row">
                                                    <h4 class="form-label">Assign To Department</h4>
                                                    <div class="form-group col-md-4">
                                                        {{ html()->label()->for('department_id')->text('Department')->class('form-label required-input') }}
                                                        {{ html()->select('department_id', $departments, null)->class('form-select select2')->placeholder('Select Department')->required() }}
                                                    </div>
                                                    <div class="card-footer d-flex justify-content-end">
                                                        @can('Complaints Rejected')
                                                        <button type="button" class="btn btn-danger btn-reject me-2">Rejected</button>
                                                        @endcan
                                                        @can('Complaints Assigned')
                                                        <button type="submit" class="btn btn-primary">Assign</button>
                                                        @endcan
                                                    </div>
                                                </div>
                                            {{ html()->form()->close() }}
                                            @endif
                                        @endcan

                                        @canany(['Complaints Reassigned'])
                                            @if(($complaint->complaint_status == 0 && $complaint->department_id != NULL) || $complaint->complaint_status == 3)
                                            {{ html()->form('POST', route('complaints.assigned', $complaint->uuid))->id('formValidation')->open() }}
                                                <div class="card-body row">
                                                    <h4 class="form-label">Re-Assign To Department</h4>
                                                    <div class="form-group col-md-4">
                                                        {{ html()->label()->for('department_id')->text('Department')->class('form-label required-input') }}
                                                        {{ html()->select('department_id', $departments, null)->class('form-select select2')->placeholder('Select Department')->required() }}
                                                    </div>
                                                    <div class="card-footer d-flex justify-content-end">
                                                        <button type="submit" class="btn btn-primary">Re-Assign</button>
                                                    </div>
                                                </div>
                                            {{ html()->form()->close() }}
                                            @endif
                                        @endcan

                                        @canany(['Complaints Transfer'])
                                            @if($complaint->complaint_status == 0 && $complaint->department_id != NULL && $complaint->transfer_from == NULL)
                                            {{ html()->form('POST', route('complaints.transfer', $complaint->uuid))->id('formValidation')->open() }}
                                                <div class="card-body row">
                                                    <h4 class="form-label">Transfer To Department</h4>
                                                    <div class="form-group col-md-4">
                                                        {{ html()->label()->for('transfer_department_id')->text('Department')->class('form-label required-input') }}
                                                        {{ html()->select('transfer_department_id', $departments->except($complaint->department_id), null)->class('form-select select2')->placeholder('Select Department')->required() }}
                                                    </div>
                                                    <div class="card-footer d-flex justify-content-end">
                                                        <button type="submit" class="btn btn-primary">Transfer</button>
                                                    </div>
                                                </div>
                                            {{ html()->form()->close() }}
                                            @endif
                                        @endcan

                                        @canany(['Complaints Resolved'])
                                            @if($canSubmitResolution)
                                            {{ html()->form('POST', route('complaints.resolved', $complaint->uuid))->id('formValidation')->attribute('enctype', 'multipart/form-data')->open() }}
                                                <div class="card-body row">
                                                    @if($requiresVerification)
                                                        <h4 class="form-label">
                                                            {{ $complaint->isReturnedForRevision() ? 'Resubmit Revised Resolution for Supervisor Verification' : 'Submit Resolution for Supervisor Verification' }}
                                                        </h4>
                                                        <div class="col-12 mb-2">
                                                            <div class="alert alert-primary py-2 px-3 mb-2">
                                                                <i class="feather icon-shield me-1"></i>
                                                                Supervisor verification is enabled for <strong>{{ optional($complaintSource)->name }}</strong>.
                                                                Submitting this form will change status to <strong>Awaiting Supervisor Verification</strong> for review by
                                                                <strong>{{ optional($complaintSource?->primarySupervisor)->official_label ?? 'the designated supervisor' }}</strong>.
                                                            </div>
                                                        </div>
                                                    @else
                                                        <h4 class="form-label">Resolve Complaint</h4>
                                                    @endif
                                                    <div class="form-group col-md-3">
                                                        {{ html()->label()->for('attachment')->text('Attachment 1')->class('form-label required-input') }} <br/>
                                                        {{ html()->file('attachment')->required() }}
                                                        {!! $errors->first('attachment', '<label class="error">:message</label>') !!}
                                                    </div>
                                                    <div class="form-group col-md-3">
                                                        {{ html()->label()->for('attachment_2')->text('Attachment 2 (Optional)')->class('form-label') }} <br/>
                                                        {{ html()->file('attachment_2') }}
                                                        {!! $errors->first('attachment_2', '<label class="error">:message</label>') !!}
                                                    </div>
                                                    <div class="form-group col-md-6"></div>
                                                    <div class="form-group col-md-6">
                                                        {{ html()->label()->for('remarks')->text('Remarks')->class('form-label required-input') }}
                                                        {{ html()->textarea('remarks', old('remarks'))->class('form-control')->placeholder('Remarks')->required()->maxlength(1200) }}
                                                        {!! $errors->first('remarks', '<label class="error">:message</label>') !!}
                                                    </div>
                                                    <div class="card-footer d-flex justify-content-end">
                                                        @if($requiresVerification)
                                                            <button type="submit" class="btn btn-primary mr-2">
                                                                <i class="feather icon-send me-1"></i>
                                                                {{ $complaint->isReturnedForRevision() ? 'Resubmit for Verification' : 'Submit for Verification' }}
                                                            </button>
                                                        @else
                                                            <button type="submit" class="btn btn-success mr-2">Resolved</button>
                                                        @endif
                                                    </div>
                                                </div>
                                            {{ html()->form()->close() }}
                                            @endif
                                        @endcan

                                        @canany(['Complaints Reopened'])
                                            @if($complaint->complaint_status == 1)
                                            {{ html()->form('POST', route('complaints.reopened', $complaint->uuid))->id('formValidation')->attribute('enctype', 'multipart/form-data')->open() }}
                                                <div class="card-body row">
                                                    <h4 class="form-label">Reopen Complaint</h4>
                                                    <div class="form-group col-md-6">
                                                        {{ html()->label()->for('reopen_remarks')->text('Reopen Remarks')->class('form-label required-input') }}
                                                        {{ html()->textarea('reopen_remarks', null)->class('form-control')->placeholder('Reopen Remarks')->required()->maxlength(500) }}
                                                        {!! $errors->first('reopen_remarks', '<label class="error">:message</label>') !!}
                                                    </div>
                                                    <div class="card-footer d-flex justify-content-end">
                                                        <button type="submit" class="btn btn-success mr-2">Reopened</button>
                                                    </div>
                                                </div>
                                            {{ html()->form()->close() }}
                                            @endif
                                        @endcan

                                        @canany(['Complaints Feedback'])
                                            @if($complaint->complaint_status == 1 && $complaint->feedback_type == NULL)
                                            {{ html()->form('POST', route('complaints.feedback', $complaint->uuid))->id('formValidation')->attribute('enctype', 'multipart/form-data')->open() }}
                                                <div class="card-body row">
                                                    <h4 class="form-label">Complaint Feedback</h4>
                                                    <div class="form-group col-md-6">

                                                        {{ html()->label()->for('feedback_type')->text('Feedback')->class('form-label required-input') }}
                                                        {{ html()->select('feedback_type', ['Satisfied' => 'Satisfied', 'Not Satisfied' => 'Not Satisfied', 'Funds Required' => 'Funds Required', 'Not Responding' => 'Not Responding', 'Other' => 'Other'], null)->id('feedback_type')->class('form-select')->placeholder('Feedback')->required() }}
                                                        {!! $errors->first('feedback_type', '<label class="error">:message</label>') !!}

                                                        <div id="feedback_wrapper" style="display: none;" class="mt-2">
                                                            {{ html()->label()->for('feedback')->text('Remarks')->class('form-label required-input') }}
                                                            {{ html()->textarea('feedback', null)->class('form-control')->placeholder('Remarks')->maxlength(500) }}
                                                            {!! $errors->first('feedback', '<label class="error">:message</label>') !!}
                                                        </div>
                                                    </div>
                                                    <div class="card-footer d-flex justify-content-end">
                                                        <button type="submit" class="btn btn-success mr-2">Submit Feedback</button>
                                                    </div>
                                                </div>
                                            {{ html()->form()->close() }}
                                            @endif
                                        @endcan

                                    </div>

                                    @if($canReviewVerification)
                                        @include('complaints.partials.verification-review-card')
                                    @endif

                                    @if($showVerificationHistory)
                                        @include('complaints.partials.audit-history')
                                    @endif
                                <!-- [ basic-table ] end -->
                            </div>
                            <!-- [ Main Content ] end -->
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
    <!-- [ Main Content ] end -->


    @push('scripts')    
    <script src="{{ asset('js/jquery.validate.min.js') }}"></script>
    <script type="text/javascript">
        _$.ready(function () {
            $('#formValidation').validate();
            
            _$.on('click', '.btn-reject', function (e) {
                e.preventDefault();  

                $.confirm({
                    title: 'Confirm!',
                    content: 'Are you sure! You want to reject this complaint?',
                    type: 'red',
                    typeAnimated: true,
                    closeIcon: true,
                    buttons: {
                        confirm: function () {
                            // loadingOverlay('.btn-reject');
                            $.ajax({
                                type: "get",
                                url: route('complaints.rejected', '{{ $complaint->uuid }}'),
                                dataType: "json",
                                complete:function (res) {
                                    // stopOverlay('.btn-reject');
                                    successMessage('Complaint rejected successfully!');
                                    document.location.href = route('complaints.index');
                                }
                            });                                                                         
                        },
                        cancel: function () { },
                    }
                });

                return false;

            });

            $('#feedback_type').on('change', function() {
                if (this.value === 'Not Satisfied' || this.value === 'Other') {
                    $('#feedback_wrapper').show();
                    $('#feedback').attr('required', true);
                } else {
                    $('#feedback_wrapper').hide();
                    $('#feedback').attr('required', false);
                }
            });
        });
    </script>
    @endpush

</x-admin-layout>