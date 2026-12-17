<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Services\Dashboard\OperationsDashboardService;
use App\Support\DashboardAreas;
use Illuminate\Http\Request;

/** The Administration, Compliance & Risks and Assets tabs of the staff dashboard, open to whoever is offered the tab. */
class OperationsDashboardController extends Controller
{
    public function __construct(private OperationsDashboardService $service) {}

    public function administration(Request $request)
    {
        $this->authorizeTab($request);

        return view('admin.operations.administration', $this->service->administration($request->user()));
    }

    public function compliance(Request $request)
    {
        $this->authorizeTab($request);

        return view('admin.operations.compliance', $this->service->compliance($request->user()));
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
