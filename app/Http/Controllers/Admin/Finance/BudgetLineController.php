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
        if ($budgetLine->requisitions()->exists() || $budgetLine->vouchers()->exists() || $budgetLine->purchaseRequests()->exists()) {
            return back()->with('error', 'This budget line has requisitions, vouchers or purchase requests charged to it and cannot be deleted. Reduce it instead.');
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
        Activity::whereKey($activityId)->update(['budget' => BudgetLine::where('activity_id', $activityId)->sum('amount')]);
    }
}
