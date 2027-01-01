<?php

namespace App\Services\Attendance;

use App\Models\AttendanceSchedule;
use App\Models\Employee;
use App\Services\LeaveSettings;
use App\Services\SettingsService;

/** Attendance rules HR decides. The defaults are proposals until HR saves them. */
class AttendanceSettings
{
    public const DEFAULTS = ['target' => '80', 'week_starts' => '1', 'pairing' => 'first_last', 'fieldwork' => 'exclude', 'repeat_minutes' => '2'];

    /** Full-time staff work from 08:00 to 17:00: eight hours and an hour for lunch, unless HR saves other working hours. */
    public const DAILY_MINUTES = 480;

    public const LUNCH_MINUTES = 60;

    /** Arriving or leaving this many minutes off the hours is allowed. */
    public const GRACE_MINUTES = 15;

    public const PAIRING = ['first_last' => 'First clock-in to last clock-out', 'pairs' => 'Every in and out, one after the other'];

    public const FIELDWORK = ['exclude' => 'Leave the day out', 'credit' => 'Count the day as attended'];

    public function __construct(private SettingsService $settings, private LeaveSettings $leave) {}

    public function get(string $key): string
    {
        return (string) $this->settings->get('attendance.'.$key, self::DEFAULTS[$key]);
    }

    public function save(array $values): void
    {
        foreach (array_intersect_key($values, self::DEFAULTS) as $key => $value) {
            $this->settings->set('attendance.'.$key, (string) $value, 'string', 'attendance');
        }
        $this->settings->set('attendance.confirmed_at', now()->toIso8601String(), 'string', 'attendance');
    }

    /** HR has looked at the rules. Reports can be prepared before that, but not verified. */
    public function confirmed(): bool
    {
        return filled($this->settings->get('attendance.confirmed_at'));
    }

    /** The target in hundredths of a percent, so it is compared without rounding. */
    public function targetHundredths(): int
    {
        return (int) round((float) $this->get('target') * 100);
    }

    /** @return array<string, string> date => name */
    public function holidays(): array
    {
        return $this->leave->holidayMap();
    }

    public static function partTime(?Employee $employee): bool
    {
        return preg_replace('/[^a-z]/', '', strtolower((string) $employee?->employment_type)) === 'parttime';
    }

    /** What somebody without their own hours follows. Full-time hours do not fit part-time staff, so for them no day is late or too short until HR gives them hours. */
    public static function fallback(AttendanceSchedule $default, ?Employee $employee): AttendanceSchedule
    {
        return self::partTime($employee) ? $default->replicate()->fill(['minimum_minutes' => 0, 'flexible' => true]) : $default;
    }

    /** The pattern for people without their own: the saved default, else 08:00 to 17:00 on the leave module's working days. */
    public function defaultSchedule(): AttendanceSchedule
    {
        return AttendanceSchedule::where('is_default', true)->first() ?? new AttendanceSchedule([
            'name' => 'Office hours', 'days' => array_fill_keys($this->leave->workingWeekdays(), ['start' => '08:00', 'end' => '17:00']),
            'grace_minutes' => self::GRACE_MINUTES, 'break_minutes' => self::LUNCH_MINUTES, 'minimum_minutes' => self::DAILY_MINUTES, 'flexible' => false, 'is_default' => true,
        ]);
    }
}
