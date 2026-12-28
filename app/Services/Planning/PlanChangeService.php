<?php

namespace App\Services\Planning;

use App\Models\Activity;
use App\Models\Indicator;
use App\Models\IndicatorTarget;
use App\Models\Milestone;
use App\Models\PlanChange;
use App\Models\StaffKpi;
use App\Models\StrategicGoal;
use App\Models\StrategicObjective;
use App\Models\StrategicPlan;
use App\Models\User;
use App\Models\Workplan;
use App\Services\CalendarSyncService;
use App\Services\NotificationDispatcher;
use App\Services\StaffKpiService;
use App\Support\ExecutiveKpis;
use App\Support\PlanningAccess;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * The one way to change plans and KPIs. Before approval a change is saved straight away (null is
 * returned). After approval it becomes a PlanChange, and only somebody else's approval applies it.
 */
final class PlanChangeService
{
    public function __construct(private NotificationDispatcher $notifications, private PlanningProgressService $progress) {}

    /* ------------------------------------------------------------- asking */

    public function change(User $by, Model $subject, array $data, ?string $reason): ?PlanChange
    {
        if (! $this->locked($subject)) {
            $formerParent = $subject instanceof Activity ? $subject->parent_activity_id : null;
            $subject->fill($data)->save();
            if ($subject instanceof Activity) {
                $this->progress->refresh($subject->unsetRelation('parent'), $formerParent);
            }

            return null;
        }

        $old = $new = [];
        foreach ($data as $field => $value) {
            $current = self::plain($subject->getAttribute($field));
            if (! self::same($current, self::plain($value))) {
                $old[$field] = $current;
                $new[$field] = self::plain($value);
            }
        }
        if ($subject instanceof StaffKpi && array_intersect_key($new, ['target_value' => 1, 'target_type' => 1, 'milestones' => 1])) {
            $now = $new + $subject->only(['target_value', 'target_type', 'milestones']);
            StaffKpi::assertAddsUp($now['milestones'], $now['target_value'], $now['target_type']);
        }
        if ($new === []) {
            throw ValidationException::withMessages(['reason' => 'Nothing was changed.']);
        }

        return $this->ask($by, $subject, ['action' => 'update', 'old_values' => $old, 'new_values' => $new], $reason);
    }

    /** Null when it was removed at once. */
    public function remove(User $by, Model $subject, ?string $reason): ?PlanChange
    {
        $this->assertRemovable($subject);
        if (! $this->locked($subject)) {
            $this->applyRemoval($subject, false);

            return null;
        }

        return $this->ask($by, $subject, ['action' => 'remove', 'old_values' => [], 'new_values' => []], $reason);
    }

    /** Adds a goal, objective, indicator, target, deliverable or milestone under its parent. */
    public function add(User $by, Model $parent, string $item, array $data, ?string $reason): ?PlanChange
    {
        if (! $this->locked($parent)) {
            $this->create($parent, $item, $data, $by);

            return null;
        }

        return $this->ask($by, $parent, ['action' => 'add', 'item_type' => $item, 'old_values' => [], 'new_values' => array_map(self::plain(...), $data)], $reason);
    }

    private function ask(User $by, Model $subject, array $values, ?string $reason): PlanChange
    {
        if (blank($reason)) {
            throw ValidationException::withMessages(['reason' => 'This has already been approved. Give the reason for the change.']);
        }

        $change = DB::transaction(function () use ($by, $subject, $values, $reason) {
            // Two people changing the same thing at once: the second waits here and is then refused.
            $subject->newQuery()->whereKey($subject->getKey())->lockForUpdate()->first();
            if ($values['action'] !== 'add' && PlanChange::where('subject_type', $subject::class)->where('subject_id', $subject->getKey())->where('status', 'pending')->where('action', '!=', 'add')->exists()) {
                throw ValidationException::withMessages(['reason' => 'A change to this is already waiting for a decision. It has to be decided or withdrawn first.']);
            }
            $change = new PlanChange($values + ['subject_type' => $subject::class, 'subject_id' => $subject->getKey(), 'label' => mb_substr(self::label($subject), 0, 255), 'reason' => trim($reason), 'requested_by' => $by->id]);
            $change->setRelation('subject', $subject);
            if ($this->deciders($change)->isEmpty()) {
                throw ValidationException::withMessages(['reason' => 'There is nobody who can approve this change yet. Ask an administrator to check the supervisor or the planning approval permission.']);
            }
            $change->save();

            return $change;
        });

        foreach ($this->deciders($change) as $person) {
            $this->tell($person, $change, 'A change needs your decision', "{$by->name} asked for a change: {$change->heading()}.");
        }

        return $change;
    }

    /* ----------------------------------------------------------- deciding */

