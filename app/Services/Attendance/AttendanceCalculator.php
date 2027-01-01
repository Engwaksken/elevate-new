<?php

namespace App\Services\Attendance;

use App\Models\AttendanceAdjustment;
use App\Models\AttendancePunch;
use App\Models\AttendanceSchedule;
use App\Models\AttendanceScheduleAssignment;
use App\Models\Employee;
use App\Models\LeaveRequest;
use App\Models\StaffExit;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

/**
 * Works out each person's days from the clock times, approved leave, holidays and HR's decisions.
 * It never guesses: a scheduled day without complete clock times stays unresolved until HR decides.
 */
class AttendanceCalculator
{
    public const LABELS = [
        'attended' => 'Attended', 'short' => 'Too few hours', 'absent' => 'Absent', 'missing_punch' => 'Missing clock time', 'no_record' => 'No record',
        'leave' => 'Approved leave', 'holiday' => 'Public holiday', 'fieldwork' => 'Fieldwork', 'travel' => 'Official travel', 'excused' => 'Excused',
        'off' => 'Not scheduled', 'not_employed' => 'Not employed', 'future' => 'Not yet',
    ];

    /** Scheduled days that count in the percentage. */
    private const COUNTED = ['attended', 'short', 'absent', 'missing_punch', 'no_record'];

    private const UNRESOLVED = ['missing_punch', 'no_record'];

    /** Clocking this long before the start or after the end still belongs to the day. */
    private const EARLY_MINUTES = 240;

    private const LATE_MINUTES = 360;

    /** People may come at 06:00 and leave late at night: until this hour a clock time still belongs to the day before. */
    public const NIGHT_ENDS = 4;

    /** From this hour a lone or second clock-in is somebody leaving: the device often records the last press of the day as a clock-in. */
    private const LEAVING_FROM = 15;

    public function __construct(private AttendanceSettings $settings) {}

    /** Exact comparison with whole numbers: 80% of the days is not below 80%. */
    public static function below(int $attended, int $scheduled, int $targetHundredths): bool
    {
        return $scheduled > 0 && $attended * 10000 < $scheduled * $targetHundredths;
    }

    /**
     * Reads the last press of a day as leaving when the device recorded no clock-out that day.
     *
     * @param  array<int, array{at: CarbonImmutable, direction: ?string}>  $times  in order
     * @return array{0: array, 1: bool} the times, and whether one was read differently from the device
     */
    public static function readLeaving(array $times): array
    {
        $last = $times ? $times[count($times) - 1] : null;
        if (! $last || in_array('out', array_column($times, 'direction'), true) || $last['at']->hour < self::LEAVING_FROM || (count($times) > 1 && $last['direction'] !== 'in')) {
            return [$times, false];
        }
        $leaving = ['at' => $last['at'], 'direction' => 'out'];
        // Presses within the hour before are the same departure, pressed again.
        $before = array_values(array_filter(array_slice($times, 0, -1), fn ($t) => $t['at']->diffInMinutes($last['at']) >= 60));

        return [[...$before, $leaving], true];
    }

    /** Minutes worked above the daily hours, or below them as a negative number. Zero when a clock time is missing, no hours are set, or the difference is within the minutes HR allows. */
    public static function balance(int $worked, int $required, int $grace = 0): int
    {
        $balance = $worked > 0 && $required > 0 ? $worked - $required : 0;

        return $balance < 0 && -$balance <= $grace ? 0 : $balance;
    }

    /** @return array totals, outcome and days, ready for a report line */
    public function summarise(array $days): array
    {
        $count = fn (array $statuses) => count(array_filter($days, fn ($d) => in_array($d['status'], $statuses, true)));
        $credited = $this->settings->get('fieldwork') === 'credit' ? ['fieldwork', 'travel'] : [];
        $scheduled = $count([...self::COUNTED, ...$credited]);
        $attended = $count(['attended', ...$credited]);
        $unresolved = $count(self::UNRESOLVED);

        return [
            'scheduled_days' => $scheduled, 'attended_days' => $attended, 'absent_days' => $count(['absent', 'short']), 'unresolved_days' => $unresolved,
            'approved_days' => $count(array_diff(['leave', 'fieldwork', 'travel', 'excused'], $credited)),
            'late_days' => count(array_filter($days, fn ($d) => $d['late'] > 0)), 'early_days' => count(array_filter($days, fn ($d) => $d['early'] > 0)),
            'missing_punches' => $count(['missing_punch']), 'worked_minutes' => array_sum(array_column($days, 'worked')),
            'outcome' => match (true) {
                $unresolved > 0 => 'provisional',
                $scheduled === 0 => 'not_applicable',
                self::below($attended, $scheduled, $this->settings->targetHundredths()) => 'below',
                default => 'met',
            },
            'days' => $days,
        ];
    }

