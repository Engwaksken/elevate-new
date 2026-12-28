<?php

namespace App\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** The performance figures of one quarter, frozen for the Board. It cannot change once approved. */
class OperationsSnapshot extends Model
{
    protected $guarded = ['id'];

    protected $casts = ['metrics' => 'array', 'overview' => 'array', 'calculated_at' => 'datetime', 'approved_at' => 'datetime', 'year' => 'integer', 'quarter' => 'integer'];

    public function preparer(): BelongsTo { return $this->belongsTo(User::class, 'prepared_by'); }
    public function approver(): BelongsTo { return $this->belongsTo(User::class, 'approved_by'); }

    public function label(): string { return "Quarter {$this->quarter}, {$this->year}"; }

    /** @return array{0: CarbonImmutable, 1: CarbonImmutable} */
    public static function range(int $year, int $quarter): array
    {
        $from = CarbonImmutable::create($year, ($quarter - 1) * 3 + 1, 1)->startOfDay();

        return [$from, $from->addMonthsNoOverflow(2)->endOfMonth()];
    }

    /** The approved snapshot of the quarter before, for the trend. */
    public function previous(): ?self
    {
        [$from] = self::range($this->year, $this->quarter);
        $before = $from->subMonthNoOverflow();

        return self::whereNotNull('approved_at')->where('year', $before->year)->where('quarter', $before->quarter)->first();
    }
}
