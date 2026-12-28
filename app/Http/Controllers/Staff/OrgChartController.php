<?php

namespace App\Http\Controllers\Staff;

use App\Http\Controllers\Controller;
use App\Services\HR\OrgChartService;
use App\Services\HR\OrgChartSheet;
use App\Support\EmployeeDirectoryAccess;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\View\View;

/** Who reports to whom, open to all staff. */
class OrgChartController extends Controller
{
    private const HEADING = 'WITU Org Chart';

    public function __construct(private OrgChartService $chart)
    {
    }

    public function __invoke(Request $request): View
    {
        $chart = $this->chart->build();

        return view('staff.org-chart.index', $chart + $this->screen($request, $chart['tree'], []) + [
            'canManage' => EmployeeDirectoryAccess::canManage($request->user()),
        ]);
    }

    /** The chart alone, for the browser's print window, or its pages for the screen after a team was opened or closed. */
    public function print(Request $request): View
    {
        if ($request->boolean('screen')) {
            return view('staff.org-chart._pages', $this->screen($request, $this->chart->build()['tree'], $this->closed($request)));
        }

        return view('staff.org-chart.sheet', $this->sheet($request));
    }

    /** The same pages as a PDF file. */
    public function pdf(Request $request): Response
    {
        return Pdf::loadView('staff.org-chart.sheet', $this->sheet($request))->setPaper('a4', 'landscape')
            ->download('witu-org-chart-'.now()->format('Y-m-d').'.pdf');
    }

    /** `closed` lists the people whose team is collapsed on the page, so the copy matches the screen. */
    private function sheet(Request $request): array
    {
        $tree = $this->chart->build()['tree'];
        abort_if($tree === [], 404, 'There is no org chart yet. HR needs to set supervisors first.');

        return [
            'pages' => app(OrgChartSheet::class)->pages($tree, $this->closed($request)),
            'heading' => self::HEADING,
        ];
    }

    private function screen(Request $request, array $tree, array $closed): array
    {
        return [
            'pages' => $tree ? app(OrgChartSheet::class)->screenPages($tree, $closed) : [],
            'closed' => $closed,
            'heading' => self::HEADING,
            'canOpenFiles' => EmployeeDirectoryAccess::canView($request->user()),
        ];
    }

    /** @return list<int> */
    private function closed(Request $request): array
    {
        return array_values(array_map('intval', array_filter(explode(',', $request->string('closed')->toString()), 'ctype_digit')));
    }
}
