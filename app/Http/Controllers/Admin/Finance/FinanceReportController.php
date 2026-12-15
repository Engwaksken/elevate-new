<?php

namespace App\Http\Controllers\Admin\Finance;

use App\Http\Controllers\Controller;
use App\Models\FundingSource;
use App\Models\Project;
use App\Models\Workplan;
use App\Services\Finance\BudgetVsActual;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Request;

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

    private function csv(array $data)
    {
        return response()->streamDownload(function () use ($data) {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF");
            fputcsv($out, ['Budget vs actual', now()->format('d M Y H:i'), implode('; ', $data['filterLabels'])]);
            fputcsv($out, ['Level', 'Activity code', 'Activity', 'Budget line', 'Currency', 'Budget', 'Actual (paid)', 'Pending payment', 'Committed', 'Variance (budget - actual)', 'Burn %', 'Available']);
            foreach ($data['activities'] as $row) {
                $code = $row['activity']->activity_code;
                fputcsv($out, ['Activity', $code, $row['activity']->title, '', $row['currency'], $row['budget'], $row['actual'], $row['pending'], $row['committed'], $row['variance'], $row['burn'], $row['available']]);
                foreach ($row['lines'] as $l) {
                    fputcsv($out, ['Line', $code, $row['activity']->title, $l['line']->label(), $l['line']->currency, $l['budget'], $l['actual'], $l['pending'], $l['committed'], $l['variance'], $l['burn'], $l['available']]);
                }
            }
            $t = $data['totals'];
            fputcsv($out, ['Total', '', '', '', implode('/', $t['currencies']), $t['budget'], $t['actual'], $t['pending'], $t['committed'], $t['variance'], $t['burn'], $t['available']]);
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
