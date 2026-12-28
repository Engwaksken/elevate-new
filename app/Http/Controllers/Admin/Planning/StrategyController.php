<?php

namespace App\Http\Controllers\Admin\Planning;

use App\Http\Controllers\Concerns\ExportsTables;
use App\Http\Controllers\Controller;
use App\Models\Indicator;
use App\Models\IndicatorResult;
use App\Models\PlanChange;
use App\Models\StrategicGoal;
use App\Models\StrategicObjective;
use App\Models\StrategicPlan;
use App\Models\User;
use App\Services\NotificationDispatcher;
use App\Services\Planning\PlanChangeService;
use App\Services\Planning\PlanningProgressService;
use App\Support\PlanningAccess;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** Strategic Plan Tracker: goals, objectives, indicators with annual targets, and progress on them. */
class StrategyController extends Controller
{
    use ExportsTables;

    public function __construct(private PlanChangeService $changes, private PlanningProgressService $progress, private NotificationDispatcher $notifications) {}

    public function index(Request $request)
    {
        $user = $request->user();
        abort_unless(PlanningAccess::opens($user), 403);
        $plans = StrategicPlan::query()->when(! PlanningAccess::monitors($user), fn ($q) => $q->whereIn('status', ['active', 'closed']))->orderByDesc('start_year')->orderByDesc('id')->get();
        $plan = $plans->firstWhere('id', $request->integer('plan')) ?? $plans->firstWhere('status', 'active') ?? $plans->first();
        abort_if($request->filled('plan') && $plan?->id !== $request->integer('plan'), 404);
        $year = $plan ? (in_array($request->integer('year'), $plan->years(), true) ? $request->integer('year') : max($plan->start_year, min($plan->end_year, now()->year))) : now()->year;
        $plan?->load(['approver:id,name', 'goals.responsible:id,name', 'goals.objectives.responsible:id,name', 'goals.objectives.indicators.targets', 'goals.objectives.indicators.results', 'goals.objectives.deliverables.workplan', 'goals.objectives.deliverables.department:id,name']);

        $rows = collect();
        foreach ($plan?->goals ?? [] as $goal) {
            foreach ($goal->objectives as $objective) {
                $rows->put($objective->id, [
                    'goal' => $goal, 'objective' => $objective,
                    'progress' => $this->progress->objectiveProgress($objective, $year),
                    'deliverables' => $this->progress->objectiveDeliverables($objective, $year),
                    'indicators' => $objective->indicators->map(fn (Indicator $i) => ['indicator' => $i] + $this->progress->indicator($i, $year)),
                ]);
            }
        }

        if ($plan && $format = $this->exportFormat($request)) {
            return $this->exportTable($format, $plan->title.' '.$year, $this->exportRows($rows), [
                'Goal' => 'goal', 'Objective' => 'objective', 'Responsible' => 'responsible', 'Work plan progress %' => 'progress',
                'Indicator' => 'indicator', 'Unit' => 'unit', "Target $year" => 'target', 'Verified result' => 'actual', 'Achieved %' => 'percent',
            ], ['Year' => $year]);
        }

        $measured = $rows->flatMap(fn ($r) => $r['indicators'])->filter(fn ($i) => $i['percent'] !== null);

        return view('admin.planning.strategy', [
            'plans' => $plans, 'plan' => $plan, 'year' => $year, 'rows' => $rows,
            'canManage' => PlanningAccess::manages($user),
            'canApprove' => $plan && PlanningAccess::canApproveStrategy($user, $plan),
            'canVerify' => $user->hasPermission('indicators.verify'),
            'locked' => $plan?->status === 'active',
            'staff' => PlanningAccess::manages($user) ? self::staff() : collect(),
            'freeIndicators' => PlanningAccess::manages($user) ? Indicator::whereNull('strategic_objective_id')->orderBy('name')->get(['id', 'name', 'code']) : collect(),
            'stats' => [
                'goals' => $plan?->goals->count() ?? 0,
                'objectives' => $rows->count(),
                'started' => $rows->filter(fn ($r) => (float) $r['progress'] > 0)->count(),
                'progress' => ($known = $rows->pluck('progress')->filter(fn ($p) => $p !== null))->isEmpty() ? null : round($known->avg(), 1),
                'met' => $measured->where('percent', '>=', 100)->count(),
                'measured' => $measured->count(),
                'indicators' => $rows->sum(fn ($r) => $r['indicators']->count()),
            ],
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        abort_unless(PlanningAccess::manages($request->user()), 403);
        $plan = StrategicPlan::create($this->planData($request) + ['created_by' => $request->user()->id]);

        return $this->to($plan, 'Strategic plan started. Add its goals and objectives, then submit it for approval.');
    }

    public function update(Request $request, StrategicPlan $plan): RedirectResponse
    {
        abort_unless(PlanningAccess::manages($request->user()), 403);

        return $this->done($plan, $this->changes->change($request->user(), $plan, $this->planData($request), $this->reason($request)), 'Strategic plan saved.');
    }

    /** Submit, approve, return or close the whole plan. */
    public function step(Request $request, StrategicPlan $plan): RedirectResponse
    {
        $user = $request->user();
        $data = $request->validate(['step' => ['required', 'in:submit,approve,return,close'], 'comment' => [Rule::requiredIf($request->input('step') === 'return'), 'nullable', 'string', 'max:2000']]);

        if ($data['step'] === 'submit') {
            abort_unless(PlanningAccess::manages($user) && $plan->status === 'draft', 403);
            if (! $plan->goals()->exists() || $plan->goals()->whereDoesntHave('objectives')->exists()) {
                return back()->withErrors(['plan' => 'Add at least one goal, and at least one objective under every goal, before submitting.']);
            }
            $plan->update(['status' => 'submitted', 'submitted_by' => $user->id]);
            $this->notifications->notifyMany(PlanningAccess::withPermission('planning.approve')->where('id', '!=', $user->id), 'planning', 'Strategic plan awaiting approval', "{$user->name} submitted {$plan->title}.", route('admin.planning.strategy.index', ['plan' => $plan->id]));

            return $this->to($plan, 'Strategic plan submitted for approval.');
        }
        if ($data['step'] === 'close') {
            abort_unless(PlanningAccess::approves($user) && $plan->status === 'active', 403);
            $plan->update(['status' => 'closed']);

            return $this->to($plan, 'Strategic plan closed. It stays on record.');
        }

        abort_unless($plan->status === 'submitted' && PlanningAccess::canApproveStrategy($user, $plan), 403, 'Somebody other than the author approves the strategic plan.');
        if ($data['step'] === 'approve') {
            if (StrategicPlan::where('status', 'active')->where('start_year', '<=', $plan->end_year)->where('end_year', '>=', $plan->start_year)->exists()) {
                return back()->withErrors(['plan' => 'Another active strategic plan covers some of these years. Close it first.']);
            }
            $plan->update(['status' => 'active', 'approved_by' => $user->id, 'approved_at' => now(), 'review_comment' => $data['comment'] ?? null]);
        } else {
            $plan->update(['status' => 'draft', 'review_comment' => $data['comment']]);
        }
        if ($author = User::find($plan->submitted_by)) {
            $this->notifications->notify($author, 'planning', $data['step'] === 'approve' ? 'Strategic plan approved' : 'Strategic plan returned for changes', $plan->title.'. '.($data['comment'] ?? ''), route('admin.planning.strategy.index', ['plan' => $plan->id]));
        }

        return $this->to($plan, $data['step'] === 'approve' ? 'Strategic plan approved and active.' : 'Strategic plan returned for changes.');
    }

    public function storeGoal(Request $request, StrategicPlan $plan): RedirectResponse
    {
        return $this->add($request, $plan, 'goal', $this->itemData($request), 'Goal added.');
    }

    public function updateGoal(Request $request, StrategicGoal $goal): RedirectResponse
    {
        return $this->save($request, $goal, $this->itemData($request));
    }

    public function destroyGoal(Request $request, StrategicGoal $goal): RedirectResponse
    {
        return $this->remove($request, $goal);
    }

    public function storeObjective(Request $request, StrategicGoal $goal): RedirectResponse
    {
        return $this->add($request, $goal, 'objective', $this->itemData($request), 'Objective added.');
    }

    public function updateObjective(Request $request, StrategicObjective $objective): RedirectResponse
    {
        return $this->save($request, $objective, $this->itemData($request));
    }

    public function destroyObjective(Request $request, StrategicObjective $objective): RedirectResponse
    {
        return $this->remove($request, $objective);
    }

    /** A new indicator, or one MEAL already keeps, with a target for each year of the plan. */
    public function storeIndicator(Request $request, StrategicObjective $objective): RedirectResponse
    {
        $years = array_map('strval', $objective->goal->plan->years());
        $data = $request->validate([
            'indicator_id' => ['nullable', 'integer', Rule::exists('indicators', 'id')->whereNull('strategic_objective_id')],
            'name' => ['required_without:indicator_id', 'nullable', 'string', 'max:255'],
            'unit_of_measure' => ['nullable', 'string', 'max:100'],
            'baseline_numeric' => ['nullable', 'numeric'],
            'responsible_user_id' => ['nullable', Rule::in(self::staff()->modelKeys())],
            'targets' => ['nullable', 'array:'.implode(',', $years)],
            'targets.*' => ['nullable', 'numeric', 'min:0'],
        ]);
        if (! empty($data['indicator_id'])) {
            $data = ['indicator_id' => $data['indicator_id'], 'name' => Indicator::whereKey($data['indicator_id'])->value('name'), 'targets' => $data['targets'] ?? []];
        }

        return $this->add($request, $objective, 'indicator', $data, 'Indicator added.');
    }

    /** Takes the indicator out of the strategic plan; MEAL keeps it with its results. */
    public function destroyIndicator(Request $request, Indicator $indicator): RedirectResponse
    {
        return $this->remove($request, $indicator);
    }

    public function storeTarget(Request $request, Indicator $indicator): RedirectResponse
    {
        $plan = $this->strategyOf($indicator);
        $data = $request->validate(['year' => ['required', 'integer', Rule::in($plan->years())], 'target_numeric' => ['required', 'numeric', 'min:0']]);
        $target = $indicator->targets()->where('period_type', 'annual')->where('period_label', (string) $data['year'])->first();

        return $target
            ? $this->save($request, $target, ['target_numeric' => $data['target_numeric']])
            : $this->add($request, $indicator, 'target', ['period_label' => (string) $data['year'], 'target_numeric' => $data['target_numeric']], 'Annual target added.');
    }

    /** A result to be verified by MEAL, as with every other indicator result. */
    public function storeResult(Request $request, Indicator $indicator): RedirectResponse
    {
        $user = $request->user();
        $plan = $this->strategyOf($indicator);
        abort_unless($plan->status === 'active' && PlanningAccess::opens($user), 403);
        abort_unless(PlanningAccess::manages($user) || $user->hasPermission('indicators.manage')
            || in_array((int) $user->id, [(int) $indicator->responsible_user_id, (int) $indicator->strategicObjective->responsible_user_id], true), 403);
        $data = $request->validate(['year' => ['required', 'integer', Rule::in($plan->years())], 'actual_numeric' => ['required', 'numeric'], 'evidence_note' => ['required', 'string', 'max:5000']]);

        IndicatorResult::create([
            'indicator_id' => $indicator->id, 'actual_numeric' => $data['actual_numeric'], 'evidence_note' => $data['evidence_note'], 'reporting_period' => (string) $data['year'],
            'indicator_target_id' => $indicator->targets()->where('period_type', 'annual')->where('period_label', (string) $data['year'])->value('id'),
            'data_source' => 'strategic plan', 'verification_status' => 'submitted', 'entered_by' => $user->id,
        ]);
        $this->notifications->notifyMany(PlanningAccess::withPermission('indicators.verify')->where('id', '!=', $user->id), 'indicator_result', 'Indicator result to verify', "{$user->name} reported a result for {$indicator->name}.", route('admin.planning.strategy.index', ['plan' => $plan->id, 'year' => $data['year']]));

        return $this->to($plan, 'Result recorded. It counts once somebody else has verified it.', $data['year']);
    }

    /* ------------------------------------------------------------ helpers */

    private function add(Request $request, $parent, string $item, array $data, string $message): RedirectResponse
    {
        abort_unless(PlanningAccess::manages($request->user()), 403);
        $plan = $this->strategyOf($parent);

        return $this->done($plan, $this->changes->add($request->user(), $parent, $item, $data, $this->reason($request)), $message);
    }

    private function save(Request $request, $subject, array $data): RedirectResponse
    {
        abort_unless(PlanningAccess::manages($request->user()), 403);
        $plan = $this->strategyOf($subject);

        return $this->done($plan, $this->changes->change($request->user(), $subject, $data, $this->reason($request)), 'Saved.');
    }

    private function remove(Request $request, $subject): RedirectResponse
    {
        abort_unless(PlanningAccess::manages($request->user()), 403);
        $plan = $this->strategyOf($subject);

        return $this->done($plan, $this->changes->remove($request->user(), $subject, $this->reason($request)), 'Removed.');
    }

    private function strategyOf($subject): StrategicPlan
    {
        return PlanChangeService::strategy($subject) ?? abort(404);
    }

    private function reason(Request $request): ?string
    {
        return $request->validate(['reason' => ['nullable', 'string', 'max:2000']])['reason'] ?? null;
    }

    private function done(StrategicPlan $plan, ?PlanChange $change, string $message): RedirectResponse
    {
        return $this->to($plan, $change ? 'The strategic plan is approved, so your change was sent for approval. Nothing changes until then.' : $message);
    }

    private function to(StrategicPlan $plan, string $message, ?int $year = null): RedirectResponse
    {
        return redirect()->route('admin.planning.strategy.index', array_filter(['plan' => $plan->id, 'year' => $year]))->with('success', $message);
    }

    private function planData(Request $request): array
    {
        return $request->validate([
            'title' => ['required', 'string', 'max:255'],
            'start_year' => ['required', 'integer', 'between:2020,2100'],
            'end_year' => ['required', 'integer', 'gte:start_year', 'lte:'.($request->integer('start_year') + 9)],
            'description' => ['nullable', 'string', 'max:10000'],
        ]);
    }

    private function itemData(Request $request): array
    {
        return $request->validate([
            'code' => ['nullable', 'string', 'max:30'], 'title' => ['required', 'string', 'max:255'],
            'description' => ['nullable', 'string', 'max:10000'], 'responsible_user_id' => ['nullable', Rule::in(self::staff()->modelKeys())],
        ]);
    }

    public static function staff()
    {
        return User::where('user_type', 'staff')->where('status', 'active')->orderBy('name')->get(['id', 'name']);
    }

    private function exportRows($rows): \Illuminate\Support\Collection
    {
        return $rows->flatMap(function ($row) {
            $base = ['goal' => $row['goal']->title, 'objective' => $row['objective']->label(), 'responsible' => $row['objective']->responsible?->name, 'progress' => $row['progress']];

            return $row['indicators']->isEmpty() ? [$base + ['indicator' => '', 'unit' => '', 'target' => '', 'actual' => '', 'percent' => '']]
                : $row['indicators']->map(fn ($i) => $base + ['indicator' => $i['indicator']->name, 'unit' => $i['indicator']->unit_of_measure,
                    'target' => $i['target'] ? (float) $i['target']->target_numeric : '', 'actual' => $i['actual'] ?? '', 'percent' => $i['percent'] ?? ''])->all();
        })->values();
    }
}
