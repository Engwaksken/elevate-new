<?php

namespace App\Rules;

use App\Models\StaffKpi;
use Closure;
use Illuminate\Contracts\Validation\DataAwareRule;
use Illuminate\Contracts\Validation\ValidationRule;

/** Monthly targets have to add up to the KPI's target, or end at it when the latest result counts. */
class MilestonesAddUp implements DataAwareRule, ValidationRule
{
    private array $data = [];

    public function setData(array $data): static
    {
        $this->data = $data;

        return $this;
    }

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        $months = StaffKpi::cleanMilestones($value);
        if ($months === null) {
            return;
        }
        $target = $this->data['target_value'] ?? null;
        if (! is_numeric($target)) {
            $fail('Give a target number before setting monthly targets.');

            return;
        }
        $level = ($this->data['target_type'] ?? 'total') === 'level';
        $reached = $level ? end($months) : array_sum($months);
        if (abs($reached - (float) $target) >= 0.01) {
            $show = fn ($n) => rtrim(rtrim(number_format((float) $n, 2), '0'), '.');
            $fail(($level ? 'The last monthly target is ' : 'The monthly targets add up to ').$show($reached).', but the target is '.$show($target).'.');
        }
    }
}
