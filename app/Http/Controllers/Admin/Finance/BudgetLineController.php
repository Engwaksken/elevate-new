<?php

namespace App\Http\Controllers\Admin\Finance;

use App\Http\Controllers\Concerns\ExportsTables;
use App\Http\Controllers\Controller;
use App\Models\Activity;
use App\Models\BudgetLine;
use App\Models\FundingSource;
use App\Models\Workplan;
use App\Services\AuditService;
use App\Services\Finance\BudgetBalance;
use App\Services\Finance\BudgetLineImporter;
use App\Support\FinanceAccess;
use App\Support\FinanceCodes;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** Budget lines for every activity, with what is committed, spent and still available. */
class BudgetLineController extends Controller
{
    use ExportsTables;

    public function index(Request $request, BudgetBalance $balance)
    {
        $query = Activity::with(['budgetLines', 'workplan:id,title'])->orderBy('activity_code')->orderBy('title');

        if ($workplan = $request->integer('workplan_id')) {
            $query->where('workplan_id', $workplan);
        }
        if ($search = trim((string) $request->get('search'))) {
            $query->where(fn ($q) => $q->where('title', 'like', "%{$search}%")->orWhere('activity_code', 'like', "%{$search}%")
                ->orWhereHas('budgetLines', fn ($l) => $l->where('description', 'like', "%{$search}%")->orWhere('code', 'like', "%{$search}%")));
        }
        if ($request->get('coverage') === 'missing') {
            $query->whereDoesntHave('budgetLines');
        }

        if ($format = $this->exportFormat($request)) {
            $lines = BudgetLine::with('activity:id,title,activity_code')->whereIn('activity_id', (clone $query)->select('id'))->orderBy('activity_id')->get();
            $positions = $balance->lines($lines);

            return $this->exportTable($format, 'Activity budget lines', BudgetLine::with('activity:id,title,activity_code')->whereIn('id', $lines->pluck('id'))->orderBy('activity_id'), [
                'Activity' => fn ($l) => trim(($l->activity?->activity_code ? $l->activity->activity_code.' ' : '').$l->activity?->title),
                'Code' => 'code',
                'GL code' => 'gl_code',
                'Budget line' => 'description',
                'Category' => 'category',
                'Qty' => fn ($l) => (float) $l->quantity,
                'Unit' => 'unit',
                'Unit cost' => fn ($l) => number_format((float) $l->unit_cost, 2),
                'Frequency' => fn ($l) => (float) $l->frequency,
                'Budget' => fn ($l) => number_format((float) $l->amount, 2),
                'Committed' => fn ($l) => number_format($positions[$l->id]['committed'] ?? 0, 2),
                'Spent' => fn ($l) => number_format($positions[$l->id]['spent'] ?? 0, 2),
                'Available' => fn ($l) => number_format($positions[$l->id]['available'] ?? 0, 2),
                'Currency' => 'currency',
                'Funding source' => 'funding_source',
            ]);
        }

        $activities = $query->paginate(15)->withQueryString();
        $lines = $activities->getCollection()->flatMap->budgetLines;

        return view('admin.finance.budget-lines', [
            'activities' => $activities,
            'positions' => $balance->lines($lines),
            'workplans' => Workplan::latest()->get(['id', 'title']),
            'fundingSourceOptions' => FundingSource::activeNames(),
            'activityOptions' => FinanceAccess::canManage($request->user())
                ? Activity::with('workplan:id,title')->orderBy('workplan_id')->orderBy('activity_code')->orderBy('title')->get(['id', 'workplan_id', 'activity_code', 'title', 'currency'])
                : collect(),
            'stats' => [
                'activities' => Activity::count(),
                'without' => Activity::whereDoesntHave('budgetLines')->count(),
                'lines' => BudgetLine::count(),
                'budget' => BudgetLine::sum('amount'),
            ],
        ]);
    }

    public function store(Request $request, AuditService $audit)
    {
        $line = BudgetLine::create($this->validated($request) + ['created_by' => $request->user()->id]);
        $this->syncActivityBudget($line->activity_id);
        $audit->log('budget_lines', 'created', $line, [], $line->toArray());

        return back()->with('success', "Budget line added: {$line->currency} ".number_format((float) $line->amount, 2).'.');
    }