    /** @return array<int, array<string, array>> employee id => date => day */
    public function days(Collection $employees, CarbonImmutable $from, CarbonImmutable $to): array
    {
        $ids = $employees->modelKeys();
        $punches = AttendancePunch::whereIn('employee_id', $ids)->whereBetween('punched_at', [$from->subDay()->startOfDay(), $to->addDays(2)->endOfDay()])->orderBy('punched_at')->get()->groupBy('employee_id');
        $leave = LeaveRequest::whereIn('employee_id', $ids)->where('status', 'hr_approved')->whereDate('start_date', '<=', $to)->whereDate('end_date', '>=', $from)->get()->groupBy('employee_id');
        $adjustments = AttendanceAdjustment::whereIn('employee_id', $ids)->whereNull('revoked_at')->whereDate('date', '>=', $from)->whereDate('date', '<=', $to)->orderBy('id')->get()->groupBy('employee_id');
        $assignments = AttendanceScheduleAssignment::with('schedule')->whereIn('employee_id', $ids)->orderBy('starts_on')->get()->groupBy('employee_id');
        $lastDays = StaffExit::whereIn('employee_id', $ids)->whereNotNull('last_working_date')->where('status', '!=', 'cancelled')->orderBy('id')->get()->keyBy('employee_id');
        $default = $this->settings->defaultSchedule();
        $holidays = $this->settings->holidays();

        $result = [];
        foreach ($employees as $employee) {
            $result[$employee->id] = $this->employeeDays($employee, $from, $to, $punches->get($employee->id, collect()), $leave->get($employee->id, collect()),
                $adjustments->get($employee->id, collect()), $assignments->get($employee->id, collect()), $lastDays->get($employee->id)?->last_working_date?->toDateString(), $default, $holidays);
        }

        return $result;
    }

    private function employeeDays(Employee $employee, CarbonImmutable $from, CarbonImmutable $to, Collection $punches, Collection $leave, Collection $adjustments, Collection $assignments, ?string $lastDay, AttendanceSchedule $default, array $holidays): array
    {
        $default = AttendanceSettings::fallback($default, $employee);
        // One day more on each side, so a night shift takes the clock times that belong to it.
        $windows = [];
        for ($date = $from->subDay(); $date->lte($to->addDay()); $date = $date->addDay()) {
            $schedule = $assignments->last(fn ($a) => $a->starts_on->toDateString() <= $date->toDateString())?->schedule ?? $default;
            $hours = $schedule->days[$date->isoWeekday()] ?? null;
            $start = $hours ? $date->setTimeFromTimeString($hours['start']) : null;
            $end = $hours ? $date->setTimeFromTimeString($hours['end']) : null;
            if ($start && $end->lte($start)) {
                $end = $end->addDay();
            }
            $windows[$date->toDateString()] = ['schedule' => $schedule, 'start' => $start, 'end' => $end, 'punches' => []];
        }
        foreach ($punches as $punch) {
            $at = CarbonImmutable::instance($punch->punched_at);
            $day = $this->dayOf($at, $windows);
            if ($day !== null) {
                $windows[$day]['punches'][] = ['at' => $at, 'direction' => $punch->direction];
            }
        }

        $days = [];
        for ($date = $from; $date->lte($to); $date = $date->addDay()) {
            $key = $date->toDateString();
            $days[$key] = $this->day($key, $windows[$key], [
                'employed' => ($employee->start_date === null || $employee->start_date->toDateString() <= $key) && ($lastDay === null || $key <= $lastDay),
                'holiday' => $holidays[$key] ?? null,
                'leave' => $leave->contains(fn ($l) => $l->start_date->toDateString() <= $key && $l->end_date->toDateString() >= $key),
                'adjustment' => $adjustments->last(fn ($a) => $a->date->toDateString() === $key),
            ]);
        }

        return $days;
    }

    /** The working day a clock time belongs to: the nearest shift around it, else its own date. */
    private function dayOf(CarbonImmutable $at, array $windows): ?string
    {
        $best = null;
        $distance = null;
        foreach ([$at->subDay()->toDateString(), $at->toDateString(), $at->addDay()->toDateString()] as $key) {
            $w = $windows[$key] ?? null;
            if (! $w || ! $w['start'] || $at->lt($w['start']->subMinutes(self::EARLY_MINUTES)) || $at->gt($w['end']->addMinutes(self::LATE_MINUTES)->max($w['start']->addDay()->setTime(self::NIGHT_ENDS, 0)->subSecond()))) {
                continue;
            }
            $away = $at->lt($w['start']) ? $at->diffInMinutes($w['start']) : ($at->gt($w['end']) ? $w['end']->diffInMinutes($at) : 0);
            if ($distance === null || $away < $distance) {
                [$best, $distance] = [$key, $away];
            }
        }

        return $best ?? (isset($windows[$at->toDateString()]) ? $at->toDateString() : null);
    }

