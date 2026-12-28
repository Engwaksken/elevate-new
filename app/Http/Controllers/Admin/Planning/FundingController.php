<?php

namespace App\Http\Controllers\Admin\Planning;

use App\Http\Controllers\Concerns\ExportsTables;
use App\Http\Controllers\Controller;
use App\Models\FundingOpportunity;
use App\Models\FundingSource;
use App\Models\StrategicObjective;
use App\Models\User;
use App\Services\NotificationDispatcher;
use App\Support\FundingAccess;
use App\Support\PlanningAccess;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** Fundraising pipeline. A won opportunity puts its funder on the funding source list and goes to finance, who record the money. */
class FundingController extends Controller
{
    use ExportsTables;

    public function __construct(private NotificationDispatcher $notifications) {}

    public function index(Request $request)
    {
        $user = $request->user();
        abort_unless(FundingAccess::opens($user), 403);
        $stage = (string) $request->query('stage', 'open');
        $all = fn () => FundingOpportunity::visibleTo($user);
        $query = $all()->with(['owner:id,name', 'objective:id,code,title', 'income' => fn ($q) => $q->where('status', '!=', 'cancelled')])
            ->when($stage === 'open', fn ($q) => $q->open())
            ->when($stage === 'due', fn ($q) => $q->deadlineWithin(14))
            ->when($stage === 'unscheduled', fn ($q) => $q->unscheduled())
            ->when(isset(FundingOpportunity::STAGES[$stage]), fn ($q) => $q->where('stage', $stage))
            ->when(in_array($request->query('type'), FundingOpportunity::TYPES, true), fn ($q) => $q->where('type', $request->query('type')))
            ->when(trim((string) $request->query('search')), fn ($q, $s) => $q->where(fn ($w) => $w->where('title', 'like', "%{$s}%")->orWhere('funder', 'like', "%{$s}%")))
            ->orderByRaw('deadline is null')->orderBy('deadline')->orderByDesc('id');

        if ($format = $this->exportFormat($request)) {
            return $this->exportTable($format, 'Funding Opportunities', $query, [
                'Opportunity' => 'title', 'Funder' => 'funder', 'Type' => 'type', 'Stage' => fn ($o) => FundingOpportunity::STAGES[$o->stage], 'Currency' => 'currency', 'Amount asked' => 'amount', 'Likelihood %' => 'likelihood',
                'Awarded' => 'awarded_amount', 'Deadline' => fn ($o) => $o->deadline?->format('d M Y'), 'Decision expected' => fn ($o) => $o->decision_on?->format('d M Y'), 'Closed' => fn ($o) => $o->closed_on?->format('d M Y'),
                'Objective' => fn ($o) => $o->objective?->label(), 'Owner' => 'owner.name', 'Next step' => 'next_step',
            ]);
        }
        $manages = FundingAccess::manages($user);

        return view('admin.planning.funding', [
            'opportunities' => $query->paginate(25)->withQueryString(), 'stage' => $stage, 'manages' => $manages,
            'pipeline' => $all()->open()->get(['id', 'amount', 'currency', 'likelihood'])->groupBy('currency')->sortKeys()->map(fn ($rows) => ['count' => $rows->count(), 'total' => (float) $rows->sum('amount'), 'likely' => (float) $rows->sum(fn ($o) => $o->amount * (int) $o->likelihood / 100)]),
            'figures' => ['open' => $all()->open()->count(), 'due' => $all()->deadlineWithin(14)->count(), 'won' => $all()->where('stage', 'won')->whereYear('closed_on', now()->year)->count(), 'unscheduled' => $all()->unscheduled()->count()],
            'funders' => FundingSource::activeNames(), 'objectives' => StrategicObjective::selectable()->orderBy('code')->orderBy('id')->get(['id', 'code', 'title']),
            'staff' => $manages ? User::where('user_type', 'staff')->where('status', 'active')->orderBy('name')->get(['id', 'name']) : collect(),
        ]);
    }

    public function store(Request $request)
    {
        abort_unless(FundingAccess::manages($request->user()), 403);
        $opportunity = FundingOpportunity::create($this->data($request, null) + ['created_by' => $request->user()->id]);
        $this->tell($opportunity, $request->user(), true, $opportunity->stage === 'won');

        return redirect()->route('admin.planning.funding.index')->with('success', "{$opportunity->title} added to the pipeline.");
    }

    public function update(Request $request, FundingOpportunity $opportunity)
    {
        abort_unless($opportunity->canEdit($request->user()), 403);
        $opportunity->fill($this->data($request, $opportunity));
        [$newOwner, $won] = [$opportunity->isDirty('owner_user_id'), $opportunity->isDirty('stage') && $opportunity->stage === 'won'];
        $opportunity->save();
        $opportunity->income()->where('funder', '!=', $opportunity->funder)->update(['funder' => $opportunity->funder]);
        $this->tell($opportunity->load('owner'), $request->user(), $newOwner, $won);

        return back()->with('success', $won ? "{$opportunity->title} is won. Finance has been asked to record when the money is expected." : "{$opportunity->title} updated.");
    }

