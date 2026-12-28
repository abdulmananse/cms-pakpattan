<div class="form-group col-md-6">
    {{ html()->label()->for('name')->text('Name')->class('form-label required-input') }}
    {{ html()->text('name')->class('form-control')->classIf($errors->has('name'), 'error')->placeholder('Name')->maxlength(50)->required() }}
    {!! $errors->first('name', '<label class="error">:message</label>') !!}
</div>
<div class="form-group col-md-6">
    {{ html()->label()->for('ordering')->text('Ordering')->class('form-label required-input') }}
    {{ html()->number('ordering')->class('form-control')->classIf($errors->has('ordering'), 'error')->placeholder('Ordering')->required() }}
    {!! $errors->first('ordering', '<label class="error">:message</label>') !!}
</div>

@if(!empty($canConfigureVerification))
    <input type="hidden" name="verification_config_present" value="1">
    <div class="col-12 mt-3">
        <div class="border rounded p-3 bg-light">
            <h5 class="mb-2 fw-bold text-dark">
                <i class="feather icon-shield me-1 text-primary"></i>
                Supervisor Verification Configuration
                <span class="badge bg-danger ms-1" style="font-size: 0.72rem;">Super Admin Only</span>
            </h5>
            <p class="text-muted small mb-3">
                When enabled, department resolution replies for complaints from this source will move to
                <strong>Awaiting Supervisor Verification</strong> instead of being marked resolved directly.
                Only the designated primary supervisor (or Super Admin emergency override) can approve or return them.
            </p>

            @if(!empty($pendingVerificationCount) && $pendingVerificationCount > 0)
                <div class="alert alert-warning py-2 px-3 mb-3">
                    <i class="feather icon-alert-triangle me-1"></i>
                    <strong>{{ $pendingVerificationCount }} complaint(s)</strong> from this source are currently
                    <strong>Awaiting Supervisor Verification</strong>.
                    Reassigning the primary supervisor will immediately hand over those pending reviews to the new supervisor.
                    Disabling verification will apply only to future submissions — existing pending cases will remain in the verification queue until decided.
                </div>
            @endif

            @php
                $requiresVerificationChecked = (bool) old('requires_verification', isset($source) ? $source->requires_verification : false);
                $selectedSupervisorId = old('primary_supervisor_id', isset($source) ? $source->primary_supervisor_id : null);
            @endphp

            <div class="row align-items-start">
                <div class="form-group col-md-5 mb-3">
                    <div class="form-check form-switch mt-2">
                        <input
                            class="form-check-input"
                            type="checkbox"
                            role="switch"
                            id="requires_verification"
                            name="requires_verification"
                            value="1"
                            {{ $requiresVerificationChecked ? 'checked' : '' }}
                        >
                        <label class="form-check-label fw-semibold" for="requires_verification">
                            Require Supervisor Verification Before Resolution
                        </label>
                    </div>
                    {!! $errors->first('requires_verification', '<label class="error d-block">:message</label>') !!}
                </div>

                <div class="form-group col-md-7 mb-3" id="supervisor_select_wrapper">
                    <label for="primary_supervisor_id" class="form-label" id="primary_supervisor_label">
                        Primary Supervisor <span class="text-danger {{ $requiresVerificationChecked ? '' : 'd-none' }}" id="supervisor_required_star">*</span>
                    </label>
                    <select
                        name="primary_supervisor_id"
                        id="primary_supervisor_id"
                        class="form-select select2-supervisor {{ $errors->has('primary_supervisor_id') ? 'error' : '' }}"
                        {{ $requiresVerificationChecked ? 'required' : '' }}
                    >
                        <option value="">-- Select Primary Supervisor --</option>
                        @foreach($supervisors as $supId => $supLabel)
                            <option value="{{ $supId }}" {{ (string) $selectedSupervisorId === (string) $supId ? 'selected' : '' }}>
                                {{ $supLabel }}
                            </option>
                        @endforeach
                    </select>
                    <small class="text-muted d-block mt-1">
                        Assign one active internal officer. The required verification permission is granted automatically when assigned.
                    </small>
                    {!! $errors->first('primary_supervisor_id', '<label class="error d-block">:message</label>') !!}
                </div>
            </div>

            @if(isset($verificationLogs) && $verificationLogs->isNotEmpty())
                <div class="mt-3 pt-2 border-top">
                    <h6 class="fw-bold text-secondary mb-2">Recent Verification Configuration History</h6>
                    <div class="table-responsive">
                        <table class="table table-sm table-bordered bg-white mb-0">
                            <thead class="table-light">
                                <tr>
                                    <th>Date &amp; Time</th>
                                    <th>Changed By</th>
                                    <th>Verification</th>
                                    <th>Primary Supervisor</th>
                                </tr>
                            </thead>
                            <tbody>
                                @foreach($verificationLogs as $vLog)
                                    <tr>
                                        <td>{{ $vLog->created_at ? $vLog->created_at->format('d M Y, h:i A') : '—' }}</td>
                                        <td>{{ $vLog->changedByUser->name ?? 'System' }}</td>
                                        <td>
                                            @if($vLog->old_requires_verification !== null)
                                                <span class="badge bg-secondary">{{ $vLog->old_requires_verification ? 'Enabled' : 'Disabled' }}</span>
                                                <i class="feather icon-arrow-right mx-1"></i>
                                            @endif
                                            <span class="badge {{ $vLog->new_requires_verification ? 'bg-primary' : 'bg-light text-dark border' }}">
                                                {{ $vLog->new_requires_verification ? 'Enabled' : 'Disabled' }}
                                            </span>
                                        </td>
                                        <td>
                                            {{ $vLog->oldSupervisor->name ?? 'None' }}
                                            <i class="feather icon-arrow-right mx-1"></i>
                                            <strong>{{ $vLog->newSupervisor->name ?? 'None' }}</strong>
                                        </td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                </div>
            @endif
        </div>
    </div>
@endif