    /** People told about a pending change. Administrators may also decide on plans, never on KPIs. */
    public function deciders(PlanChange $change): Collection
    {
        $subject = $change->subject;
        $people = match (true) {
            $subject instanceof StaffKpi => $this->kpiDeciders($change, $subject),
            $subject === null => collect(),
            ($workplan = self::workplan($subject)) !== null => PlanningAccess::approversOf($workplan),
            default => PlanningAccess::withPermission('planning.approve'),
        };
        $people = $people->filter(fn ($person) => $person && (int) $person->id !== (int) $change->requested_by)->values();
        if ($people->isEmpty() && $subject && ! $subject instanceof StaffKpi) {
            $people = User::where('user_type', 'staff')->where('status', 'active')->whereKeyNot($change->requested_by)
                ->whereHas('roles', fn ($role) => $role->whereIn('slug', ['super-administrator', 'super-admin', 'administrator']))->get();
        }

        return $people;
    }

    public function canDecide(User $user, PlanChange $change): bool
    {
        if ($change->status !== 'pending' || ! $user->isActive() || (int) $change->requested_by === (int) $user->id || ! $change->subject) {
            return false;
        }
        if (! $change->isKpi() && $user->isSuperAdmin()) {
            return true;
        }

        return $this->deciders($change)->contains('id', $user->id);
    }

    /**
     * What staff ask for goes to their current supervisor (the Board Chair for the Executive Director).
     * What the supervisor asks for goes to the staff member, so no agreed KPI changes on one side only.
     */
    private function kpiDeciders(PlanChange $change, StaffKpi $kpi): Collection
    {
        $employee = $kpi->employee;
        if ((int) $change->requested_by !== (int) $employee?->user_id) {
            return collect([$employee?->user]);
        }
        if (ExecutiveKpis::isPrivate($employee)) {
            return ExecutiveKpis::chairs($employee);
        }
        $supervisor = $employee->supervisor;

        return collect([$supervisor && app(StaffKpiService::class)->canSetKpisFor($supervisor, $employee) ? $supervisor : null]);
    }

    public function decide(User $by, PlanChange $change, bool $approve, ?string $comment): void
    {
        abort_unless($this->canDecide($by, $change), 403);
        if (! $approve && blank($comment)) {
            throw ValidationException::withMessages(['decision_comment' => 'Say why the change is declined.']);
        }

        DB::transaction(function () use ($by, $change, $approve, $comment) {
            abort_if(PlanChange::whereKey($change->id)->lockForUpdate()->value('status') !== 'pending', 422, 'This change has already been decided.');
            if ($approve) {
                $this->apply($change, $by);
            }
            $change->update(['status' => $approve ? 'approved' : 'declined', 'decided_by' => $by->id, 'decided_at' => now(), 'decision_comment' => $comment]);
        });

        if ($change->requester) {
            $this->tell($change->requester, $change, $approve ? 'Your change was approved' : 'Your change was declined', "{$by->name} ".($approve ? 'approved' : 'declined').": {$change->heading()}.".($comment ? ' '.$comment : ''));
        }
    }

    public function withdraw(User $by, PlanChange $change): void
    {
        abort_unless($change->status === 'pending' && (int) $change->requested_by === (int) $by->id, 403);
        $change->update(['status' => 'withdrawn', 'decided_at' => now()]);
    }

    private function apply(PlanChange $change, User $by): void
    {
        $subject = $change->subject;
        $holder = $subject instanceof StaffKpi ? null : (self::workplan($subject) ?? self::strategy($subject));
        if (in_array($holder?->status, ['completed', 'cancelled', 'closed'], true)) {
            throw ValidationException::withMessages(['decision_comment' => 'The plan has been closed since, so this change can only be declined.']);
        }
        if ($change->action === 'add') {
            $this->create($subject, $change->item_type, $change->new_values, $change->requester);

            return;
        }
        if ($change->action === 'remove') {
            $this->assertRemovable($subject);
            $this->applyRemoval($subject, true);

            return;
        }
        foreach ($change->old_values as $field => $old) {
            if (! self::same(self::plain($subject->getAttribute($field)), $old)) {
                throw ValidationException::withMessages(['decision_comment' => 'This has changed since the request was made. Decline it and ask for a new one.']);
            }
        }
        $formerParent = $subject instanceof Activity ? $subject->parent_activity_id : null;
        $subject->fill($change->new_values + ($subject instanceof StaffKpi ? ['reviewed_at' => now()] : []))->save();
        if ($subject instanceof Activity) {
            $this->recount($subject);
            $this->progress->refresh($subject->unsetRelation('parent'), $formerParent);
        }
    }

