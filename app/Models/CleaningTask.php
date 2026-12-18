<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/** A cleaning job done on the same weekdays every week, e.g. "Mop the reception, Mon to Fri". */
class CleaningTask extends Model
{
    protected $guarded = ['id'];

    protected $casts = ['is_active' => 'boolean'];

    public function assignee(): BelongsTo { return $this->belongsTo(User::class, 'assigned_user_id'); }
    public function checks(): HasMany { return $this->hasMany(CleaningCheck::class); }

    public function scopeActive(Builder $query): Builder { return $query->where('is_active', true); }

    /** @return list<int> ISO weekdays */
    public function dayList(): array
    {
        return array_values(array_filter(array_map('intval', explode(',', (string) $this->days)), fn ($d) => isset(StaffMeeting::DAYS[$d])));
    }

    public function isDueOn(Carbon $date): bool { return in_array($date->dayOfWeekIso, $this->dayList(), true); }

    public function daysLabel(): string
    {
        $days = $this->dayList();
        if ($days === [1, 2, 3, 4, 5]) {
            return 'Mon to Fri';
        }
        if (count($days) === 7) {
            return 'Every day';
        }

        return implode(', ', array_map(fn ($d) => StaffMeeting::DAYS[$d], $days));
    }

    /** How many times it fell due between the two dates, both included. */
    public function timesDue(Carbon $from, Carbon $to): int
    {
        $n = 0;
        for ($d = $from->copy()->startOfDay(); $d->lte($to); $d->addDay()) {
            $n += $this->isDueOn($d) ? 1 : 0;
        }

        return $n;
    }
}
