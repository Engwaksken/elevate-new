<?php

namespace App\Http\Controllers\Staff;

use App\Http\Controllers\Controller;
use App\Services\HR\OrgChartService;
use App\Support\EmployeeDirectoryAccess;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** Who reports to whom, open to all staff. */
class OrgChartController extends Controller
{
    public function __invoke(Request $request, OrgChartService $chart): View
    {
        return view('staff.org-chart.index', $chart->build() + [
            'canOpenFiles' => EmployeeDirectoryAccess::canView($request->user()),
            'canManage' => EmployeeDirectoryAccess::canManage($request->user()),
        ]);
    }
}
