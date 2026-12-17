<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\MealReport;
use App\Models\SuccessStory;
use App\Services\Dashboard\DonorReportService;
use App\Services\ExecutiveDashboardService;
use App\Support\FinanceAccess;
use App\Support\ReportFile;
use Illuminate\Http\Request;

class ExecutiveDashboardController extends Controller
{
    public function index(Request $request, ExecutiveDashboardService $service, DonorReportService $donors)
    {
        $years = $donors->years();
        $year = in_array($request->integer('year'), $years, true) ? $request->integer('year') : now()->year;
        $rows = $donors->rows($year);
        $money = FinanceAccess::canView($request->user());

        if (in_array($request->query('export'), ['csv', 'pdf'], true)) {
            return ReportFile::download($request->query('export'), 'Donor report', (string) $year, $donors->export($rows, $year, $money));
        }

        return view('admin.reports.executive-dashboard',[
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
