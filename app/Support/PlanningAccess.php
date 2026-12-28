<?php

namespace App\Support;

use App\Models\Activity;
use App\Models\Department;
use App\Models\Employee;
use App\Models\StrategicPlan;
use App\Models\User;
use App\Models\Workplan;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Schema;

/**
 * Who sees, writes and approves plans. Department plans follow the organization's reporting lines:
 * the department's lead writes them and the lead's own supervisor approves them. Nothing here
 * opens anybody's KPIs (see StaffKpiService and ExecutiveKpis).
 */
final class PlanningAccess
{
    /** Role slug => permissions given when the module is installed; changeable under Roles. */
    public const ROLE_GRANTS = [
        'executive-director' => ['planning.monitor', 'planning.manage', 'planning.approve'],
        'operations-lead' => ['planning.monitor', 'planning.manage'],
        'board-chair' => ['planning.approve'],
        'pm-team-lead' => ['planning.monitor'],
        'hr' => ['planning.monitor'],
    ];

    public static function ready(): bool
    {
        static $ready = false;

        return $ready = $ready || Schema::hasTable('plan_changes');
    }

    /** The strategic plan is open to all staff, so everyone can see what their work serves. */
    public static function opens(?User $user): bool
    {
        return $user !== null && $user->isStaff() && $user->isActive() && self::ready();
    }

    /** Work plans too, except to Board members, who get their own reports. */
    public static function opensWorkplans(?User $user): bool
    {
        return self::opens($user) && (! OperationsAccess::boardOnly($user) || $user->hasPermission('planning.approve'));
    }

    /** Writes the strategic plan and the organizational work plan. */
    public static function manages(?User $user): bool
    {
        return self::opens($user) && $user->hasPermission('planning.manage');
    }

    public static function approves(?User $user): bool
    {
        return self::opens($user) && $user->hasPermission('planning.approve');
    }

    /** Follows every plan, drafts included, without writing or approving. */
    public static function monitors(?User $user): bool
    {
        return self::opens($user) && $user->hasAnyPermission(['planning.monitor', 'planning.manage', 'planning.approve']);
    }

    /** Departments whose work plan this person writes. */
    public static function departments(User $user): Collection
    {
        return Department::query()->active()->when(! $user->isSuperAdmin(), fn ($q) => $q->where('head_user_id', $user->id))->orderBy('name')->get();
    }

    public static function canEditPlan(User $user, Workplan $plan): bool
    {
        return match ($plan->level) {
            'organization' => self::manages($user),
            'department' => self::opens($user) && ($user->isSuperAdmin() || (int) $plan->department?->head_user_id === (int) $user->id),
            default => $user->hasPermission('workplans.edit'),
        };
    }

    public static function canViewPlan(User $user, Workplan $plan): bool
    {
        if (! self::opensWorkplans($user)) {
            return false;
        }

        return in_array($plan->status, [...Workplan::RUNNING, 'completed'], true)
            || self::monitors($user) || self::canEditPlan($user, $plan) || self::isApprover($user, $plan);
    }

    public static function seesMoney(User $user, Workplan $plan): bool
    {
        return FinanceAccess::canView($user) || self::monitors($user) || self::canEditPlan($user, $plan) || self::isApprover($user, $plan);
    }

    /** People who decide on this plan and on changes to it. */
    public static function approversOf(Workplan $plan): Collection
    {
        if ($plan->level === 'project') {
            return self::withPermission('workplans.approve');
        }
        if ($plan->level === 'department' && $supervisor = self::leadSupervisor($plan)) {
            return collect([$supervisor]);
        }

        return self::withPermission('planning.approve');
    }

    public static function isApprover(User $user, Workplan $plan): bool
    {
        if ($user->isSuperAdmin()) {
            return true;
        }
        if ($plan->level === 'project') {
            return $user->hasPermission('workplans.approve');
        }
        if ($plan->level === 'department' && $supervisor = self::leadSupervisor($plan)) {
            return (int) $supervisor->id === (int) $user->id;
        }

        return self::approves($user);
    }

    /** Whoever wrote, leads or submitted a plan cannot approve it. */
    public static function canApprovePlan(User $user, Workplan $plan): bool
    {
        $authors = [(int) $plan->created_by, ...$plan->approvals()->where('action', 'submitted')->pluck('user_id')->map(fn ($id) => (int) $id)];
        if ($plan->level === 'department') {
            $authors[] = (int) $plan->department?->head_user_id;
        }

        return ! in_array((int) $user->id, $authors, true) && self::isApprover($user, $plan);
    }

    public static function canApproveStrategy(User $user, StrategicPlan $plan): bool
    {
        return self::approves($user) && ! in_array((int) $user->id, [(int) $plan->created_by, (int) $plan->submitted_by], true);
    }

    /** The plan's writers and the person responsible for a deliverable report on it. */
    public static function canReport(User $user, Activity $activity): bool
    {
        return self::opens($user) && ((int) $activity->responsible_user_id === (int) $user->id || self::canEditPlan($user, $activity->workplan));
    }

    private static function leadSupervisor(Workplan $plan): ?User
    {
        $lead = $plan->department?->head_user_id;
        $id = $lead ? Employee::where('user_id', $lead)->value('supervisor_user_id') : null;
        $supervisor = $id && (int) $id !== (int) $lead ? User::find($id) : null;

        return $supervisor?->isStaff() && $supervisor->isActive() ? $supervisor : null;
    }

    public static function withPermission(string $slug): Collection
    {
        return User::where('user_type', 'staff')->where('status', 'active')
            ->whereHas('roles.permissions', fn ($q) => $q->where('slug', $slug))->orderBy('id')->get();
    }
}
