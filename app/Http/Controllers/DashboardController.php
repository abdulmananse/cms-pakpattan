<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\Complaint;
use App\Models\Department;
use App\Models\Source;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

class DashboardController extends Controller
{
    /**
     * Display a listing of the resource.
     *
     * @return \Illuminate\Http\Response
     */
    public function index(Request $request)
    {
        $user = Auth::user();

        // If user is strictly a Land Revenue user, redirect to Land Revenue Dashboard
        if ($user && $user->isRevenueOnly()) {
            return redirect()->route('revenue-matters.dashboard');
        }

        if ($user && ($user->hasRole('Complainant') || $user->role == 'Complainant')) {
            $complaints = Complaint::where('created_by', Auth::id())->orderBy('updated_at', 'desc')->get();
            return view('home', get_defined_vars()); 
        }

        // Enforce authorization for general CMS dashboard
        if (!$user || !$user->hasGeneralDashboardAccess()) {
            abort(403, 'Unauthorized to view general CMS dashboard.');
        }

        $fiveDaysAgo = now()->subDays(5)->toDateTimeString();

        $summary = Complaint::selectRaw("
            COUNT(*) as total,
            SUM(CASE WHEN complaint_status = 0 AND (department_id IS NULL OR created_at >= ?) THEN 1 ELSE 0 END) as fresh,
            SUM(CASE WHEN complaint_status = 0 AND department_id > 0 AND assigned_at < ? THEN 1 ELSE 0 END) as overdue,
            SUM(CASE WHEN complaint_status = 0 THEN 1 ELSE 0 END) as pending,
            SUM(CASE WHEN complaint_status = 1 THEN 1 ELSE 0 END) as resolved,
            SUM(CASE WHEN complaint_status = 2 THEN 1 ELSE 0 END) as rejected,
            SUM(CASE WHEN complaint_status = 3 THEN 1 ELSE 0 END) as reopen,
            SUM(CASE WHEN complaint_status = 5 THEN 1 ELSE 0 END) as awaiting_verification
        ", [$fiveDaysAgo, $fiveDaysAgo])
        ->roleFilter($user)
        ->filter($request);
        
        $summary = $summary->first();
        $showVerificationCard = $user->hasRole('Super Admin')
            || $user->hasAnySupervisedSources()
            || ((int) ($summary->awaiting_verification ?? 0) > 0);

        if ($user->can('Department Complaint Charts')) {
            $departments = Department::withCount([
                    'pending_complaints' => function ($query) use ($user) {
                        $query->roleFilter($user);
                    },
                    'resolved_complaints' => function ($query) use ($user) {
                        $query->roleFilter($user);
                    },

                    // Fresh complaints
                    'complaints as fresh_complaints_count' => function ($query) use ($user, $fiveDaysAgo) {
                        $query->roleFilter($user)
                            ->where('complaint_status', 0)
                            ->where(function ($q) use ($fiveDaysAgo) {
                                $q->whereNull('department_id')
                                    ->orWhere('created_at', '>=', $fiveDaysAgo);
                            });
                    },

                    // Overdue complaints
                    'complaints as overdue_complaints_count' => function ($query) use ($user, $fiveDaysAgo) {
                        $query->roleFilter($user)
                            ->where('complaint_status', 0)
                            ->where('department_id', '>', 0)
                            ->where('assigned_at', '<', $fiveDaysAgo);
                    },
                ])
                ->get();
        }
        if ($user->can('Source Complaint Charts')) {
            $sourcesQuery = Source::withCount([
                'pending_complaints' => function ($query) use ($user) {
                    $query->roleFilter($user);
                },
                'resolved_complaints' => function ($query) use ($user) {
                    $query->roleFilter($user);
                },
            ]);

            if (!$user->hasUnrestrictedCmsComplaintAccess()) {
                $allowedSourceIds = array_unique(array_filter(array_merge(
                    $user->source_id ? [(int) $user->source_id] : [],
                    $user->activeSupervisedSourceIds(),
                    $user->inFlightSupervisedSourceIds()
                )));
                $sourcesQuery->whereIn('id', !empty($allowedSourceIds) ? $allowedSourceIds : [-1]);
            }

            $sources = $sourcesQuery->get();
        }

        return view('dashboard', get_defined_vars());
    }

    public function landing()
    {
        $summary = Complaint::selectRaw("
            COUNT(*) as total,
            SUM(CASE WHEN complaint_status = 0 AND (department_id IS NULL OR created_at >= DATE_SUB(NOW(), INTERVAL 5 DAY)) THEN 1 ELSE 0 END) as fresh,
            SUM(CASE WHEN complaint_status = 0 AND department_id > 0 AND assigned_at < DATE_SUB(NOW(), INTERVAL 5 DAY) THEN 1 ELSE 0 END) as overdue,
            SUM(CASE WHEN complaint_status = 0 THEN 1 ELSE 0 END) as pending,
            SUM(CASE WHEN complaint_status = 1 THEN 1 ELSE 0 END) as resolved,
            SUM(CASE WHEN complaint_status = 2 THEN 1 ELSE 0 END) as rejected
        ")
        ->first();

        return view('welcome', get_defined_vars());
    }
}
