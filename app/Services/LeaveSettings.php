<?php

namespace App\Services;

use Carbon\Carbon;
use Illuminate\Support\Collection;

/**
 * Organisation-wide leave rules HR and administrators manage under
 * HR > Leave > Settings. Stored in system_settings (group "leave").
 */
class LeaveSettings
{
    public const DAY_NAMES = [1 => 'Monday', 2 => 'Tuesday', 3 => 'Wednesday', 4 => 'Thursday', 5 => 'Friday', 6 => 'Saturday', 7 => 'Sunday'];

    public function __construct(private SettingsService $settings)
    {
    }

    /** ISO weekday numbers (1 = Monday … 7 = Sunday) that count as working days. */
    public function workingWeekdays(): array
    {
        $days = $this->settings->get('leave.working_weekdays');
        $days = is_array($days) ? array_values(array_unique(array_map('intval', $days))) : [];
        $days = array_values(array_filter($days, fn ($d) => $d >= 1 && $d <= 7));
        sort($days);

        return $days ?: [1, 2, 3, 4, 5];
    }

    /** Public holidays as [['date' => 'Y-m-d', 'name' => ...]], sorted by date. */
    public function publicHolidays(): Collection
    {
        $holidays = $this->settings->get('leave.public_holidays');

        return collect(is_array($holidays) ? $holidays : [])
            ->filter(fn ($h) => is_array($h) && ! empty($h['date']))
            ->map(fn ($h) => ['date' => (string) $h['date'], 'name' => (string) ($h['name'] ?? 'Public holiday')])
            ->unique('date')
            ->sortBy('date')
            ->values();
    }

    /** @return array<string, string> date => name */
    public function holidayMap(): array
    {
        return $this->publicHolidays()->pluck('name', 'date')->all();
    }

    /** Most unused Annual Leave days that carry into the next year when balances are set up. */
    public function carryOverMax(): float
    {
        return max(0, (float) $this->settings->get('leave.carry_over_max', 0));
    }

    /** Stop staff requesting more days than they have left (types with a limit only). */
    public function blockOverBalance(): bool
    {
        return (bool) $this->settings->get('leave.block_over_balance', false);
    }

    /** Days of notice staff must give, counted from today (0 = none). */
    public function minNoticeDays(): int
    {
        return max(0, (int) $this->settings->get('leave.min_notice_days', 0));
    }

    /** Leave type ids the notice rule does not apply to (e.g. sick or compassionate leave). */
    public function noticeExemptTypeIds(): array
    {
        $ids = $this->settings->get('leave.notice_exempt_types');

        return is_array($ids) ? array_values(array_map('intval', $ids)) : [];
    }

    public function saveRules(array $rules): void
    {
        $this->settings->set('leave.working_weekdays', array_values(array_map('intval', $rules['working_weekdays'])), 'json', 'leave');
        $this->settings->set('leave.carry_over_max', (string) (float) ($rules['carry_over_max'] ?? 0), 'string', 'leave');
        $this->settings->set('leave.block_over_balance', ! empty($rules['block_over_balance']) ? '1' : '0', 'string', 'leave');
        $this->settings->set('leave.min_notice_days', (string) (int) ($rules['min_notice_days'] ?? 0), 'string', 'leave');
        $this->settings->set('leave.notice_exempt_types', array_values(array_map('intval', $rules['notice_exempt_types'] ?? [])), 'json', 'leave');
    }

    public function addHoliday(string $date, string $name): void
    {
        $date = Carbon::parse($date)->toDateString();
        $holidays = $this->publicHolidays()->reject(fn ($h) => $h['date'] === $date)
            ->push(['date' => $date, 'name' => $name])->sortBy('date')->values()->all();
        $this->settings->set('leave.public_holidays', $holidays, 'json', 'leave');
    }

    public function removeHoliday(string $date): void
    {
        $holidays = $this->publicHolidays()->reject(fn ($h) => $h['date'] === $date)->values()->all();
        $this->settings->set('leave.public_holidays', $holidays, 'json', 'leave');
    }

    /** Copy one year's holidays to another (same day and month), skipping dates already listed. */
    public function copyHolidays(int $fromYear, int $toYear): int
    {
        $existing = $this->holidayMap();
        $added = 0;
        $holidays = $this->publicHolidays()->all();
        foreach ($this->publicHolidays()->filter(fn ($h) => str_starts_with($h['date'], $fromYear.'-')) as $h) {
            $source = Carbon::parse($h['date']);
            if (! checkdate($source->month, $source->day, $toYear)) {
                continue;
            }
            $date = Carbon::create($toYear, $source->month, $source->day)->toDateString();
            if (! isset($existing[$date])) {
                $holidays[] = ['date' => $date, 'name' => $h['name']];
                $existing[$date] = $h['name'];
                $added++;
            }
        }
        $this->settings->set('leave.public_holidays', collect($holidays)->sortBy('date')->values()->all(), 'json', 'leave');

        return $added;
    }
}
