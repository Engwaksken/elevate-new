<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Services\Dashboard\OperationsDashboardService;
use App\Support\AdministrationAccess;
use App\Support\DashboardAreas;
use App\Models\OperationsRecord;
use App\Models\Risk;
use App\Models\StaffMeeting;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Schema;

/** The Administration, Compliance & Risks and Assets tabs of the staff dashboard, open to whoever is offered the tab. */
class OperationsDashboardController extends Controller
{
    public function __construct(private OperationsDashboardService $service) {}

    public function administration(Request $request)
    {
        $this->authorizeTab($request);

        return view('admin.operations.administration', $this->service->administration($request->user()) + [
            'menu' => AdministrationAccess::menu($request->user()),
            // Until the tables are migrated the rest of the page still works.
            'meetings' => Schema::hasTable('staff_meetings') ? [
                'upcoming' => StaffMeeting::visibleTo($request->user())->upcoming()->orderBy('starts_at')->limit(5)->get(),
                'due' => StaffMeeting::visibleTo($request->user())->minutesDue()->orderByDesc('starts_at')->limit(5)->get(),
                'shared' => StaffMeeting::visibleTo($request->user())->whereNull('cancelled_at')->whereNotNull('minutes_shared_at')->orderByDesc('starts_at')->limit(5)->get(),
            ] : null,
            'requests' => Schema::hasTable('operations_records') ? OperationsRecord::visibleTo($request->user())->open()->where('kind', 'admin')->get(['id', 'category', 'status', 'due_date'])->groupBy('category') : null,
        ]);
    }

    public function compliance(Request $request)
    {
        $this->authorizeTab($request);

        // Until the register's table is migrated the rest of the page still works.
        $register = Schema::hasTable('risk_register') ? [
            'rows' => Risk::active()->with('owner:id,name')->mostSerious()->limit(5)->get(),
            'active' => Risk::active()->count(), 'high' => Risk::active()->ofLevel('high')->count(), 'due' => Risk::reviewDue()->count(),
        ] : null;

        return view('admin.operations.compliance', $this->service->compliance($request->user()) + [
            'register' => $register, 'owners' => $register ? RiskController::owners() : collect(),
            'canManage' => true, 'canDelete' => false,
        ]);
    }

    /** Behind assets.view, like the register itself. */
    public function assets()
    {
        return view('admin.operations.assets', $this->service->assets());
    }

    private function authorizeTab(Request $request): void
    {
        abort_unless(in_array($request->route()->getName(), array_column(DashboardAreas::for($request->user()), 'route'), true), 403);
    }
}
