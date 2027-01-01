<?php

namespace App\Services\Attendance;

use App\Models\AttendanceImport;
use App\Models\AttendanceScheduleAssignment;
use App\Models\Employee;
use App\Models\LeaveRequest;
use App\Models\StaffExit;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

/**
 * Attendance week by week, Monday to Friday, straight from the imported clock files.
 *
 * A day counts as attended when the person clocked at all, also when one clock time is missing: HR settles that in the report.
 * Public holidays, approved leave, days before someone started or after they left, and days no clock file covers are not counted.
 */
class AttendanceWeeks
{
    public function __construct(private AttendanceImporter $importer, private AttendanceSettings $settings) {}

    /**
     * @param  array<int, string>|null  $numbers  only these device numbers
     * @param  string  $search  words of a name, or a staff number; the totals are then of the people found
     * @return array{weeks: array, people: Collection, all: array, total: array}
     */
    public function between(CarbonImmutable $from, CarbonImmutable $to, ?array $numbers = null, string $search = ''): array
    {
        $start = $from->startOfWeek(CarbonImmutable::MONDAY);
        $end = $to->startOfWeek(CarbonImmutable::MONDAY)->addDays(6);
        $imports = AttendanceImport::where('status', 'imported')->whereNotNull('period_start')->whereDate('period_start', '<=', $end)->whereDate('period_end', '>=', $start)->get(['id', 'period_start', 'period_end']);
        $covered = fn (string $day) => $imports->contains(fn ($i) => $i->period_start->toDateString() <= $day && $i->period_end->toDateString() >= $day);

        $weeks = [];
        for ($monday = $start; $monday->lte($end); $monday = $monday->addWeek()) {
            $days = array_map(fn ($n) => $monday->addDays($n)->toDateString(), range(0, 4));
            if ($open = array_filter($days, $covered)) {
                $weeks[$days[0]] = ['days' => $days, 'covered' => $open, 'part' => count($open) < 5, 'label' => $monday->format('d M').' to '.$monday->addDays(4)->format('d M')];
            }
        }

        $people = $this->importer->people($imports->modelKeys(), $numbers);
        $leave = LeaveRequest::where('status', 'hr_approved')->whereDate('start_date', '<=', $end)->whereDate('end_date', '>=', $start)->get()->groupBy('employee_id');
        if ($numbers === null) {
            // Staff on leave are listed too when they did not clock in at all.
            $away = Employee::working()->whereIn('id', $leave->keys())->whereNotIn('id', $people->pluck('employee_id')->filter());
            $people = $people->concat($away->map(fn ($e) => ['number' => '', 'employee_id' => $e->id, 'name' => $e->user->name, 'days' => []]))->sortBy('name', SORT_NATURAL | SORT_FLAG_CASE)->values();
        }
        if ($search !== '') {
            $words = preg_split('/\s+/u', mb_strtolower($search), -1, PREG_SPLIT_NO_EMPTY);
            $found = Employee::where('employee_number', 'like', "%{$search}%")->pluck('id')->all();
            $people = $people->filter(fn ($p) => in_array($p['employee_id'], $found, true) || collect($words)->every(fn ($w) => str_contains(mb_strtolower($p['name']), $w)))->values();
        }
        $ids = $people->pluck('employee_id')->filter()->all();
        $facts = [
            'employees' => Employee::whereKey($ids)->get(['id', 'start_date', 'employment_type'])->keyBy('id'),
            'exits' => StaffExit::whereIn('employee_id', $ids)->whereNotNull('last_working_date')->where('status', '!=', 'cancelled')->orderBy('id')->get()->keyBy('employee_id'),
            'leave' => $leave,
            'holidays' => $this->settings->holidays(),
            'hours' => AttendanceScheduleAssignment::with('schedule')->whereIn('employee_id', $ids)->orderBy('starts_on')->get()->groupBy('employee_id'), 'default' => $this->settings->defaultSchedule(),
        ];
        $last = $end->toDateString();
        $people = $people->map(function ($person) use ($weeks, $facts, $start, $last) {
            $person['days'] = array_filter($person['days'], fn ($day) => $day >= $start->toDateString() && $day <= $last, ARRAY_FILTER_USE_KEY);
            $person['weeks'] = array_map(fn ($week) => $this->week($person, $week, $facts), $weeks);

            return $person + ['total' => $this->add($person['weeks'])];
        })->filter(fn ($p) => $p['days'] !== [] || $p['total']['leave'] > 0)->values();

        return [
            'weeks' => $weeks, 'people' => $people, 'total' => $this->add($people->pluck('total')->all()),
            'all' => collect($weeks)->map(fn ($w, $key) => $this->add($people->pluck('weeks.'.$key)->all()))->all(),
        ];
    }