    /** A new target gives a new percentage for the same results. */
    private function recount(Activity $activity): void
    {
        if ((float) $activity->target_value > 0 && $activity->achieved_value !== null) {
            $activity->forceFill(['progress_percent' => round(min(100, (float) $activity->achieved_value / (float) $activity->target_value * 100), 2)]);
            if ((float) $activity->progress_percent < 100 && $activity->status === 'completed') {
                $activity->status = 'in_progress';
            }
            $activity->saveQuietly();
        }
    }

    /* ------------------------------------------------------------ listing */

    /** Pending KPI changes this person decides or asked for. Kept to the KPI pages. */
    public function kpiChangesFor(User $user): Collection
    {
        if (! PlanningAccess::ready()) {
            return collect();
        }
        $kpis = StaffKpi::withTrashed()->select('id')->whereHas('employee', fn ($q) => $q->where(fn (Builder $w) => $w->where('user_id', $user->id)->orWhere('supervisor_user_id', $user->id)
            ->when(ExecutiveKpis::isChair($user), fn ($x) => $x->orWhereHas('user.roles', fn ($role) => $role->where('slug', ExecutiveKpis::EXECUTIVE_ROLE)))));

        return PlanChange::with(['subject.employee.user', 'requester'])->where('subject_type', StaffKpi::class)->where('status', 'pending')->whereIn('subject_id', $kpis)->latest('id')->get()
            ->filter(fn (PlanChange $c) => $c->subject && ExecutiveKpis::visibleTo($user, (int) $c->subject->employee?->user_id))
            ->map(fn (PlanChange $c) => ['change' => $c, 'decide' => $this->canDecide($user, $c), 'mine' => (int) $c->requested_by === (int) $user->id])
            ->filter(fn (array $row) => $row['decide'] || $row['mine'])->values();
    }

    /** Changes to plans; KPIs are never listed here. */
    public function planChanges(): Builder
    {
        return PlanChange::query()->where('subject_type', '!=', StaffKpi::class)->with(['subject', 'requester:id,name', 'decider:id,name']);
    }

    public function canSee(User $user, PlanChange $change): bool
    {
        if ($change->isKpi()) {
            return false;
        }
        $workplan = $change->subject ? self::workplan($change->subject) : null;

        return PlanningAccess::monitors($user) || (int) $change->requested_by === (int) $user->id || $this->canDecide($user, $change)
            || ($workplan && (PlanningAccess::canEditPlan($user, $workplan) || PlanningAccess::isApprover($user, $workplan)));
    }

    /* ------------------------------------------------------------ helpers */

    /** Approved, so changes need a decision. A closed plan takes no changes, a submitted one waits. */
    private function locked(Model $subject): bool
    {
        if ($subject instanceof StaffKpi) {
            return $subject->status === 'approved';
        }
        $workplan = self::workplan($subject);
        $status = $workplan?->status ?? self::strategy($subject)?->status;
        if (in_array($status, ['completed', 'cancelled', 'closed'], true)) {
            throw ValidationException::withMessages(['reason' => 'This plan is closed and can no longer be changed.']);
        }
        if (in_array($status, ['submitted', 'under_review'], true)) {
            throw ValidationException::withMessages(['reason' => 'This plan is waiting for approval. It can be changed once it is approved or returned.']);
        }

        return $workplan ? $workplan->isRunning() : $status === 'active';
    }

    private static function workplan(Model $subject): ?Workplan
    {
        return match (true) {
            $subject instanceof Workplan => $subject,
            $subject instanceof Activity, $subject instanceof Milestone => $subject->workplan,
            default => null,
        };
    }

    public static function strategy(Model $subject): ?StrategicPlan
    {
        return match (true) {
            $subject instanceof StrategicPlan => $subject,
            $subject instanceof StrategicGoal => $subject->plan,
            $subject instanceof StrategicObjective => $subject->goal?->plan,
            $subject instanceof Indicator => $subject->strategicObjective?->goal?->plan,
            $subject instanceof IndicatorTarget => $subject->indicator?->strategicObjective?->goal?->plan,
            default => null,
        };
    }

    private static function label(Model $subject): string
    {
        return $subject instanceof IndicatorTarget
            ? $subject->indicator?->name.' '.$subject->period_label
            : (string) ($subject->getAttribute('title') ?? $subject->getAttribute('name') ?? '#'.$subject->getKey());
    }

