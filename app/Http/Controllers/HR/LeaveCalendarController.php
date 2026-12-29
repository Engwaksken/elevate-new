<?php

namespace App\Http\Controllers\HR;

use App\Http\Controllers\Concerns\ExportsTables;
use App\Http\Controllers\Controller;
use App\Models\Department;
use App\Services\LeaveCalendarService;
use Illuminate\Http\Request;

/** The leave calendar on the website: month grid, list and exports. */
class LeaveCalendarController extends Controller
{
    use ExportsTables;

    public function __invoke(Request $request, LeaveCalendarService $calendar)
    {
        abort_unless(LeaveCalendarService::opens($request->user()), 403);

        $filters = $request->validate([
            'month' => ['nullable', 'date_format:Y-m'],
            'department_id' => ['nullable', 'integer', 'exists:departments,id'],
            'view' => ['nullable', 'in:calendar,agenda'],
        ]);
        $data = $calendar->month($request->user(), $filters['month'] ?? null, isset($filters['department_id']) ? (int) $filters['department_id'] : null);

        if ($format = $this->exportFormat($request)) {
            $month = $data['start']->format('F Y');

            return $this->exportTable($format, 'Leave Calendar '.$month, $data['entries'], [
                'Name' => fn ($e) => $e['name'],
                'Department' => fn ($e) => $e['department'],
                'Leave' => fn ($e) => $e['type'],
                'First Day' => fn ($e) => $e['start']->format('d M Y'),
                'Last Day' => fn ($e) => $e['end']->format('d M Y'),
                'Leave Days' => fn ($e) => $e['days'],
            ], array_filter([
                'Month' => $month,
                'Department' => isset($filters['department_id']) ? Department::find($filters['department_id'])?->name : null,
            ]));
        }

        return view('hr.leave-calendar', $data + [
            'departments' => Department::orderBy('name')->get(['id', 'name']),
            'activeView' => $filters['view'] ?? 'calendar',
        ]);
    }
}