    /**
     * The same weeks added up for charts: what happened to the working days, by weekday and by person.
     *
     * @param  array  $data  from between()
     */
    public function summary(array $data): array
    {
        $none = ['complete' => 0, 'short' => 0, 'missing' => 0, 'absent' => 0, 'leave' => 0];
        $parts = $none;
        $weekdays = array_fill(0, 5, ['attended' => 0, 'counted' => 0]);
        $people = $data['people']->map(function ($person) use (&$parts, &$weekdays, $none) {
            $mine = $none;
            foreach ($person['weeks'] as $week) {
                foreach (array_values($week['days']) as $n => $day) {
                    $part = $day['state'] === 'attended' ? (! $day['in'] || ! $day['out'] ? 'missing' : ($day['balance'] < 0 ? 'short' : 'complete')) : $day['state'];
                    if (! isset($none[$part])) {
                        continue; // a holiday, or a day that does not count for this person
                    }
                    $mine[$part]++;
                    $parts[$part]++;
                    if ($part !== 'leave') {
                        $weekdays[$n]['counted']++;
                        $weekdays[$n]['attended'] += $part === 'absent' ? 0 : 1;
                    }
                }
            }

            return ['name' => $person['name'], 'employee_id' => $person['employee_id'], 'parts' => $mine] + $person['total'];
        });

        return ['parts' => $parts, 'weekdays' => array_map(fn ($d) => $this->figures($d['attended'], $d['counted']), $weekdays), 'people' => $people, 'below' => $people->where('below', true)->count()];
    }

    private function week(array $person, array $week, array $facts): array
    {
        $id = $person['employee_id'];
        $first = $facts['employees']->get($id)?->start_date?->toDateString();
        $final = $facts['exits']->get($id)?->last_working_date?->toDateString();
        $days = [];
        foreach ($week['days'] as $day) {
            $clocked = $person['days'][$day] ?? null;
            $state = match (true) {
                ! in_array($day, $week['covered'], true), $first !== null && $day < $first, $final !== null && $day > $final => 'none',
                isset($facts['holidays'][$day]) => 'holiday',
                ($facts['leave']->get($id) ?? collect())->contains(fn ($l) => $l->start_date->toDateString() <= $day && $l->end_date->toDateString() >= $day) => 'leave',
                $clocked !== null => 'attended',
                default => 'absent',
            };
            $hours = ($facts['hours']->get($id) ?? collect())->last(fn ($a) => $a->starts_on->toDateString() <= $day)?->schedule ?? AttendanceSettings::fallback($facts['default'], $facts['employees']->get($id));
            $minutes = max(0, ($clocked['minutes'] ?? 0) - (int) $hours->break_minutes);
            // Above or below the daily hours counts on working days only.
            $days[$day] = ['state' => $state, 'in' => $clocked['in'] ?? null, 'out' => $clocked['out'] ?? null, 'minutes' => $minutes, 'balance' => $state === 'attended' ? AttendanceCalculator::balance($minutes, (int) $hours->minimum_minutes, (int) $hours->grace_minutes) : 0];
        }
        $states = array_count_values(array_column($days, 'state'));
        $balances = array_column($days, 'balance');

        return ['days' => $days] + $this->figures($states['attended'] ?? 0, ($states['attended'] ?? 0) + ($states['absent'] ?? 0), array_sum(array_column($days, 'minutes')), count(array_filter($balances, fn ($b) => $b < 0)), array_sum(array_filter($balances, fn ($b) => $b > 0)), $states['leave'] ?? 0);
    }

    private function add(array $parts): array
    {
        return $this->figures(array_sum(array_column($parts, 'attended')), array_sum(array_column($parts, 'counted')), array_sum(array_column($parts, 'minutes')), array_sum(array_column($parts, 'short')), array_sum(array_column($parts, 'extra')), array_sum(array_column($parts, 'leave')));
    }

    private function figures(int $attended, int $counted, int $minutes = 0, int $short = 0, int $extra = 0, int $leave = 0): array
    {
        return ['attended' => $attended, 'counted' => $counted, 'minutes' => $minutes, 'short' => $short, 'extra' => $extra, 'leave' => $leave, 'percent' => $counted ? (int) round($attended * 100 / $counted) : null, 'below' => AttendanceCalculator::below($attended, $counted, $this->settings->targetHundredths())];
    }
}
