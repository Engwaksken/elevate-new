<?php

namespace App\Http\Controllers\Staff;

use App\Http\Controllers\Controller;
use App\Services\HR\OrgChartService;
use App\Services\HR\OrgChartSheet;
use App\Services\SettingsService;
use App\Support\EmployeeDirectoryAccess;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\View\View;

/** Who reports to whom, open to all staff. */
class OrgChartController extends Controller
{
    public function __construct(private OrgChartService $chart)
    {
    }

    public function __invoke(Request $request): View
    {
        return view('staff.org-chart.index', $this->chart->build() + [
            'canOpenFiles' => EmployeeDirectoryAccess::canView($request->user()),
            'canManage' => EmployeeDirectoryAccess::canManage($request->user()),
        ]);
    }

    /** The chart alone, for the browser's print window. */
    public function print(Request $request): View
    {
        return view('staff.org-chart.sheet', $this->sheet($request));
    }

    /** The same pages as a PDF file. */
    public function pdf(Request $request): Response
    {
        return Pdf::loadView('staff.org-chart.sheet', $this->sheet($request))->setPaper('a4', 'landscape')
            ->download('org-chart-'.now()->format('Y-m-d').'.pdf');
    }

    /** `closed` lists the people whose team is collapsed on the page, so the copy matches the screen. */
    private function sheet(Request $request): array
    {
        $tree = $this->chart->build()['tree'];
        abort_if($tree === [], 404, 'There is no org chart yet. HR needs to set supervisors first.');
        $closed = array_map('intval', array_filter(explode(',', $request->string('closed')->toString()), 'ctype_digit'));

        $name = trim((string) app(SettingsService::class)->get('branding.system_name')) ?: config('app.name');

        return [
            'pages' => app(OrgChartSheet::class)->pages($tree, $closed),
            'title' => 'Org Chart',
            'heading' => $name.' Org Chart',
        ];
    }
}
