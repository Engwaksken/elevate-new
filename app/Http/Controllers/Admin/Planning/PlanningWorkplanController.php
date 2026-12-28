<?php

namespace App\Http\Controllers\Admin\Planning;

use App\Http\Controllers\Concerns\ExportsTables;
use App\Http\Controllers\Controller;
use App\Models\Activity;
use App\Models\Department;
use App\Models\FundingSource;
use App\Models\PlanChange;
use App\Models\StrategicObjective;
use App\Models\User;
use App\Models\Workplan;
use App\Services\Finance\BudgetBalance;
use App\Services\NotificationDispatcher;
use App\Services\Planning\PlanChangeService;
use App\Services\Planning\PlanningProgressService;
use App\Support\ExecutiveKpis;
use App\Support\PlanningAccess;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/** The organizational work plan and the departmental work plans that carry it out. */
class PlanningWorkplanController extends Controller
{
    use ExportsTables;

    private const REPORT_STATUSES = ['not_started', 'in_progress', 'delayed', 'completed'];

    public function __construct(private PlanChangeService $changes, private PlanningProgressService $progress, private NotificationDispatcher $notifications) {}

    public function index(Request $request)
    {
        $user = $request->user();
        abort_unless(PlanningAccess::opensWorkplans($user), 403);
        $years = Workplan::where('level', '!=', 'project')->distinct()->pluck('financial_year')->map(fn ($y) => (int) $y)->push(now()->year, now()->year + 1)->unique()->sortDesc()->values();
        $year = $years->contains($request->integer('year')) ? $request->integer('year') : self::planningYear();
        $plans = Workplan::with(['department.head:id,name', 'activities'])->where('level', '!=', 'project')->where('financial_year', (string) $year)->where('status', '!=', 'cancelled')
            ->orderByRaw("level = 'organization' desc")->orderBy('title')->get()->filter(fn ($plan) => PlanningAccess::canViewPlan($user, $plan))->values();

        if ($format = $this->exportFormat($request)) {
            return $this->exportTable($format, 'Work plans '.$year, $plans, [
                'Work plan' => 'title', 'Level' => fn ($p) => Workplan::LEVELS[$p->level], 'Department' => 'department.name', 'Lead' => 'department.head.name', 'Status' => fn ($p) => self::statusLabel($p),
                'Deliverables' => fn ($p) => $this->live($p)->count(), 'Completed' => fn ($p) => $this->live($p)->where('status', 'completed')->count(),
                'Overdue' => fn ($p) => $this->late($p)->count(), 'Progress %' => fn ($p) => (float) $p->progress_percent,
            ], ['Year' => $year]);
        }

        $taken = Workplan::where('level', 'department')->where('financial_year', (string) $year)->where('status', '!=', 'cancelled')->pluck('department_id');

        return view('admin.planning.workplans', [
            'plans' => $plans, 'year' => $year, 'years' => $years,
            'late' => $plans->mapWithKeys(fn ($p) => [$p->id => $this->late($p)->count()]),
            'canStartOrganization' => PlanningAccess::manages($user) && ! Workplan::where('level', 'organization')->where('financial_year', (string) $year)->where('status', '!=', 'cancelled')->exists(),
            'myDepartments' => PlanningAccess::departments($user)->whereNotIn('id', $taken)->values(),
            // Leadership sees which departments have not started.
            'missing' => PlanningAccess::monitors($user) ? Department::active()->with('head:id,name')->whereNotIn('id', $taken->filter())->orderBy('name')->get() : collect(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $user = $request->user();
        abort_unless(PlanningAccess::opensWorkplans($user), 403);
        $data = $request->validate([
            'level' => ['required', 'in:organization,department'],
            'department_id' => ['required_if:level,department', 'nullable', Rule::in(PlanningAccess::departments($user)->modelKeys())],
            'financial_year' => ['required', 'integer', 'between:2020,2100'],
            'description' => ['nullable', 'string', 'max:10000'],
        ]);
        abort_if($data['level'] === 'organization' && ! PlanningAccess::manages($user), 403);
        $department = $data['level'] === 'department' ? Department::find($data['department_id']) : null;
        if (Workplan::where('level', $data['level'])->where('department_id', $department?->id)->where('financial_year', (string) $data['financial_year'])->where('status', '!=', 'cancelled')->exists()) {
            throw ValidationException::withMessages(['financial_year' => 'There is already a work plan for that year.']);
        }
        $year = (string) $data['financial_year'];
        $plan = Workplan::create([
            'level' => $data['level'], 'department_id' => $department?->id, 'financial_year' => $year, 'description' => $data['description'] ?? null,
            'title' => ($department?->name ?? 'Organizational').' work plan '.$year, 'period_type' => 'annual', 'start_date' => $year.'-01-01', 'end_date' => $year.'-12-31',
            'status' => 'draft', 'created_by' => $user->id, 'responsible_user_id' => $department?->head_user_id ?? $user->id,
        ]);

        return $this->to($plan, 'Work plan started. Add its deliverables, then submit it for approval.');
    }

    public function show(Request $request, Workplan $workplan, BudgetBalance $balance)
    {
        $user = $request->user();
        $this->mustBePlanning($workplan);
        abort_unless(PlanningAccess::canViewPlan($user, $workplan), 403);
        $workplan->load(['department.head:id,name', 'creator:id,name', 'approver:id,name', 'approvals.user:id,name', 'activities' => fn ($q) => $q->orderBy('activity_code')->orderBy('id'),
            'activities.responsible:id,name', 'activities.department:id,name', 'activities.strategicObjective', 'activities.parent.strategicObjective', 'activities.budgetLines',
            'activities.contributions.workplan.department:id,name']);
        // Only how many KPIs, never whose; the Executive Director's stay private and are left out.
        $workplan->activities->loadCount(['staffKpis' => fn ($q) => $q->where('status', 'approved')->whereHas('employee', fn ($e) => ExecutiveKpis::withoutPrivate($e))]);
        $money = PlanningAccess::seesMoney($user, $workplan);

        if ($format = $this->exportFormat($request)) {
            return $this->exportTable($format, $workplan->title, $workplan->activities, [
                'Code' => 'activity_code', 'Deliverable' => 'title', 'Strategic objective' => fn ($a) => $a->objective()?->label(),
                ...($workplan->level === 'organization' ? ['Department' => 'department.name'] : ['Organizational deliverable' => fn ($a) => $a->parent?->label()]),
                'Responsible' => 'responsible.name', 'Start' => 'start_date', 'Deadline' => 'end_date', 'Target' => fn ($a) => $a->target_value === null ? '' : (float) $a->target_value,
                'Achieved' => fn ($a) => $a->achieved_value === null ? '' : (float) $a->achieved_value, 'Unit' => 'unit', 'Progress %' => fn ($a) => (float) $a->progress_percent,
                'Status' => fn ($a) => self::isLate($a) ? 'Overdue' : ucfirst(str_replace('_', ' ', $a->status)),
                ...($money ? ['Currency' => 'currency', 'Budget' => fn ($a) => (float) $a->budget] : []),
            ]);
        }
        $canEdit = PlanningAccess::canEditPlan($user, $workplan) && in_array($workplan->status, ['draft', ...Workplan::RUNNING], true);

        return view('admin.planning.workplan', [
            'plan' => $workplan, 'canEdit' => $canEdit, 'money' => $money,
            'canApprove' => in_array($workplan->status, ['submitted', 'under_review'], true) && PlanningAccess::canApprovePlan($user, $workplan),
            'canClose' => $workplan->isRunning() && (PlanningAccess::canEditPlan($user, $workplan) || PlanningAccess::isApprover($user, $workplan)),
            'reportable' => $workplan->isRunning() ? $workplan->activities->filter(fn ($a) => $a->status !== 'cancelled' && PlanningAccess::canReport($user, $a->setRelation('workplan', $workplan)))->pluck('id') : collect(),
            'calculated' => $workplan->activities->filter(fn ($a) => $this->counts($a)->isNotEmpty())->pluck('id'),
            'fromKpis' => $workplan->activities->mapWithKeys(fn ($a) => [$a->id => app(\App\Services\Planning\KpiProgressService::class)->sumFor($a)])->filter(),
            'actions' => \App\Models\OperationsRecord::visibleTo($user)->open()->where('kind', 'action')->whereIn('activity_id', $workplan->activities->modelKeys())->pluck('activity_id')->countBy(),
            'late' => $this->late($workplan)->pluck('id'),
            'approvers' => PlanningAccess::approversOf($workplan)->pluck('name')->join(', '),
            'positions' => $money ? $balance->lines($workplan->activities->flatMap->budgetLines) : [],
            'pending' => $this->changes->planChanges()->where('status', 'pending')->where(fn ($q) => $q
                ->where(fn ($w) => $w->where('subject_type', Workplan::class)->where('subject_id', $workplan->id))
                ->orWhere(fn ($a) => $a->where('subject_type', Activity::class)->whereIn('subject_id', $workplan->activities->modelKeys())))->count(),
            'staff' => $canEdit ? StrategyController::staff() : collect(),
            'fundingSources' => FundingSource::activeNames(),
        ] + ($canEdit ? $this->linkChoices($workplan) : ['objectives' => collect(), 'parents' => collect(), 'departments' => collect()]));
    }

    public function submit(Request $request, Workplan $workplan): RedirectResponse
    {
        $this->mustBePlanning($workplan);
        abort_unless(PlanningAccess::canEditPlan($request->user(), $workplan) && $workplan->status === 'draft', 403);
        $deliverables = $workplan->activities()->where('status', '!=', 'cancelled')->get();
        $link = $workplan->level === 'organization' ? 'strategic_objective_id' : 'parent_activity_id';
        $problem = match (true) {
            $deliverables->isEmpty() => 'Add at least one deliverable before submitting.',
            ($loose = $deliverables->whereNull($link))->isNotEmpty() => 'Link every deliverable to '.($link === 'parent_activity_id' ? 'an organizational deliverable' : 'a strategic objective').' first. Not linked: '.$loose->pluck('title')->join(', ').'.',
            $deliverables->contains(fn ($d) => ! $d->end_date || ! $d->responsible_user_id) => 'Give every deliverable a deadline and a responsible person before submitting.',
            default => null,
        };
        if ($problem) {
            return back()->withErrors(['plan' => $problem]);
        }
        $workplan->update(['status' => 'submitted']);
        $workplan->approvals()->create(['user_id' => $request->user()->id, 'action' => 'submitted', 'acted_at' => now()]);
        $this->notifications->notifyMany(PlanningAccess::approversOf($workplan)->filter(fn ($u) => PlanningAccess::canApprovePlan($u, $workplan)), 'planning', 'Work plan awaiting your approval',
            "{$request->user()->name} submitted {$workplan->title}.", route('admin.planning.workplans.show', $workplan));

        return $this->to($workplan, 'Work plan submitted for approval.');
    }

    public function decide(Request $request, Workplan $workplan): RedirectResponse
    {
        $this->mustBePlanning($workplan);
        abort_unless(in_array($workplan->status, ['submitted', 'under_review'], true) && PlanningAccess::canApprovePlan($request->user(), $workplan), 403, 'Somebody other than the author approves a work plan.');
        $data = $request->validate(['decision' => ['required', 'in:approve,return'], 'comments' => [Rule::requiredIf($request->input('decision') === 'return'), 'nullable', 'string', 'max:2000']]);
        $approve = $data['decision'] === 'approve';

        $workplan->update($approve ? ['status' => 'approved', 'approved_by' => $request->user()->id, 'approved_at' => now()] : ['status' => 'draft', 'approved_by' => null, 'approved_at' => null]);
        $workplan->approvals()->create(['user_id' => $request->user()->id, 'action' => $approve ? 'approved' : 'returned', 'comments' => $data['comments'] ?? null, 'acted_at' => now()]);
        $this->progress->refreshPlan($workplan);
        $authors = array_unique(array_filter([$workplan->created_by, $workplan->responsible_user_id]));
        $this->notifications->notifyMany($authors, 'planning', $approve ? 'Work plan approved' : 'Work plan returned for changes', $workplan->title.'. '.($data['comments'] ?? ''), route('admin.planning.workplans.show', $workplan));

        return $this->to($workplan, $approve ? 'Work plan approved. Later changes need approval too.' : 'Work plan returned for changes.');
    }

    public function close(Request $request, Workplan $workplan): RedirectResponse
    {
        $this->mustBePlanning($workplan);
        abort_unless($workplan->isRunning() && (PlanningAccess::canEditPlan($request->user(), $workplan) || PlanningAccess::isApprover($request->user(), $workplan)), 403);
        if ($workplan->end_date?->isFuture() && $workplan->activities()->whereNotIn('status', ['completed', 'cancelled'])->exists()) {
            return back()->withErrors(['plan' => 'This work plan still has unfinished deliverables. It can be closed when they are done, or after '.$workplan->end_date->format('d M Y').'.']);
        }
        $workplan->update(['status' => 'completed']);

        return $this->to($workplan, 'Work plan closed. It stays on record with its results.');
    }

    public function storeDeliverable(Request $request, Workplan $workplan): RedirectResponse
    {
        $this->mustEdit($request->user(), $workplan);

        return $this->done($workplan, $this->changes->add($request->user(), $workplan, 'deliverable', $this->deliverable($request, $workplan), $this->reason($request)), 'Deliverable added.');
    }

    public function updateDeliverable(Request $request, Activity $activity): RedirectResponse
    {
        $this->mustEdit($request->user(), $activity->workplan);

        return $this->done($activity->workplan, $this->changes->change($request->user(), $activity, $this->deliverable($request, $activity->workplan, $activity), $this->reason($request)), 'Deliverable saved.');
    }

    public function destroyDeliverable(Request $request, Activity $activity): RedirectResponse
    {
        $this->mustEdit($request->user(), $activity->workplan);

        return $this->done($activity->workplan, $this->changes->remove($request->user(), $activity, $this->reason($request)), 'Deliverable removed.');
    }

    /** Progress on an approved deliverable: reported, not approved, and kept in the audit log. */
    public function report(Request $request, Activity $activity): RedirectResponse
    {
        $plan = $activity->workplan;
        $this->mustBePlanning($plan);
        abort_unless($plan->isRunning() && $activity->status !== 'cancelled' && PlanningAccess::canReport($request->user(), $activity), 403);
        $calculated = $this->counts($activity)->isNotEmpty();
        $data = $request->validate([
            'achieved_value' => ['nullable', 'numeric', 'min:0'],
            'progress_percent' => ['nullable', 'numeric', 'between:0,100'],
            'status' => ['nullable', Rule::in(self::REPORT_STATUSES)],
            'actual_output' => ['nullable', 'string', 'max:10000'], 'challenges' => ['nullable', 'string', 'max:10000'], 'next_action' => ['nullable', 'string', 'max:10000'],
        ]);
        $values = collect($data)->only(['actual_output', 'challenges', 'next_action'])->all();
        // Figures that come from the departments are not typed over.
        if (! $calculated) {
            $percent = (float) ($data['progress_percent'] ?? $activity->progress_percent);
            if ((float) $activity->target_value > 0 && isset($data['achieved_value'])) {
                // Results from staff KPIs come in through weekly reports; what is typed here is added to them.
                $values['other_achieved'] = $data['achieved_value'];
                $values['achieved_value'] = (float) $data['achieved_value'] + (float) app(\App\Services\Planning\KpiProgressService::class)->sumFor($activity);
                $percent = min(100, $values['achieved_value'] / (float) $activity->target_value * 100);
            }
            $status = $data['status'] ?? $activity->status;
            if ($status === 'completed' && (float) $activity->target_value > 0 && $percent < 100) {
                throw ValidationException::withMessages(['status' => 'The target has not been reached yet, so this cannot be marked completed.']);
            }
            $percent = $status === 'completed' ? 100 : $percent;
            $values += ['progress_percent' => round($percent, 2), 'status' => $percent >= 100 ? 'completed' : ($status === 'not_started' && $percent > 0 ? 'in_progress' : $status)];
        }
        $activity->update($values);
        $this->progress->refresh($activity);

        return $this->to($plan, 'Progress saved'.($activity->parent_activity_id ? ' and counted in the organizational work plan.' : '.'));
    }

    /* ------------------------------------------------------------ helpers */

    public static function planningYear(): int
    {
        return \App\Services\Planning\PlanningYear::current();
    }

    public static function statusLabel(Workplan $plan): string
    {
        return ['submitted' => 'Awaiting approval', 'under_review' => 'Awaiting approval', 'approved' => 'Approved', 'completed' => 'Closed'][$plan->status] ?? ucfirst(str_replace('_', ' ', $plan->status));
    }

    private function mustBePlanning(Workplan $plan): void
    {
        abort_unless($plan->isPlanning(), 404);
    }

    private function mustEdit(User $user, Workplan $plan): void
    {
        $this->mustBePlanning($plan);
        abort_unless(PlanningAccess::canEditPlan($user, $plan), 403);
    }

    private function live(Workplan $plan)
    {
        return $plan->activities->where('status', '!=', 'cancelled');
    }

    private static function isLate(Activity $activity): bool
    {
        return ! in_array($activity->status, ['completed', 'cancelled'], true) && $activity->end_date?->lt(today());
    }

    private function late(Workplan $plan)
    {
        return $plan->isRunning() ? $plan->activities->filter(fn ($a) => self::isLate($a)) : collect();
    }

    private function counts(Activity $activity)
    {
        return $activity->workplan->level === 'organization' ? $this->progress->contributions($activity)->get(['id']) : collect();
    }

    private function linkChoices(Workplan $plan): array
    {
        $keep = $plan->activities;

        return $plan->level === 'organization'
            ? ['objectives' => StrategicObjective::query()->selectable()->orWhereIn('id', $keep->pluck('strategic_objective_id')->filter())->orderBy('code')->orderBy('id')->get(), 'departments' => Department::active()->orderBy('name')->get(['id', 'name']), 'parents' => collect()]
            : ['parents' => $this->parents($plan)->orWhereIn('id', $keep->pluck('parent_activity_id')->filter())->orderBy('activity_code')->orderBy('id')->get(), 'objectives' => collect(), 'departments' => collect()];
    }

    /** Deliverables of the same year's approved organizational work plan. */
    private function parents(Workplan $plan)
    {
        return Activity::query()->linkable()->whereHas('workplan', fn ($q) => $q->where('level', 'organization')->where('financial_year', $plan->financial_year));
    }

    private function deliverable(Request $request, Workplan $plan, ?Activity $activity = null): array
    {
        $organization = $plan->level === 'organization';
        $allowed = fn ($query, ?int $current) => [...$query->pluck('id'), ...array_filter([$current])];
        $data = $request->validate([
            'activity_code' => ['nullable', 'string', 'max:50'],
            'title' => ['required', 'string', 'max:190'],
            'description' => ['nullable', 'string', 'max:10000'],
            'expected_output' => ['nullable', 'string', 'max:10000'],
            'strategic_objective_id' => $organization ? ['required', Rule::in($allowed(StrategicObjective::query()->selectable(), $activity?->strategic_objective_id))] : ['exclude'],
            'department_id' => $organization ? ['nullable', Rule::in($allowed(Department::active(), $activity?->department_id))] : ['exclude'],
            'parent_activity_id' => $organization ? ['exclude'] : ['required', Rule::in($allowed($this->parents($plan), $activity?->parent_activity_id))],
            'responsible_user_id' => ['required', Rule::in([...StrategyController::staff()->modelKeys(), ...array_filter([$activity?->responsible_user_id])])],
            'start_date' => ['nullable', 'date', 'after_or_equal:'.$plan->start_date->toDateString()],
            'end_date' => ['required', 'date', 'after_or_equal:start_date', 'before_or_equal:'.$plan->end_date->toDateString()],
            'target_value' => ['nullable', 'numeric', 'min:0', 'max:999999999999'],
            'unit' => ['nullable', 'required_with:target_value', 'string', 'max:100'],
            'budget' => ['nullable', 'numeric', 'min:0', 'max:9999999999999'],
            'currency' => ['nullable', 'string', 'size:3'],
            'funding_source' => FundingSource::nameRules($activity?->funding_source),
        ], ['parent_activity_id.required' => 'Choose the organizational deliverable this contributes to. The organizational work plan has to be approved first.'],
            ['strategic_objective_id' => 'strategic objective', 'parent_activity_id' => 'organizational deliverable', 'responsible_user_id' => 'responsible person', 'end_date' => 'deadline']);
        $data['currency'] = strtoupper($data['currency'] ?? '') ?: 'UGX';

        return $data;
    }

    private function reason(Request $request): ?string
    {
        return $request->validate(['reason' => ['nullable', 'string', 'max:2000']])['reason'] ?? null;
    }

    private function done(Workplan $plan, ?PlanChange $change, string $message): RedirectResponse
    {
        return $this->to($plan, $change ? 'This work plan is approved, so your change was sent for approval. Nothing changes until then.' : $message);
    }

    private function to(Workplan $plan, string $message): RedirectResponse
    {
        return redirect()->route('admin.planning.workplans.show', $plan)->with('success', $message);
    }
}
