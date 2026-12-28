<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\MealReport;
use App\Models\SuccessStory;
use App\Services\Dashboard\DonorReportService;
use App\Services\ExecutiveDashboardService;
use App\Services\Planning\PerformanceOverview;
use App\Support\FinanceAccess;
use App\Support\PlanningAccess;
use App\Support\ReportFile;
use Illuminate\Http\Request;

class ExecutiveDashboardController extends Controller
{
    public function index(Request $request, ExecutiveDashboardService $service, DonorReportService $donors, PerformanceOverview $performance)
    {
        $user = $request->user();
        $leads = PlanningAccess::manages($user);
        abort_unless($leads || $user->hasPermission('reports.view'), 403);
        $planYears = $leads ? PerformanceOverview::years() : [];
        $planYear = in_array($request->integer('plan_year'), $planYears, true) ? $request->integer('plan_year') : PerformanceOverview::defaultYear();
        $overview = $leads ? $performance->executive($user, $planYear) : null;
        $attention = $leads ? $performance->attention($user, $planYear) : [];
        if ($leads && $request->query('report') === 'performance' && in_array($request->query('export'), ['pdf', 'xlsx'], true)) {
            $list = ['title' => 'Needs attention', 'note' => null, 'columns' => ['Matter' => false, 'Number' => true], 'rows' => array_map(fn ($i) => [$i['label'], $i['value']], $attention), 'total' => null];

            return ReportFile::download($request->query('export'), 'Executive performance report', (string) $planYear, PerformanceOverview::report($overview, [$list], 'Live figures. Currencies are not added together.'));
        }

        $years = $donors->years();
        $year = in_array($request->integer('year'), $years, true) ? $request->integer('year') : now()->year;
        $rows = $donors->rows($year);
        $money = FinanceAccess::canView($request->user());

        if (in_array($request->query('export'), ['csv', 'pdf'], true)) {
            return ReportFile::download($request->query('export'), 'Donor report', (string) $year, $donors->export($rows, $year, $money));
        }

        return view('admin.reports.executive-dashboard',[
            'overview'=>$overview,
            'attention'=>$attention,
            'planYear'=>$planYear,
            'planYears'=>$planYears,
            'stats'=>$service->summary(),
            'period'=>$request->get('period','all'),
            'donors'=>$rows,
            'donorYear'=>$year,
            'donorYears'=>$years,
            'donorMoney'=>$money,
            'donorReports'=>MealReport::where('status','approved')->whereIn('type',['quarterly','annual'])->latest('period_end')->limit(4)->get(['id','title','period_label','approved_at']),
            'donorStories'=>SuccessStory::reportable()->whereIn('consent_scope',['donors','public'])->count(),
        ]);
    }
}
