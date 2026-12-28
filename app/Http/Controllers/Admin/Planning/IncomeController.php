<?php

namespace App\Http\Controllers\Admin\Planning;

use App\Http\Controllers\Concerns\ExportsTables;
use App\Http\Controllers\Controller;
use App\Models\FundingOpportunity;
use App\Models\FundingSource;
use App\Models\IncomeRecord;
use App\Models\IncomeTarget;
use App\Support\FundingAccess;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/** Income register: what is expected, what came in, and the year's targets. */
class IncomeController extends Controller
{
    use ExportsTables;

    public function index(Request $request)
    {
        $user = $request->user();
        abort_unless(FundingAccess::sees($user), 403);
        $year = $request->integer('year') ?: now()->year;
        abort_unless($year >= 2020 && $year <= now()->year + 10, 404);
        $status = (string) $request->query('status', 'all');
        $query = IncomeRecord::with(['opportunity:id,title', 'recorder:id,name'])
            // Overdue money is chased whichever year it was expected in.
            ->when($status === 'overdue', fn ($q) => $q->overdue(), fn ($q) => $q->ofYear($year))
            ->when(isset(IncomeRecord::STATUSES[$status]), fn ($q) => $q->where('status', $status))
            ->when(trim((string) $request->query('search')), fn ($q, $s) => $q->where(fn ($w) => $w->where('funder', 'like', "%{$s}%")->orWhere('description', 'like', "%{$s}%")->orWhere('receipt_reference', 'like', "%{$s}%")))
            ->orderByRaw('coalesce(received_on, expected_on) desc')->orderByDesc('id');

        if ($format = $this->exportFormat($request)) {
            return $this->exportTable($format, 'Income Register', $query, [
                'Funder or payer' => 'funder', 'Category' => 'category', 'Description' => 'description', 'Opportunity' => 'opportunity.title', 'Use' => fn ($i) => $i->restricted ? 'Restricted' : 'Unrestricted', 'Currency' => 'currency',
                'Expected' => 'amount', 'Expected on' => fn ($i) => $i->expected_on->format('d M Y'), 'Received' => 'received_amount', 'Received on' => fn ($i) => $i->received_on?->format('d M Y'), 'Receipt' => 'receipt_reference', 'Status' => fn ($i) => $i->isOverdue() ? 'Overdue' : IncomeRecord::STATUSES[$i->status],
            ]);
        }
        $rows = IncomeRecord::ofYear($year)->where('status', '!=', 'cancelled')->get(['id', 'status', 'currency', 'amount', 'received_amount']);
        $targets = IncomeTarget::where('year', $year)->pluck('amount', 'currency');

        return view('admin.planning.income', [
            'income' => $query->paginate(25)->withQueryString(), 'year' => $year, 'status' => $status,
            'years' => range(now()->year + 1, min(now()->year, (int) substr((string) (IncomeRecord::min('expected_on') ?? now()->year), 0, 4))),
            'records' => FundingAccess::recordsIncome($user), 'manages' => FundingAccess::manages($user),
            'totals' => $rows->pluck('currency')->merge($targets->keys())->unique()->sort()->mapWithKeys(fn ($c) => [$c => [
                'target' => isset($targets[$c]) ? (float) $targets[$c] : null,
                'received' => (float) $rows->where('currency', $c)->where('status', 'received')->sum('received_amount'),
                'expected' => (float) $rows->where('currency', $c)->where('status', 'expected')->sum('amount'),
            ]]),
            'figures' => ['received' => $rows->where('status', 'received')->count(), 'expected' => $rows->where('status', 'expected')->count(), 'overdue' => IncomeRecord::overdue()->count(), 'unscheduled' => FundingOpportunity::unscheduled()->count()],
            'awards' => FundingOpportunity::where('stage', 'won')->withSum(['income as scheduled' => fn ($q) => $q->where('status', '!=', 'cancelled')], 'amount')->orderByDesc('closed_on')->get(),
            'funders' => FundingSource::activeNames(),
        ]);
    }

    public function store(Request $request)
    {
        abort_unless(FundingAccess::recordsIncome($request->user()), 403);
        $record = IncomeRecord::create($this->data($request, null) + ['created_by' => $request->user()->id]);

        return redirect()->route('admin.planning.income.index', ['year' => $record->expected_on->year])->with('success', 'Expected income added.');
    }

