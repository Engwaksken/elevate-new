<?php

namespace App\Http\Controllers\Admin\HR;

use App\Http\Controllers\Controller;
use App\Models\AttendanceSchedule;
use App\Models\AttendanceScheduleAssignment;
use App\Models\Employee;
use App\Services\Attendance\AttendanceSettings;
use App\Services\AuditService;
use App\Support\AttendanceAccess;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/** Attendance rules and working patterns. HR only. Public holidays and leave come from the leave module. */
class AttendanceSettingsController extends Controller
{
    public function __construct(private AttendanceSettings $settings, private AuditService $audit) {}

    public function index(Request $request)
    {
        $this->authorise($request);
        $search = trim((string) ($request->validate(['search' => ['nullable', 'string', 'max:100']])['search'] ?? ''));

        $employees = Employee::working();

        return view('admin.hr.attendance.settings', [
            'partTime' => $employees->filter(fn ($e) => AttendanceSettings::partTime($e))->whereNotIn('id', AttendanceScheduleAssignment::pluck('employee_id')),
            'settings' => $this->settings, 'default' => $this->settings->defaultSchedule(), 'schedules' => AttendanceSchedule::withCount('assignments')->orderByDesc('is_default')->orderBy('name')->get(),
            'assignments' => AttendanceScheduleAssignment::with('employee.user:id,name', 'schedule')->when($search, fn ($q) => $q->whereHas('employee', fn ($e) => $e->search($search)))->orderBy(Employee::nameOf('attendance_schedule_assignments.employee_id'))->orderByDesc('starts_on')->paginate(30)->withQueryString(), 'search' => $search,
            'employees' => $employees,
        ]);
    }

    public function rules(Request $request)
    {
        $this->authorise($request);
        $data = $request->validate([
            'target' => ['required', 'numeric', 'min:1', 'max:100', 'decimal:0,2'], 'week_starts' => ['required', 'integer', 'between:1,7'], 'pairing' => ['required', Rule::in(array_keys(AttendanceSettings::PAIRING))],
            'fieldwork' => ['required', Rule::in(array_keys(AttendanceSettings::FIELDWORK))], 'repeat_minutes' => ['required', 'integer', 'between:0,30'], 'confirm' => ['accepted'],
        ]);
        unset($data['confirm']);
        $old = collect(AttendanceSettings::DEFAULTS)->map(fn ($v, $k) => $this->settings->get($k))->all();
        $this->settings->save($data);
        $this->audit->log('attendance', 'rules_saved', null, $old, $data);

        return back()->with('success', 'The attendance rules were saved.');
    }

    public function schedule(Request $request, ?AttendanceSchedule $schedule = null)
    {
        $this->authorise($request);
        $data = $request->validate([
            'name' => ['required', 'string', 'max:100'], 'on' => ['nullable', 'array'], 'on.*' => ['integer', 'between:1,7'], 'start' => ['array'], 'end' => ['array'], 'start.*' => ['nullable', 'date_format:H:i'], 'end.*' => ['nullable', 'date_format:H:i'],
            'grace_minutes' => ['required', 'integer', 'between:0,240'], 'break_minutes' => ['required', 'integer', 'between:0,240'], 'daily_hours' => ['required', 'numeric', 'between:0,24'], 'flexible' => ['nullable', 'boolean'], 'is_default' => ['nullable', 'boolean'],
        ]);
        $days = [];
        foreach ($data['on'] ?? [] as $day) {
            [$start, $end] = [$data['start'][$day] ?? null, $data['end'][$day] ?? null];
            if (! $start || ! $end || $start === $end) {
                throw ValidationException::withMessages(['start' => 'Enter a start and an end for every working day.']);
            }
            $days[$day] = ['start' => $start, 'end' => $end];
        }
        $minimum = (int) round($data['daily_hours'] * 60);
        foreach ($days as $hours) {
            $length = (strtotime($hours['end']) - strtotime($hours['start'])) / 60;
            if ($minimum > ($length > 0 ? $length : $length + 1440) - $data['break_minutes'] && empty($data['flexible'])) {
                throw ValidationException::withMessages(['daily_hours' => 'The day from '.$hours['start'].' to '.$hours['end'].', without the break, is shorter than the hours to work. Lower the hours to work, or make the day longer.']);
            }
        }
        $values = ['minimum_minutes' => $minimum, 'name' => $data['name'], 'days' => $days, 'flexible' => (bool) ($data['flexible'] ?? false), 'is_default' => (bool) ($data['is_default'] ?? false)] + collect($data)->only(['grace_minutes', 'break_minutes'])->all();
        DB::transaction(function () use ($schedule, $values) {
            $old = $schedule?->exists ? $schedule->toArray() : [];
            if ($values['is_default']) {
                AttendanceSchedule::where('is_default', true)->update(['is_default' => false]);
            }
            $schedule = $schedule?->exists ? tap($schedule)->update($values) : AttendanceSchedule::create($values);
            $this->audit->log('attendance', 'schedule_saved', $schedule, $old, $values);
        });

        return back()->with('success', 'The working hours were saved.');
    }

    public function destroySchedule(Request $request, AttendanceSchedule $schedule)
    {
        $this->authorise($request);
        if ($schedule->assignments()->exists()) {
            return back()->withErrors(['schedule' => 'These working hours are given to staff. Change that first.']);
        }
        $this->audit->log('attendance', 'schedule_deleted', $schedule, $schedule->toArray(), []);
        $schedule->delete();

        return back()->with('success', 'The working hours were deleted.');
    }

    public function assign(Request $request)
    {
        $this->authorise($request);
        $data = $request->validate(['employee_ids' => ['required', 'array', 'max:500'], 'employee_ids.*' => ['integer', 'exists:employees,id'], 'attendance_schedule_id' => ['required', 'exists:attendance_schedules,id'], 'starts_on' => ['required', 'date_format:Y-m-d']]);
        DB::transaction(function () use ($data) {
            foreach (array_unique($data['employee_ids']) as $id) {
                $assignment = AttendanceScheduleAssignment::where('employee_id', $id)->whereDate('starts_on', $data['starts_on'])->first() ?? new AttendanceScheduleAssignment(['employee_id' => $id, 'starts_on' => $data['starts_on']]);
                $old = $assignment->exists ? $assignment->toArray() : [];
                $assignment->fill(['attendance_schedule_id' => $data['attendance_schedule_id']])->save();
                $this->audit->log('attendance', 'schedule_given', $assignment, $old, $assignment->toArray());
            }
        });

        return back()->with('success', 'The working hours were given to '.count(array_unique($data['employee_ids'])).' staff.');
    }

    public function unassign(Request $request, AttendanceScheduleAssignment $assignment)
    {
        $this->authorise($request);
        $this->audit->log('attendance', 'schedule_taken_back', $assignment, $assignment->toArray(), []);
        $assignment->delete();

        return back()->with('success', 'The change was removed.');
    }

    private function authorise(Request $request): void
    {
        abort_unless(AttendanceAccess::manages($request->user()), 403);
    }
}
