<?php

namespace App\Http\Controllers\HR;

use App\Http\Controllers\Concerns\ExportsTables;
use App\Http\Controllers\Controller;
use App\Models\Department;
use App\Models\LeaveRequest;
use App\Services\LeaveSettings;
use App\Support\LeaveApprovalAccess;
use App\Support\OperationsAccess;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Http\Request;

/**
 * Who is away and when: every leave request HR has approved, month by month,
 * for all staff. The type of leave can be private (sick, maternity...), so only
 * the person, their supervisor and HR see it; the reason is never shown here.
 */
class LeaveCalendarController extends Controller
{
    use ExportsTables;

    public function __invoke(Request $request, LeaveSettings $settings)
    {
        $user = $request->user();
        abort_if(OperationsAccess::boardOnly($user), 403);

        $filters = $request->validate([
            'month' => ['nullable', 'date_format:Y-m'],
            'department_id' => ['nullable', 'integer', 'exists:departments,id'],
            'view' => ['nullable', 'in:calendar,agenda'],
        ]);

        $start = CarbonImmutable::createFromFormat('!Y-m', $filters['month'] ?? now()->format('Y-m'));
        $end = $start->endOfMonth();
        $gridStart = $start->startOfWeek(CarbonInterface::MONDAY);
        $gridEnd = $end->endOfWeek(CarbonInterface::SUNDAY);

        $approved = LeaveRequest::query()
            ->with(['employee.user', 'employee.department', 'leaveType'])
            ->where('status', LeaveRequest::STATUS_HR_APPROVED)
            ->whereDate('start_date', '<=', $gridEnd->toDateString())
            ->whereDate('end_date', '>=', $gridStart->toDateString())
            ->when($filters['department_id'] ?? null, fn ($q, $id) => $q->whereHas('employee', fn ($e) => $e->where('department_id', $id)))
            ->orderBy('start_date')->orderBy('id')
            ->get();

        $isHr = LeaveApprovalAccess::isHr($user);
        $entries = $approved->map(fn (LeaveRequest $leave) => [
            'name' => $leave->employee?->user?->name ?? 'Former staff member',
            'department' => $leave->employee?->department?->name,
            'type' => $isHr || (int) $leave->employee?->user_id === (int) $user->id || LeaveApprovalAccess::supervises($user, $leave)
                ? ($leave->leaveType?->name ?? 'Leave')
                : 'On leave',
            'start' => $leave->start_date->toImmutable(),
            'end' => $leave->end_date->toImmutable(),
            'days' => (float) $leave->days_requested,
        ]);

        // The list and the exports cover the chosen month; the grid also fills the weeks at its edges.
        $monthEntries = $entries->filter(fn ($e) => $e['start']->lte($end) && $e['end']->gte($start))->values();

        if ($format = $this->exportFormat($request)) {
            return $this->exportTable($format, 'Leave Calendar '.$start->format('F Y'), $monthEntries, [
                'Name' => fn ($e) => $e['name'],
                'Department' => fn ($e) => $e['department'],
                'Leave' => fn ($e) => $e['type'],
                'First Day' => fn ($e) => $e['start']->format('d M Y'),
                'Last Day' => fn ($e) => $e['end']->format('d M Y'),
                'Leave Days' => fn ($e) => $e['days'],
            ], array_filter([
                'Month' => $start->format('F Y'),
                'Department' => isset($filters['department_id']) ? Department::find($filters['department_id'])?->name : null,
            ]));
        }

        // Same rule as the day count: weekends and public holidays are not leave days.
        $weekdays = $settings->workingWeekdays();
        $holidays = $settings->holidayMap();
        $days = [];
        foreach ($entries as $entry) {
            for ($date = $entry['start']->max($gridStart); $date->lte($entry['end']) && $date->lte($gridEnd); $date = $date->addDay()) {
                if (in_array($date->isoWeekday(), $weekdays, true) && ! isset($holidays[$date->toDateString()])) {
                    $days[$date->toDateString()][] = $entry;
                }
            }
        }

        return view('hr.leave-calendar', [
            'start' => $start,
            'gridStart' => $gridStart,
            'gridEnd' => $gridEnd,
            'days' => $days,
            'holidays' => $holidays,
            'entries' => $monthEntries,
            'departments' => Department::orderBy('name')->get(['id', 'name']),
            'activeView' => $filters['view'] ?? 'calendar',
        ]);
    }
}
