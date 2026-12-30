<?php

namespace App\Services;

use App\Models\LeaveRequest;
use App\Models\User;
use App\Support\LeaveApprovalAccess;
use App\Support\OperationsAccess;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;

/**
 * Who is away and when, for the website and the app: every leave request HR has
 * approved, month by month, for all staff. The type of leave can be private
 * (sick, maternity...), so only the person, their supervisor and HR see it; the
 * reason is never included.
 */
class LeaveCalendarService
{
    public function __construct(private LeaveSettings $settings)
    {
    }

    /** Board members see approved snapshots only, not staff. */
    public static function opens(User $user): bool
    {
        return ($user->isStaff() || $user->isSuperAdmin()) && ! OperationsAccess::boardOnly($user);
    }

    /**
     * entries: leave touching the month. days: date => entries away that day, over
     * the whole weeks the month falls in (gridStart to gridEnd).
     */
    public function month(User $user, ?string $month, ?int $departmentId = null): array
    {
        $start = CarbonImmutable::createFromFormat('!Y-m', $month ?? now()->format('Y-m'));
        $end = $start->endOfMonth();
        $gridStart = $start->startOfWeek(CarbonInterface::MONDAY);
        $gridEnd = $end->endOfWeek(CarbonInterface::SUNDAY);

        $isHr = LeaveApprovalAccess::isHr($user);
        $entries = LeaveRequest::query()
            ->with(['employee.user', 'employee.department', 'leaveType'])
            ->where('status', LeaveRequest::STATUS_HR_APPROVED)
            ->whereDate('start_date', '<=', $gridEnd->toDateString())
            ->whereDate('end_date', '>=', $gridStart->toDateString())
            ->when($departmentId, fn ($q, $id) => $q->whereHas('employee', fn ($e) => $e->where('department_id', $id)))
            ->orderBy('start_date')->orderBy('id')
            ->get()
            ->map(fn (LeaveRequest $leave) => [
                'id' => $leave->id,
                'employee_id' => $leave->employee_id,
                'name' => $leave->employee?->user?->name ?? 'Former staff member',
                'department' => $leave->employee?->department?->name,
                'type' => $isHr || (int) $leave->employee?->user_id === (int) $user->id || LeaveApprovalAccess::supervises($user, $leave)
                    ? ($leave->leaveType?->name ?? 'Leave')
                    : 'On leave',
                'start' => $leave->start_date->toImmutable(),
                'end' => $leave->end_date->toImmutable(),
                'days' => (float) $leave->days_requested,
            ]);

        // Same rule as the day count: weekends and public holidays are not leave days.
        $weekdays = $this->settings->workingWeekdays();
        $holidays = $this->settings->holidayMap();
        $days = [];
        foreach ($entries as $entry) {
            for ($date = $entry['start']->max($gridStart); $date->lte($entry['end']) && $date->lte($gridEnd); $date = $date->addDay()) {
                if (in_array($date->isoWeekday(), $weekdays, true) && ! isset($holidays[$date->toDateString()])) {
                    $days[$date->toDateString()][] = $entry;
                }
            }
        }

        return [
            'start' => $start,
            'end' => $end,
            'gridStart' => $gridStart,
            'gridEnd' => $gridEnd,
            'days' => $days,
            'holidays' => $holidays,
            'entries' => $entries->filter(fn ($e) => $e['start']->lte($end) && $e['end']->gte($start))->values(),
        ];
    }
}
