<?php

namespace App\Services\Planning;

use App\Models\Activity;
use App\Models\Appraisal;
use App\Models\AppraisalCycle;
use App\Models\Employee;
use App\Models\FundingOpportunity;
use App\Models\IncomeRecord;
use App\Models\OperationsSnapshot;
use App\Models\PlanChange;
use App\Models\StaffKpi;
use App\Models\StrategicPlan;
use App\Models\User;
use App\Models\WeeklyReport;
use App\Models\Workplan;
use App\Services\StaffKpiService;
use App\Services\WeeklyReportService;
use App\Support\FundingAccess;
use App\Support\OperationsAccess;
use App\Support\PlanningAccess;
use Illuminate\Support\Carbon;

/** What waits on a person in planning and performance. Shown on the dashboard and in the morning reminder. */
final class PlanningWorkItems
{
    /** Days before a deadline that a reminder starts, and how long an old appraisal period is still chased. */
    private const AHEAD = 7;

    private const CHASE = 120;

    public function __construct(private WeeklyReportService $weekly, private PlanChangeService $changes, private StaffKpiService $kpis) {}

    /** The last week whose Friday has passed. */
    public static function lastWeek(): Carbon
    {
        $monday = WeeklyReportService::monday(null);

        return now()->gt(WeeklyReport::friday($monday)) ? $monday : $monday->subWeek();
    }

    /** Nobody is late for a week before weekly reports were in use. */
    public static function inUse(Carbon $monday): bool
    {
        return WeeklyReportService::ready() && WeeklyReport::whereDate('week_start', '<=', $monday->toDateString())->exists();
    }

    /** My own reports that are late or were sent back. */
    public function myWeeklyReports(User $user): int
    {
        if (! WeeklyReportService::ready()) {
            return 0;
        }
        $week = self::lastWeek();
        $returned = WeeklyReport::where('user_id', $user->id)->where('status', 'returned')->count();
        $late = self::inUse($week) && $this->weekly->reviewersOf($user)->isNotEmpty() && $this->weekly->statusList(collect([$user->id]), $week)->where('state', 'overdue')->isNotEmpty();

        return $returned + ($late ? 1 : 0);
    }

    public function weeklyReportsToReview(User $user): int
    {
        return WeeklyReportService::ready() ? WeeklyReport::where('status', 'submitted')->whereIn('user_id', $this->weekly->reviewedUserIds($user))->count() : 0;
    }

    public function teamReportsMissing(User $user): int
    {
        $week = self::lastWeek();
        $team = self::inUse($week) ? $this->weekly->reviewedUserIds($user) : collect();

        return $team->isEmpty() ? 0 : $this->weekly->statusList($team, $week)->where('state', 'overdue')->count();
    }

    public function kpisToApprove(User $user): int
    {
        return $this->kpis->pendingTeamReviews($user)->flatten()->count();
    }

    public function planChangesToDecide(User $user): int
    {
        return PlanningAccess::ready() ? $this->changes->planChanges()->where('status', 'pending')->limit(200)->get()->filter(fn ($change) => $this->changes->canDecide($user, $change))->count() : 0;
    }

    /** Answered on the KPI pages: what my team asks for, and what my supervisor wants to change on mine. */
    public function kpiChangesToDecide(User $user): int
    {
        return PlanningAccess::ready() ? PlanChange::where('status', 'pending')->where('subject_type', StaffKpi::class)->with('subject')->limit(500)->get()->filter(fn ($change) => $this->changes->canDecide($user, $change))->count() : 0;
    }

    /** Work plans and strategic plans waiting for my approval. */
    public function plansToApprove(User $user): int
    {
        if (! PlanningAccess::opens($user)) {
            return 0;
        }

        return Workplan::with('department')->whereIn('level', ['organization', 'department'])->whereIn('status', ['submitted', 'under_review'])->get()->filter(fn ($plan) => PlanningAccess::canApprovePlan($user, $plan))->count()
            + StrategicPlan::where('status', 'submitted')->get()->filter(fn ($plan) => PlanningAccess::canApproveStrategy($user, $plan))->count();
    }

    /** Board figures of a finished quarter that I may approve. */
    public function boardReportsToApprove(User $user): int
    {
        return OperationsSnapshot::whereNull('approved_at')->get()->filter(fn ($s) => OperationsAccess::canApproveSnapshot($user, $s) && $s->calculated_at?->gt(OperationsSnapshot::range($s->year, $s->quarter)[1]))->count();
    }

    public function fundingDeadlines(User $user): int
    {
        return FundingAccess::ready() ? FundingOpportunity::where('owner_user_id', $user->id)->deadlineWithin(14)->count() : 0;
    }

    /** For finance, who record the money. */
    public function incomeToRecord(User $user): int
    {
        return FundingAccess::recordsIncome($user) && ! $user->isSuperAdmin() ? IncomeRecord::overdue()->count() + FundingOpportunity::unscheduled()->count() : 0;
    }

    /** Work plan deliverables I am responsible for, late or due within a week. */
    public function deliverablesDue(User $user): int
    {
        return PlanningAccess::ready() ? Activity::where('responsible_user_id', $user->id)->whereNotIn('status', ['completed', 'cancelled'])->whereDate('end_date', '<=', today()->addDays(self::AHEAD))
            ->whereHas('workplan', fn ($q) => $q->whereIn('level', ['organization', 'department'])->whereIn('status', Workplan::RUNNING))->count() : 0;
    }

    /** My quarterly appraisal: not started or not submitted near its due date, or waiting for my confirmation. */
    public function myAppraisals(User $user): int
    {
        $employee = Employee::where('user_id', $user->id)->first();
        if (! $employee) {
            return 0;
        }
        $count = Appraisal::where('employee_id', $employee->id)->whereNull('locked_at')->where('status', 'meeting_completed')->count();
        $cycles = AppraisalCycle::whereDate('end_date', '>=', today()->subDays(self::CHASE))->where(fn ($q) => $q->whereDate('end_date', '<=', today()->addDays(self::AHEAD))->orWhereDate('self_assessment_due', '<=', today()->addDays(self::AHEAD)))->get();
        $mine = Appraisal::where('employee_id', $employee->id)->whereIn('appraisal_cycle_id', $cycles->modelKeys())->get()->keyBy('appraisal_cycle_id');
        $contract = $this->kpis->contractFor($employee);
        $hasKpis = $this->kpis->kpis($employee, $contract)->contains('status', 'approved');
        $quarters = $hasKpis ? $this->kpis->quarters($contract)->modelKeys() : [];

        return $count + $cycles->filter(fn ($cycle) => ($appraisal = $mine->get($cycle->id))
            ? ! $appraisal->locked_at && ! $appraisal->employee_submitted_at && in_array($appraisal->status, StaffKpiService::EMPLOYEE_EDITABLE, true)
            : in_array($cycle->id, $quarters, true))->count();
    }

    /** Appraisals whose meeting or final confirmation waits for me. */
    public function appraisalsToFinish(User $user): int
    {
        return Appraisal::where('manager_user_id', $user->id)->whereNull('locked_at')->whereIn('status', ['meeting_pending', 'employee_confirmation'])->count();
    }

    /** For HR, who run the process: how many are late, never what is in them. */
    public function appraisalsOverdue(User $user): int
    {
        return $user->hasRole('hr') ? Appraisal::visibleTo($user)->whereNull('locked_at')->where('status', '!=', 'completed')->whereNull('hr_finalised_at')
            ->whereHas('cycle', fn ($q) => $q->whereDate('manager_review_due', '<', today())->whereDate('end_date', '>=', today()->subDays(self::CHASE)))->count() : 0;
    }
}
