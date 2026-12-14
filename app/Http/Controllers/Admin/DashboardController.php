<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Services\Dashboard\StaffWorkspaceService;
use App\Services\StaffDashboardService;
use App\Services\StaffTaskService;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;

final class DashboardController extends Controller
{
    public function index(Request $request, StaffDashboardService $dashboard, StaffWorkspaceService $workspaces, StaffTaskService $tasks): View
    {
        $user = $request->user();

        abort_unless($user, 401);

        // Role workspaces (HR, programmes, MEAL, ...) replace the generic organisation
        // overview; administrators and staff without a specialised role keep the overview.
        return view('admin.dashboard', $dashboard->for($user) + [
            'workspaces' => $workspaces->for($user),
            'myWork' => $workspaces->myWork($user),
            'todayTasks' => rescue(fn () => $tasks->today(collect([$user->id])), collect(), report: true),
        ]);
    }
}