    private function create(Model $parent, string $item, array $data, ?User $by): Model
    {
        if ($item === 'indicator') {
            // An indicator MEAL already keeps is linked, not entered again.
            $indicator = ! empty($data['indicator_id']) ? Indicator::findOrFail($data['indicator_id'])
                : new Indicator(array_diff_key($data, ['targets' => 1, 'indicator_id' => 1]) + ['result_level' => 'outcome', 'indicator_type' => 'number', 'status' => 'active']);
            if ($indicator->strategic_objective_id && (int) $indicator->strategic_objective_id !== (int) $parent->getKey()) {
                throw ValidationException::withMessages(['decision_comment' => 'This indicator is already linked to another objective.', 'indicator_id' => 'This indicator is already linked to another objective.']);
            }
            $indicator->fill(['strategic_objective_id' => $parent->getKey()])->save();
            foreach (array_filter($data['targets'] ?? [], fn ($value) => $value !== null && $value !== '') as $year => $value) {
                $this->create($indicator, 'target', ['period_label' => (string) $year, 'target_numeric' => $value], $by);
            }

            return $indicator;
        }

        $made = match ($item) {
            'goal' => $parent->goals()->create($data + ['position' => $parent->goals()->count()]),
            'objective' => $parent->objectives()->create($data + ['position' => $parent->objectives()->count()]),
            'target' => IndicatorTarget::updateOrCreate(['indicator_id' => $parent->getKey(), 'period_type' => 'annual', 'period_label' => $data['period_label']],
                ['target_numeric' => $data['target_numeric'], 'period_start' => $data['period_label'].'-01-01', 'period_end' => $data['period_label'].'-12-31']),
            'deliverable' => $parent->activities()->create($data + ['status' => 'not_started']),
            'milestone' => $parent->milestones()->create($data),
        };
        if ($made instanceof Activity) {
            if ($made->start_date) {
                app(CalendarSyncService::class)->syncFromModel($made, 'activity', $made->title, $made->start_date->startOfDay(), $made->end_date?->endOfDay());
            }
            if ($parent->isPlanning()) {
                $this->progress->refresh($made);
            }
        }

        return $made;
    }

    private function assertRemovable(Model $subject): void
    {
        $problem = match (true) {
            $subject instanceof StrategicGoal && $subject->objectives()->exists() => 'Remove or move this goal\'s objectives first.',
            $subject instanceof StrategicObjective && $subject->deliverables()->where('status', '!=', 'cancelled')->exists() => 'Organizational deliverables still serve this objective. Link them to another one first.',
            $subject instanceof Activity && $subject->contributions()->where('status', '!=', 'cancelled')->exists() => 'Departmental deliverables still contribute to this one. Link them to another one first.',
            $subject instanceof Activity && StaffKpi::where('activity_id', $subject->id)->exists() => 'Staff KPIs are still linked to this deliverable. Link them to another one first.',
            default => null,
        };
        if ($problem) {
            throw ValidationException::withMessages(['reason' => $problem, 'decision_comment' => $problem]);
        }
    }

    private function applyRemoval(Model $subject, bool $approved): void
    {
        match (true) {
            $subject instanceof StaffKpi => $subject->delete(), // kept, hidden from current plans
            $subject instanceof StrategicGoal, $subject instanceof StrategicObjective => $subject->update(['archived_at' => now()]),
            $subject instanceof Indicator => $subject->update(['strategic_objective_id' => null]), // stays in MEAL
            // Once approved, a deliverable is cancelled rather than erased.
            $subject instanceof Activity => $approved ? $subject->update(['status' => 'cancelled']) : $subject->delete(),
        };
        if ($subject instanceof Activity) {
            $this->progress->refresh($subject);
        }
    }

    private static function plain(mixed $value): mixed
    {
        return $value instanceof CarbonInterface ? $value->toDateString() : match (true) {
            is_array($value) => self::plainArray($value),
            is_bool($value) => (int) $value,
            default => $value === '' ? null : $value,
        };
    }

    /** Empty entries left out and in a fixed order, as MySQL keeps JSON keys in its own order. */
    private static function plainArray(array $value): ?array
    {
        $value = array_filter($value, fn ($v) => $v !== null && $v !== '');
        ksort($value);

        return $value === [] ? null : array_map(fn ($v) => is_numeric($v) ? (float) $v : $v, $value);
    }

    private static function same(mixed $a, mixed $b): bool
    {
        if (is_array($a) || is_array($b)) {
            return self::plain($a) == self::plain($b);
        }

        return is_numeric($a) && is_numeric($b) ? abs((float) $a - (float) $b) < 0.00001 : (string) $a === (string) $b;
    }

    private function tell(User $person, PlanChange $change, string $title, string $message): void
    {
        try {
            $url = match (true) {
                ! $change->isKpi() => route('admin.planning.changes.index'),
                ExecutiveKpis::isPrivate($change->subject?->employee) && (int) $change->subject->employee->user_id !== (int) $person->id => route('staff.kpis.executive'),
                default => route('staff.kpis.index'),
            };
            $this->notifications->notify($person, $change->isKpi() ? 'performance' : 'planning', $title, $message, $url, [], ! $change->isKpi()); // KPI details stay out of email
        } catch (\Throwable $e) {
            report($e);
        }
    }
}
