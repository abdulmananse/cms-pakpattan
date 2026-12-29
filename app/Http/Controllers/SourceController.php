<?php

namespace App\Http\Controllers;

use App\Http\Requests\SourceRequest;
use App\Models\Permission;
use App\Models\Source;
use App\Models\SourceVerificationLog;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Session;
use Illuminate\Validation\ValidationException;
use Yajra\DataTables\Facades\DataTables;

class SourceController extends Controller
{
    /**
     * Display a listing of the resource.
     *
     * @return \Illuminate\Http\Response
     */
    public function index(Request $request)
    {
        if ($request->ajax()) {
            $sources = Source::with('primarySupervisor')
                ->withCount('awaiting_verification_complaints');

            if (!$request->filled('order')) {
                $sources->orderBy('ordering', 'asc');
            }

            return Datatables::of($sources)
                ->addColumn('requires_verification', function ($source) {
                    $badge = $source->requires_verification
                        ? '<span class="badge bg-primary">Enabled</span>'
                        : '<span class="badge bg-light text-dark border">Disabled</span>';

                    if ($source->awaiting_verification_complaints_count > 0) {
                        $badge .= ' <span class="badge bg-warning text-dark" title="Complaints awaiting verification">'
                            . (int) $source->awaiting_verification_complaints_count . ' pending</span>';
                    }

                    return $badge;
                })
                ->addColumn('primary_supervisor', function ($source) {
                    if (!$source->primarySupervisor) {
                        return '<span class="text-muted">—</span>';
                    }

                    $label = e($source->primarySupervisor->official_label);
                    if (!$source->primarySupervisor->is_active) {
                        $label .= ' <span class="badge bg-danger">Inactive</span>';
                    }

                    return $label;
                })
                ->addColumn('is_active', function ($source) {
                    return getStatusBadge($source->is_active);
                })
                ->addColumn('action', function ($source) {
                    $statusAction = '   <td>
                                            <div class="overlay-edit">
                                                <a href="' . route('sources.edit', $source->uuid) . '" class="btn btn-icon btn-secondary" title="Edit Source"><i class="feather icon-edit-2"></i></a>
                                                <a href="' . route('sources.updateStatus', $source->uuid) . '" class="btn btn-icon ' . ($source->is_active == 1 ? 'btn-danger' : 'btn-success') . ' btn-status" title="Toggle Active Status"><i class="feather ' . ($source->is_active == 1 ? 'icon-x-circle' : 'icon-check-circle') . '"></i></a>
                                                <a href="' . route('sources.destroy', $source->uuid) . '" class="btn btn-icon btn-danger btn-delete" title="Delete Source"><i class="feather icon-trash-2"></i></a>
                                            </div>
                                        </td>';
                    return $statusAction;
                })
                ->rawColumns(['requires_verification', 'primary_supervisor', 'is_active', 'action'])
                ->make(true);
        }

        return view('sources.index');
    }

    /**
     * Show the form for creating a new resource.
     *
     * @return \Illuminate\Http\Response
     */
    public function create()
    {
        $canConfigureVerification = $this->canConfigureVerification();
        $supervisors = $canConfigureVerification ? $this->getEligibleSupervisors() : collect();
        $pendingVerificationCount = 0;
        $verificationLogs = collect();

        return view('sources.create', get_defined_vars());
    }