    public function update(Request $request, IncomeRecord $income)
    {
        abort_unless(FundingAccess::recordsIncome($request->user()), 403);
        abort_unless($income->status === 'expected', 422, 'Only expected income can be changed.');
        $income->update($this->data($request, $income));

        return back()->with('success', 'Expected income updated.');
    }

    /** Received, not received after all, cancelled, or expected again. */
    public function step(Request $request, IncomeRecord $income)
    {
        abort_unless(FundingAccess::recordsIncome($request->user()), 403);
        $step = $request->validate(['step' => ['required', 'in:receive,reopen,cancel']])['step'];
        $data = $step !== 'receive' ? [] : $request->validate([
            'received_amount' => ['required', 'numeric', 'gt:0', 'max:9999999999999'],
            'received_on' => ['required', 'date', 'before_or_equal:today'],
            'receipt_reference' => ['nullable', 'string', 'max:120'],
            'rest_on' => ['nullable', 'date'],
        ]);

        $message = DB::transaction(function () use ($request, $income, $step, $data) {
            $income = IncomeRecord::whereKey($income->id)->lockForUpdate()->firstOrFail();
            abort_unless($step === 'reopen' ? $income->status !== 'expected' : $income->status === 'expected', 422, 'This income was changed in the meantime. Open the page again.');
            if ($step === 'receive') {
                $rest = round((float) $income->amount - (float) $data['received_amount'], 2);
                if ($rest > 0 && ! empty($data['rest_on'])) {
                    // Part of the money came: the rest stays expected, and the two still add up to what was expected.
                    IncomeRecord::create($income->only(['funding_opportunity_id', 'funder', 'category', 'description', 'restricted', 'currency']) + ['amount' => $rest, 'expected_on' => $data['rest_on'], 'created_by' => $request->user()->id]);
                    $income->amount = $data['received_amount'];
                }
                $income->update(['status' => 'received', 'received_amount' => $data['received_amount'], 'received_on' => $data['received_on'], 'receipt_reference' => $data['receipt_reference'] ?? null, 'recorded_by' => $request->user()->id]);

                return 'Income recorded as received.';
            }
            $income->update(['status' => $step === 'cancel' ? 'cancelled' : 'expected', 'received_amount' => null, 'received_on' => null, 'receipt_reference' => null, 'recorded_by' => $request->user()->id]);

            return $step === 'cancel' ? 'Expected income cancelled. It stays on record.' : 'Income is expected again.';
        });

        return back()->with('success', $message);
    }

    public function target(Request $request)
    {
        abort_unless(FundingAccess::manages($request->user()), 403);
        $data = $request->validate(['year' => ['required', 'integer', 'between:2020,'.(now()->year + 10)], 'currency' => ['required', Rule::in(FundingOpportunity::CURRENCIES)], 'amount' => ['required', 'numeric', 'min:0', 'max:9999999999999']]);
        IncomeTarget::updateOrCreate(['year' => $data['year'], 'currency' => $data['currency']], ['amount' => $data['amount'], 'set_by' => $request->user()->id]);

        return redirect()->route('admin.planning.income.index', ['year' => $data['year']])->with('success', "Income target for {$data['year']} saved.");
    }

    private function data(Request $request, ?IncomeRecord $income): array
    {
        $award = $request->filled('funding_opportunity_id') ? FundingOpportunity::where('stage', 'won')->find($request->integer('funding_opportunity_id')) : null;
        $data = $request->validate([
            'funding_opportunity_id' => ['nullable', 'integer', Rule::in(array_filter([$award?->id]))],
            'funder' => [$award ? 'nullable' : 'required', 'string', 'max:190'],
            'category' => ['required', Rule::in(IncomeRecord::CATEGORIES)],
            'description' => ['nullable', 'string', 'max:255'],
            'amount' => ['required', 'numeric', 'gt:0', 'max:9999999999999'],
            'currency' => [$award ? 'nullable' : 'required', Rule::in(FundingOpportunity::CURRENCIES)],
            'expected_on' => ['required', 'date'],
            'restricted' => ['required', 'boolean'],
        ], ['funder.required' => 'Choose an award, or enter who pays.', 'currency.required' => 'Choose a currency.']);
        // An award already says who pays and in which currency.
        $data['funder'] = $award?->funder ?? FundingController::funderName($data['funder']);
        $data['currency'] = $award?->currency ?? $data['currency'];
        $data['funding_opportunity_id'] = $award?->id;

        return $data;
    }
}