    /** Several lines for one activity at once, from the "Add budget lines" form. */
    public function storeMany(Request $request, BudgetLineImporter $importer, AuditService $audit)
    {
        $data = $request->validate([
            'activity_id' => ['required', 'exists:activities,id'],
            'lines' => ['required', 'array', 'min:1', 'max:100'],
            'lines.*.code' => ['nullable', 'string', 'max:50'],
            'lines.*.gl_code' => FinanceCodes::glRule(),
            'lines.*.description' => ['nullable', 'string', 'max:255'],
            'lines.*.category' => ['nullable', Rule::in(BudgetLine::CATEGORIES)],
            'lines.*.unit' => ['nullable', 'string', 'max:50'],
            'lines.*.quantity' => ['nullable', 'numeric', 'min:0'],
            'lines.*.unit_cost' => ['nullable', 'numeric', 'min:0'],
            'lines.*.frequency' => ['nullable', 'numeric', 'min:0'],
            'currency' => ['required', 'string', 'size:3'],
            'funding_source' => FundingSource::nameRules(),
        ]);

        // Rows left empty in the form are skipped; a started row needs a description and unit cost.
        $lines = [];
        foreach ($data['lines'] as $i => $line) {
            if (blank($line['description'] ?? null) && blank($line['unit_cost'] ?? null)) {
                continue;
            }
            if (blank($line['description'] ?? null) || blank($line['unit_cost'] ?? null)) {
                throw \Illuminate\Validation\ValidationException::withMessages(["lines.{$i}.description" => 'Row '.($i + 1).' needs a description and a unit cost.']);
            }
            $lines[] = [
                'code' => $line['code'] ?? null,
                'gl_code' => ($line['gl_code'] ?? null) ?: null,
                'description' => $line['description'],
                'category' => $line['category'] ?? null,
                'unit' => $line['unit'] ?? null,
                'quantity' => $line['quantity'] ?? 1,
                'unit_cost' => $line['unit_cost'],
                'frequency' => $line['frequency'] ?? 1,
                'currency' => strtoupper($data['currency']),
                'funding_source' => $data['funding_source'] ?? null,
            ];
        }
        if ($lines === []) {
            throw \Illuminate\Validation\ValidationException::withMessages(['lines' => 'Fill in at least one budget line.']);
        }

        $activity = Activity::findOrFail($data['activity_id']);
        $count = $importer->createMany($activity, $lines, $request->user()->id);
        $audit->log('budget_lines', 'created', $activity, [], ['lines' => $lines]);

        return back()->with('success', "{$count} budget line(s) added to {$activity->title}.");
    }

    public function importTemplate()
    {
        return BudgetLineImporter::templateDownload('budget_lines_upload_template.csv');
    }

    /** Upload budget lines for many activities from a spreadsheet; nothing is saved if any row has a problem. */
    public function import(Request $request, BudgetLineImporter $importer, AuditService $audit)
    {
        $data = $request->validate([
            'file' => ['required', 'file', 'mimes:csv,txt,xls,xlsx', 'max:10240'],
            'workplan_id' => ['nullable', 'exists:workplans,id'],
        ]);

        $rows = \Maatwebsite\Excel\Facades\Excel::toArray([], $request->file('file'))[0] ?? [];
        $result = $importer->import($rows, $request->user()->id, isset($data['workplan_id']) ? (int) $data['workplan_id'] : null);

        if ($result['errors']) {
            return back()->with('error', 'Nothing was imported. Fix these rows and upload the file again.')->with('import_errors', $result['errors']);
        }
        $audit->log('budget_lines', 'imported', null, [], ['lines' => $result['created'], 'activities' => $result['activities']]);

        return back()->with('success', "{$result['created']} budget line(s) imported for {$result['activities']} activit".($result['activities'] === 1 ? 'y' : 'ies').'.');
    }

    public function update(Request $request, BudgetLine $budgetLine, AuditService $audit)
    {
        $old = $budgetLine->toArray();
        $budgetLine->update($this->validated($request, $budgetLine));
        $this->syncActivityBudget($budgetLine->activity_id);
        $audit->log('budget_lines', 'updated', $budgetLine, $old, $budgetLine->fresh()->toArray());

        return back()->with('success', 'Budget line updated.');
    }

    public function destroy(BudgetLine $budgetLine, AuditService $audit)
    {
        if ($budgetLine->requisitions()->exists() || $budgetLine->vouchers()->exists() || $budgetLine->purchaseRequests()->exists()
            || \App\Models\StaffRefund::where('budget_line_id', $budgetLine->id)->exists()) {
            return back()->with('error', 'This budget line has requisitions, vouchers, refunds or purchase requests charged to it and cannot be deleted. Reduce it instead.');
        }
        $old = $budgetLine->toArray();
        $budgetLine->delete();
        $this->syncActivityBudget($old['activity_id']);
        $audit->log('budget_lines', 'deleted', null, $old, []);

        return back()->with('success', 'Budget line deleted.');
    }

    private function validated(Request $request, ?BudgetLine $line = null): array
    {
        $data = $request->validate([
            'activity_id' => [$line ? 'prohibited' : 'required', 'exists:activities,id'],
            'code' => ['nullable', 'string', 'max:50'],
            'gl_code' => FinanceCodes::glRule($line?->gl_code),
            'description' => ['required', 'string', 'max:255'],
            'category' => ['nullable', Rule::in(BudgetLine::CATEGORIES)],
            'unit' => ['nullable', 'string', 'max:50'],
            'quantity' => ['required', 'numeric', 'min:0'],
            'unit_cost' => ['required', 'numeric', 'min:0'],
            'frequency' => ['required', 'numeric', 'min:0'],
            'currency' => ['required', 'string', 'size:3'],
            'funding_source' => FundingSource::nameRules($line?->funding_source),
            'notes' => ['nullable', 'string', 'max:2000'],
        ]);
        $data['currency'] = strtoupper($data['currency']);

        return $data;
    }

    /** The activity's budget is the sum of its lines. */
    private function syncActivityBudget(int $activityId): void
    {
        Activity::whereKey($activityId)->whereHas('workplan', fn ($plan) => $plan->where('level', 'project'))->update(['budget' => BudgetLine::where('activity_id', $activityId)->sum('amount')]);
    }
}
