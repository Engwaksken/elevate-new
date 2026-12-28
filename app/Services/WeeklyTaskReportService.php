<?php

namespace App\Services;

use App\Models\User;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

/** Builds the weekly task report PDF and finds who it goes to. */
class WeeklyTaskReportService
{
    public function __construct(private StaffTaskService $tasks)
    {
    }

    /** Report figures for one person and week. */
    public function data(User $person, Carbon $weekStart): array
    {
        $scope = collect([$person->id]);

        return $this->tasks->weeklyReport($scope, $weekStart) + [
            'person' => $person,
            'weekStart' => $weekStart,
            'weekEnd' => $weekStart->copy()->endOfWeek(),
            'report' => $this->report($person, $weekStart),
            'kpiSummary' => $this->tasks->kpiSummary($this->tasks->linkableKpis($scope), $weekStart),
        ];
    }

    /** The submitted report. The Executive Director's is shown only to them and the Board Chair. */
    public function report(User $person, Carbon $weekStart): ?\App\Models\WeeklyReport
    {
        if (! WeeklyReportService::ready() || ! \App\Support\ExecutiveKpis::visibleTo(auth()->user(), (int) $person->id)) {
            return null;
        }
        $report = \App\Models\WeeklyReport::with(['items.staffKpi', 'reviewer:id,name'])->where('user_id', $person->id)->whereDate('week_start', $weekStart->toDateString())->first();

        return $report && ! $report->isEditable() ? $report : null;
    }

    /** The PDF as a string. Pass $data to reuse figures already computed. */
    public function pdf(User $person, Carbon $weekStart, ?array $data = null): string
    {
        return Pdf::loadView('staff.tasks.weekly-report', $data ?? $this->data($person, $weekStart))
            ->setPaper('a4', 'portrait')
            ->output();
    }

    public function filename(User $person, Carbon $weekStart): string
    {
        return 'weekly-task-report-'.Str::slug($person->name).'-'.$weekStart->toDateString().'.pdf';
    }

    /**
     * The person's current supervisor: the HR record first, then an active supervisor
     * assignment. An appraisal's manager may be a former supervisor, so is not used.
     */
    public function supervisorFor(User $person): ?User
    {
        $employee = DB::table('employees')->where('user_id', $person->id)->first(['id', 'supervisor_user_id']);
        if (! $employee) {
            return null;
        }

        $supervisorId = $employee->supervisor_user_id;

        if (! $supervisorId && Schema::hasTable('staff_supervisor_assignments')) {
            $supervisorId = DB::table('staff_supervisor_assignments')
                ->where('employee_id', $employee->id)->where('is_active', true)
                ->where(fn ($q) => $q->whereNull('effective_to')->orWhereDate('effective_to', '>=', today()))
                ->latest('effective_from')->value('supervisor_user_id');
        }

        $supervisor = $supervisorId ? User::find($supervisorId) : null;

        return $supervisor && $supervisor->id !== $person->id && $supervisor->isActive() && filled($supervisor->email)
            ? $supervisor
            : null;
    }
}