    /**
     * Store a newly created resource in storage.
     *
     * @param  \App\Http\Requests\SourceRequest  $request
     * @return \Illuminate\Http\Response
     */
    public function store(SourceRequest $request)
    {
        $data = $request->only(['name', 'ordering']);
        $canConfigureVerification = $this->canConfigureVerification();

        if ($canConfigureVerification && $request->has('verification_config_present')) {
            $data['requires_verification'] = (bool) $request->input('requires_verification', false);
            $data['primary_supervisor_id'] = $request->input('primary_supervisor_id') ?: null;
            $data['verification_updated_by'] = Auth::id();
            $data['verification_updated_at'] = now();
        }

        DB::transaction(function () use ($data, $canConfigureVerification, $request) {
            $source = Source::create($data);

            if ($canConfigureVerification && $request->has('verification_config_present')) {
                if (!empty($source->primary_supervisor_id)) {
                    $this->ensureSupervisorPermission((int) $source->primary_supervisor_id);
                }

                if ($source->requires_verification || !empty($source->primary_supervisor_id)) {
                    SourceVerificationLog::create([
                        'source_id' => $source->id,
                        'changed_by' => Auth::id(),
                        'old_requires_verification' => null,
                        'new_requires_verification' => (bool) $source->requires_verification,
                        'old_supervisor_id' => null,
                        'new_supervisor_id' => $source->primary_supervisor_id,
                        'created_at' => now(),
                    ]);
                }
            }
        });

        Session::flash('success', 'Source successfully added!');

        return redirect()->route('sources.index');
    }

    /**
     * Display the specified resource.
     *
     * @param  int  $id
     * @return \Illuminate\Http\Response
     */
    public function show($id)
    {
        //
    }

    /**
     * Show the form for editing the specified resource.
     *
     * @param  \App\Models\Source $source
     * @return \Illuminate\Http\Response
     */
    public function edit(Source $source)
    {
        $canConfigureVerification = $this->canConfigureVerification();
        $supervisors = $canConfigureVerification ? $this->getEligibleSupervisors($source->primary_supervisor_id) : collect();
        $pendingVerificationCount = $source->awaiting_verification_complaints()->count();
        $verificationLogs = $canConfigureVerification
            ? $source->verificationLogs()->with(['changedByUser', 'oldSupervisor', 'newSupervisor'])->limit(10)->get()
            : collect();

        return view('sources.edit', get_defined_vars());
    }

    /**
     * Update the specified resource in storage.
     *
     * @param  \App\Http\Requests\SourceRequest  $request
     * @param  \App\Models\Source $source
     * @return \Illuminate\Http\Response
     */
    public function update(SourceRequest $request, Source $source)
    {
        $data = $request->only(['name', 'ordering']);
        $canConfigureVerification = $this->canConfigureVerification();
        $inFlightWarning = null;

        DB::transaction(function () use ($request, $source, &$data, $canConfigureVerification, &$inFlightWarning) {
            /** @var Source $lockedSource */
            $lockedSource = Source::whereKey($source->id)->lockForUpdate()->firstOrFail();

            $oldRequires = (bool) $lockedSource->requires_verification;
            $oldSupervisorId = $lockedSource->primary_supervisor_id ? (int) $lockedSource->primary_supervisor_id : null;

            if ($canConfigureVerification && $request->has('verification_config_present')) {
                $newRequires = (bool) $request->input('requires_verification', false);
                $newSupervisorId = $request->input('primary_supervisor_id') ? (int) $request->input('primary_supervisor_id') : null;

                $pendingCount = $lockedSource->awaiting_verification_complaints()->count();
                if ($newSupervisorId === null && $pendingCount > 0) {
                    throw ValidationException::withMessages([
                        'primary_supervisor_id' => 'Cannot remove the primary supervisor while complaints are awaiting supervisor verification for this source. Assign another active supervisor instead.',
                    ]);
                }

                $data['requires_verification'] = $newRequires;
                $data['primary_supervisor_id'] = $newSupervisorId;

                $configChanged = ($oldRequires !== $newRequires) || ($oldSupervisorId !== $newSupervisorId);
                if ($configChanged) {
                    $data['verification_updated_by'] = Auth::id();
                    $data['verification_updated_at'] = now();
                }

                $lockedSource->update($data);

                if ($newSupervisorId) {
                    $this->ensureSupervisorPermission($newSupervisorId);
                }

                if ($configChanged) {
                    SourceVerificationLog::create([
                        'source_id' => $lockedSource->id,
                        'changed_by' => Auth::id(),
                        'old_requires_verification' => $oldRequires,
                        'new_requires_verification' => $newRequires,
                        'old_supervisor_id' => $oldSupervisorId,
                        'new_supervisor_id' => $newSupervisorId,
                        'created_at' => now(),
                    ]);
                }

                if ($oldRequires && !$newRequires && $pendingCount > 0) {
                    $inFlightWarning = "Verification disabled for future submissions. {$pendingCount} complaint(s) currently awaiting verification remain in the verification queue until an authorized decision is made.";
                }
            } else {
                $lockedSource->update($data);
            }
        });

        Session::flash('success', 'Source successfully updated!');
        if ($inFlightWarning) {
            Session::flash('warning', $inFlightWarning);
        }

        return redirect()->route('sources.index');
    }