    private function day(string $date, array $window, array $facts): array
    {
        $adjustment = $facts['adjustment'];
        $times = $this->collapse($window['punches']);
        $notes = [];
        if ($adjustment?->kind === 'times') {
            $in = CarbonImmutable::parse($date.' '.$adjustment->start_time);
            $out = CarbonImmutable::parse($date.' '.$adjustment->end_time);
            $times = [['at' => $in, 'direction' => 'in'], ['at' => $out->lte($in) ? $out->addDay() : $out, 'direction' => 'out']];
        }
        $read = false;
        if ($adjustment?->kind !== 'times' && ! ($window['start'] && $window['start']->hour >= 12)) {
            [$times, $read] = self::readLeaving($times);
        }
        [$in, $out, $worked, $problem] = $this->pair($times);
        $schedule = $window['schedule'];
        if ($worked > 0) {
            // Lunch comes off the whole day. Somebody who clocked out for lunch has already lost that time.
            $worked = min($worked, max(0, (int) floor($in->diffInMinutes($out)) - (int) $schedule->break_minutes));
        }

        $status = match (true) {
            ! $facts['employed'] => 'not_employed',
            $adjustment !== null && in_array($adjustment->kind, ['fieldwork', 'travel', 'excused', 'absent'], true) && $window['start'] !== null && ! $facts['holiday'] => $adjustment->kind,
            $facts['holiday'] !== null => 'holiday',
            $window['start'] === null => 'off',
            $facts['leave'] => 'leave',
            $adjustment?->kind === 'present' => 'attended',
            $window['start']->isFuture() || ($times !== [] && $problem && $window['end']->isFuture()) => 'future',
            $times === [] => 'no_record',
            $problem !== null => 'missing_punch',
            self::balance($worked, (int) $schedule->minimum_minutes, (int) $schedule->grace_minutes) < 0 || ($schedule->minimum_minutes > 0 && $worked === 0) => 'short',
            default => 'attended',
        };
        if ($problem !== null && $adjustment?->kind !== 'present' && in_array($status, ['missing_punch', 'off', 'holiday'], true)) {
            $notes[] = $problem;
        }
        if ($read && in_array($status, ['attended', 'short', 'missing_punch'], true) && $adjustment?->kind !== 'present') {
            $notes[] = 'The device recorded the last press as a clock-in; it is read as leaving.';
        }
        if ($facts['leave'] && $times !== [] && $status === 'leave') {
            $notes[] = 'Clocked while on approved leave.';
        }
        $measured = in_array($status, ['attended', 'short'], true) && ! $schedule->flexible && $adjustment?->kind !== 'present';
        $late = $measured && $in ? (int) floor(max(0, $window['start']->diffInMinutes($in, false))) : 0;
        $early = $measured && $out ? (int) floor(max(0, $out->diffInMinutes($window['end'], false))) : 0;

        return [
            'status' => $status, 'in' => $in?->format('H:i'), 'out' => $out?->format('H:i'), 'times' => array_map(fn ($t) => $t['at']->format('H:i').($t['direction'] ? ' '.$t['direction'] : ''), $times),
            'worked' => $worked, 'required' => (int) $schedule->minimum_minutes, 'late' => $late > (int) $schedule->grace_minutes ? $late : 0, 'early' => $early > (int) $schedule->grace_minutes ? $early : 0,
            'adjusted' => $adjustment?->id, 'note' => implode(' ', $notes) ?: ($facts['holiday'] && $status === 'holiday' ? $facts['holiday'] : null),
        ];
    }

    /** Several presses within a few minutes are one. */
    private function collapse(array $punches): array
    {
        $kept = [];
        foreach ($punches as $punch) {
            $last = $kept ? $kept[count($kept) - 1] : null;
            if ($last && $last['direction'] === $punch['direction'] && $last['at']->diffInSeconds($punch['at']) <= (int) $this->settings->get('repeat_minutes') * 60) {
                continue;
            }
            $kept[] = $punch;
        }

        return $kept;
    }

    /** @return array{0: ?CarbonImmutable, 1: ?CarbonImmutable, 2: int, 3: ?string} first in, last out, minutes worked, and what is wrong */
    private function pair(array $times): array
    {
        if ($times === []) {
            return [null, null, 0, null];
        }
        $directed = array_filter(array_column($times, 'direction')) !== [];
        $ins = $directed ? array_values(array_filter($times, fn ($t) => $t['direction'] !== 'out')) : $times;
        $outs = $directed ? array_values(array_filter($times, fn ($t) => $t['direction'] === 'out')) : $times;
        $in = $ins ? $ins[0]['at'] : null;
        $out = $outs ? $outs[count($outs) - 1]['at'] : null;
        if (! $directed && count($times) === 1) {
            return [$in, null, 0, 'Clocked only once.'];
        }
        if (! $in || ! $out || $out->lte($in)) {
            return [$in, $out && $in && $out->lte($in) ? null : $out, 0, $in ? 'No clock-out.' : 'No clock-in.'];
        }
        if ($this->settings->get('pairing') === 'first_last') {
            return [$in, $out, (int) floor($in->diffInMinutes($out)), null];
        }
        if (count($times) % 2 !== 0) {
            return [$in, $out, 0, 'A clock-in or clock-out is missing.'];
        }
        $worked = 0;
        foreach (array_chunk($times, 2) as [$a, $b]) {
            if ($directed && ($a['direction'] === 'out' || $b['direction'] !== 'out')) {
                return [$in, $out, 0, 'Clock-ins and clock-outs do not follow each other.'];
            }
            $worked += $a['at']->diffInMinutes($b['at']);
        }

        return [$in, $out, (int) floor($worked), null];
    }
}
