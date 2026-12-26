<?php

namespace App\Http\Controllers\Admin\Finance;

use App\Http\Controllers\Controller;
use App\Models\FundingSource;
use App\Models\Project;
use App\Models\Workplan;
use App\Services\Finance\BudgetVsActual;
use App\Services\Finance\MonthlyReports;
use App\Support\FinanceAccess;
use App\Support\HrOptions;
use App\Support\ReportFile;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;

class FinanceReportController extends Controller
{
    public function budgetVsActual(Request $request, BudgetVsActual $report)
    {
        $filters = $request->validate([
            'workplan_id' => ['nullable', 'integer'], 'project_id' => ['nullable', 'integer'], 'funding_source' => ['nullable', 'string', 'max:190'],
            'from' => ['nullable', 'date'], 'to' => ['nullable', 'date', 'after_or_equal:from'], 'search' => ['nullable', 'string', 'max:190'],
        ]);
        $data = $report->report($filters) + ['filters' => $filters, 'filterLabels' => $this->filterLabels($filters)];

        return match ($request->query('format')) {
            'pdf' => Pdf::loadView('admin.finance.reports.budget-vs-actual-pdf', $data)->setPaper('a4', 'landscape')->download('budget-vs-actual-'.now()->format('Y-m-d').'.pdf'),
            'csv' => $this->csv($data),
            default => view('admin.finance.reports.budget-vs-actual', $data + [
                'workplans' => Workplan::latest()->get(['id', 'title']),
                'projects' => Project::orderBy('name')->get(['id', 'name']),
                'fundingSources' => FundingSource::activeNames(),
            ]),
        };
    }

    /** Monthly finance, monthly budget, budget monitoring and audit reports. */
    public function monthly(Request $request, string $report, MonthlyReports $reports)
    {
        $data = $request->validate([
            'month' => ['nullable', 'date_format:Y-m'],
            'to_month' => ['nullable', 'date_format:Y-m', 'after_or_equal:month'],
            'currency' => ['nullable', Rule::in(HrOptions::CURRENCIES)],
        ]);
        [$title, $intro] = MonthlyReports::REPORTS[$report];
        $from = Carbon::createFromFormat('!Y-m', $data['month'] ?? now()->format('Y-m'));
        // Only the audit can cover several months.
        $to = $report === 'audit' && ! empty($data['to_month']) ? Carbon::createFromFormat('!Y-m', $data['to_month']) : $from->copy();
        $currency = $data['currency'] ?? 'UGX';
        $built = $reports->build($report, $from, $to, $currency, FinanceAccess::canSeeActivityLog($request->user()));
        $subtitle = $from->format('F Y').($to->gt($from) ? ' to '.$to->format('F Y') : '').' · '.$currency;

        if (in_array($request->query('format'), ['pdf', 'csv'], true)) {
            return ReportFile::download($request->query('format'), $title, $subtitle, $built);
        }

        return view('admin.finance.reports.monthly', [
            'key' => $report, 'title' => $title, 'intro' => $intro, 'subtitle' => $subtitle, 'report' => $built, 'currencies' => HrOptions::CURRENCIES,
            'filters' => ['month' => $from->format('Y-m'), 'to_month' => $to->format('Y-m'), 'currency' => $currency],
        ]);
    }

    private function csv(array $data)
    {
        return response()->streamDownload(function () use ($data) {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF");
            \App\Support\SafeCsv::put($out, ['Budget vs actual', now()->format('d M Y H:i'), implode('; ', $data['filterLabels'])]);
            \App\Support\SafeCsv::put($out, ['Level', 'Activity code', 'Activity', 'Budget line', 'Currency', 'Budget', 'Actual (paid)', 'Pending payment', 'Committed', 'Variance (budget - actual)', 'Burn %', 'Available']);
            foreach ($data['activities'] as $row) {
                $code = $row['activity']->activity_code;
                \App\Support\SafeCsv::put($out, ['Activity', $code, $row['activity']->title, '', $row['currency'], $row['budget'], $row['actual'], $row['pending'], $row['committed'], $row['variance'], $row['burn'], $row['available']]);
                foreach ($row['lines'] as $l) {
                    \App\Support\SafeCsv::put($out, ['Line', $code, $row['activity']->title, $l['line']->label(), $l['line']->currency, $l['budget'], $l['actual'], $l['pending'], $l['committed'], $l['variance'], $l['burn'], $l['available']]);
                }
            }
            $t = $data['totals'];
            \App\Support\SafeCsv::put($out, ['Total', '', '', '', implode('/', $t['currencies']), $t['budget'], $t['actual'], $t['pending'], $t['committed'], $t['variance'], $t['burn'], $t['available']]);
            fclose($out);
        }, 'budget-vs-actual-'.now()->format('Y-m-d').'.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    private function filterLabels(array $filters): array
    {
        return array_values(array_filter([
            ! empty($filters['workplan_id']) ? 'Workplan: '.Workplan::whereKey($filters['workplan_id'])->value('title') : null,
            ! empty($filters['project_id']) ? 'Project: '.Project::whereKey($filters['project_id'])->value('name') : null,
            ! empty($filters['funding_source']) ? 'Funding: '.$filters['funding_source'] : null,
            ! empty($filters['from']) || ! empty($filters['to']) ? 'Paid '.($filters['from'] ?? '…').' to '.($filters['to'] ?? '…') : null,
            ! empty($filters['search']) ? 'Search: '.$filters['search'] : null,
        ]));
    }
}