    /**
     * Remove the specified resource from storage.
     *
     * @param  \App\Models\Source $source
     * @return \Illuminate\Http\Response
     */
    public function destroy(Source $source)
    {
        if ($source) {
            if ($source->complaints()->exists()) {
                return $this->sendResponse(false, 'Cannot delete a source that has existing complaints. Deactivate it instead.', [], 422);
            }

            $source->delete();
            return $this->sendResponse(true, 'Source successfully deleted!');
        }

        return $this->sendResponse(false, 'Source not found!', [], 404);
    }

    /**
     * Update Status
     *
     * @param  \App\Models\Source $source
     * @return \Illuminate\Http\Response
     */
    public function updateStatus(Source $source)
    {
        if ($source) {
            $source->is_active = !$source->is_active;
            $source->save();

            return $this->sendResponse(true, 'Source status successfully updated!');
        }

        return $this->sendResponse(false, 'Source not found!', [], 404);
    }

    protected function canConfigureVerification(): bool
    {
        $user = Auth::user();
        return (bool) ($user && ($user->hasRole('Super Admin') || $user->can('Sources Verification Configure')));
    }

    /**
     * Load active internal General CMS users eligible to serve as primary supervisor.
     * Excludes Complainant accounts and strictly Land Revenue-only users.
     */
    protected function getEligibleSupervisors(?int $currentSupervisorId = null)
    {
        return User::with('roles')
            ->where(function ($q) use ($currentSupervisorId) {
                $q->where('is_active', 1);
                if ($currentSupervisorId) {
                    $q->orWhere('id', $currentSupervisorId);
                }
            })
            ->where(function ($q) {
                $q->whereNull('role')->orWhere('role', '!=', 'Complainant');
            })
            ->orderBy('name')
            ->get()
            ->filter(function (User $u) use ($currentSupervisorId) {
                if ($currentSupervisorId && (int) $u->id === (int) $currentSupervisorId) {
                    return true;
                }
                if ($u->hasRole('Complainant') || $u->role === 'Complainant') {
                    return false;
                }
                if ($u->isRevenueOnly()) {
                    return false;
                }
                return true;
            })
            ->mapWithKeys(function (User $u) {
                $roles = $u->getRoleNames()->implode(', ');
                $roleSuffix = $roles ? " [{$roles}]" : '';
                $inactiveTag = !$u->is_active ? ' (INACTIVE)' : '';
                return [$u->id => "{$u->official_label}{$roleSuffix}{$inactiveTag}"];
            });
    }

    /**
     * Ensure an officer designated as primary supervisor by Super Admin holds
     * the Complaints Verify Resolution permission without creating any new role.
     */
    protected function ensureSupervisorPermission(int $userId): void
    {
        $supervisor = User::find($userId);
        if (!$supervisor) {
            return;
        }

        $permission = Permission::where('name', 'Complaints Verify Resolution')
            ->where('guard_name', 'web')
            ->first();

        if ($permission && !$supervisor->can('Complaints Verify Resolution')) {
            $supervisor->givePermissionTo($permission);
        }
    }
}