    public function destroy(Request $request, FundingOpportunity $opportunity)
    {
        abort_unless(FundingAccess::manages($request->user()), 403);
        if ($opportunity->income()->exists()) {
            return back()->withErrors(['opportunity' => 'Income is recorded against this opportunity, so it stays on record.']);
        }
        $opportunity->delete();

        return back()->with('success', "{$opportunity->title} deleted.");
    }

    private function data(Request $request, ?FundingOpportunity $opportunity): array
    {
        $manages = FundingAccess::manages($request->user());
        // Only the people who keep the pipeline record the funder's decision.
        $stages = $manages ? array_keys(FundingOpportunity::STAGES) : FundingOpportunity::OPEN;
        $linked = $opportunity?->income()->where('status', '!=', 'cancelled')->exists() ?? false;
        $data = $request->validate([
            'title' => ['required', 'string', 'max:255'],
            'funder' => ['required', 'string', 'max:190'],
            'type' => ['required', Rule::in(FundingOpportunity::TYPES)],
            'stage' => ['required', $linked ? Rule::in(['won']) : Rule::in($stages)],
            'amount' => ['required', 'numeric', 'gt:0', 'max:9999999999999'],
            'currency' => ['required', $linked ? Rule::in([$opportunity->currency]) : Rule::in(FundingOpportunity::CURRENCIES)],
            'likelihood' => ['nullable', 'integer', 'between:0,100'],
            'deadline' => ['nullable', 'date'],
            'decision_on' => ['nullable', 'date'],
            'awarded_amount' => ['exclude_unless:stage,won', 'required', 'numeric', 'gt:0', 'max:9999999999999'],
            'closed_on' => ['exclude_unless:stage,won,lost,dropped', 'required', 'date', 'before_or_equal:today'],
            'next_step' => ['nullable', 'string', 'max:2000'],
            'notes' => ['nullable', 'string', 'max:5000'],
            'strategic_objective_id' => ['nullable', 'integer', Rule::in([...StrategicObjective::selectable()->pluck('id'), ...array_filter([$opportunity?->strategic_objective_id])])],
            'owner_user_id' => $manages ? ['nullable', 'integer', Rule::in([...User::where('user_type', 'staff')->where('status', 'active')->pluck('id'), ...array_filter([$opportunity?->owner_user_id])])] : ['exclude'],
        ], [
            'stage.in' => $linked ? 'Income is recorded against this award. Cancel that income first.' : 'Ask the person who keeps the pipeline to record the funder\'s decision.',
            'currency.in' => $linked ? 'Income is recorded in '.$opportunity->currency.', so the currency stays.' : 'Choose a currency from the list.',
            'awarded_amount.required' => 'Enter the amount awarded.', 'closed_on.required' => 'Enter the date of the decision.',
        ]);
        $data['funder'] = self::funderName($data['funder'], $data['stage'] === 'won');

        return $data + ['awarded_amount' => null, 'closed_on' => null];
    }

    /** The name as it is on the funding source list, so one funder is never counted as two. */
    public static function funderName(string $name, bool $add = false): string
    {
        $name = trim((string) preg_replace('/\s+/', ' ', $name));
        $source = FundingSource::whereRaw('lower(name) = ?', [mb_strtolower($name)])->first();
        if (! $source && $add) {
            $source = FundingSource::create(['name' => $name, 'is_active' => true]);
        }

        return $source?->name ?? $name;
    }

    private function tell(FundingOpportunity $opportunity, User $by, bool $newOwner, bool $won): void
    {
        if ($newOwner && $opportunity->owner && (int) $opportunity->owner_user_id !== (int) $by->id) {
            $this->notifications->notify($opportunity->owner, 'fundraising', 'You lead a funding opportunity: '.$opportunity->title, "{$by->name} asked you to lead the request to {$opportunity->funder}.".($opportunity->deadline ? ' Deadline: '.$opportunity->deadline->format('d M Y').'.' : ''), route('admin.planning.funding.index', ['search' => $opportunity->title], false));
        }
        if ($won) {
            $this->notifications->notifyMany(PlanningAccess::withPermission('finance.manage')->where('id', '!=', $by->id), 'fundraising', 'Funding won: '.$opportunity->title, "{$opportunity->funder} awarded {$opportunity->currency} ".number_format((float) $opportunity->awarded_amount).'. Record when the money is expected.', route('admin.planning.income.index', ['opportunity' => $opportunity->id], false));
        }
    }
}
