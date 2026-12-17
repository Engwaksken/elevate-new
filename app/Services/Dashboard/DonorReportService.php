<?php

namespace App\Services\Dashboard;

use App\Models\Activity;
use App\Models\Asset;
use App\Models\BudgetLine;
use App\Models\FundingSource;
use App\Models\PaymentVoucher;
use App\Services\Finance\BudgetBalance;
use Illuminate\Support\Collection;

/**
 * What each donor (funding source) pays for: activities, assets and money. A budget line without
 * its own funding source belongs to its activity's. Currencies are never added together.
 */
final class DonorReportService
{
    public const NO_DONOR = 'No donor recorded';

    public function __construct(private BudgetBalance $balance) {}

    /** @return Collection<int, array> one row per donor, alphabetical, records without a donor last */
    public function rows(int $year): Collection
    {
        $activities = Activity::get(['id', 'funding_source', 'status', 'end_date'])->keyBy('id');
        $lines = BudgetLine::get(['id', 'activity_id', 'amount', 'currency', 'funding_source']);
        $positions = $this->balance->lines($lines);
        $paid = fn () => PaymentVoucher::whereNotNull('budget_line_id')->where('status', 'paid')->groupBy('budget_line_id')->selectRaw('budget_line_id, sum(amount) as total');
        $paidAll = $paid()->pluck('total', 'budget_line_id');
        $paidYear = $paid()->whereYear('paid_at', $year)->pluck('total', 'budget_line_id');
        $assets = Asset::whereNotIn('status', OperationsDashboardService::ASSETS_GONE)->get(['id', 'funding_source'])->groupBy(fn ($a) => $this->name($a->funding_source));

        $lineDonor = fn ($line) => $this->name($line->funding_source ?: $activities[$line->activity_id]?->funding_source);
        $byDonor = $lines->groupBy($lineDonor);

        // An activity counts for its own donor and for every donor paying one of its budget lines.
        $work = [];
        foreach ($byDonor as $donor => $group) {
            foreach ($group as $line) {
                $work[$donor][$line->activity_id] = true;
            }
        }
        $withLines = $lines->pluck('activity_id')->flip();
        foreach ($activities as $activity) {
            if (filled($activity->funding_source) || ! $withLines->has($activity->id)) {
                $work[$this->name($activity->funding_source)][$activity->id] = true;
            }
        }

        $known = FundingSource::where('is_active', true)->pluck('code', 'name');
        $donors = $known->keys()->merge(array_keys($work))->merge($byDonor->keys())->merge($assets->keys())->unique();

        return $donors->map(function ($donor) use ($known, $work, $activities, $byDonor, $positions, $paidAll, $paidYear, $assets) {
            $mine = $activities->only(array_keys($work[$donor] ?? []))->where('status', '!=', 'cancelled');
            $group = $byDonor[$donor] ?? collect();

            return [
                'donor' => $donor, 'code' => $known[$donor] ?? null,
                'activities' => $mine->count(),
                'completed' => $mine->where('status', 'completed')->count(),
                'late' => $mine->filter(fn ($a) => $a->status !== 'completed' && $a->end_date?->lt(today()))->count(),
                'assets' => ($assets[$donor] ?? collect())->count(),
                // The finance report filters on the line's own funding source, so it only matches when every line has one.
                'report' => $donor !== self::NO_DONOR && $group->isNotEmpty() && $group->every(fn ($l) => filled($l->funding_source)),
                'money' => $group->groupBy('currency')->sortKeys()->map(function ($rows) use ($positions, $paidAll, $paidYear) {
                    $sum = fn ($from) => round((float) $rows->sum(fn ($l) => (float) ($from[$l->id] ?? 0)), 2);
                    $budget = round((float) $rows->sum(fn ($l) => (float) $l->amount), 2);
                    $spent = $sum($paidAll);
                    $available = round((float) $rows->sum(fn ($l) => $positions[$l->id]['available']), 2);

                    return ['budget' => $budget, 'paid' => $spent, 'year' => $sum($paidYear), 'committed' => round($budget - $spent - $available, 2),
                        'available' => $available, 'used' => $budget > 0 ? round($spent / $budget * 100, 1) : null];
                })->all(),
            ];
        })->sortBy(fn ($r) => [$r['donor'] === self::NO_DONOR ? 1 : 0, mb_strtolower($r['donor'])])->values()
            ->reject(fn ($r) => $r['donor'] === self::NO_DONOR && ! $r['activities'] && ! $r['assets'] && ! $r['money'])->values();
    }

    /** Years that have payments, newest first, always with this year. */
    public function years(): array
    {
        $first = PaymentVoucher::where('status', 'paid')->min('paid_at');

        return range(now()->year, min(now()->year, $first ? (int) substr((string) $first, 0, 4) : now()->year));
    }

    /** The same table for App\Support\ReportFile; money only for people who may see finance. */
    public function export(Collection $rows, int $year, bool $money): array
    {
        $base = ['Donor' => false, 'Code' => false, 'Activities' => true, 'Completed' => true, 'Late' => true, 'Assets' => true];
        $columns = $base + ($money ? ['Currency' => false, 'Budget' => true, 'Paid to date' => true, "Paid in {$year}" => true, 'Committed' => true, 'Available' => true, 'Used %' => true] : []);
        $out = [];
        foreach ($rows as $r) {
            $first = [$r['donor'], (string) $r['code'], $r['activities'], $r['completed'], $r['late'], $r['assets']];
            if (! $money) {
                $out[] = $first;
                continue;
            }
            foreach ($r['money'] ?: ['' => null] as $currency => $m) {
                $out[] = [...$first, $currency, ...($m ? [$m['budget'], $m['paid'], $m['year'], $m['committed'], $m['available'], $m['used'] ?? ''] : array_fill(0, 6, ''))];
                $first = [$r['donor'], (string) $r['code'], '', '', '', ''];
            }
        }

        return ['stats' => ['Donors' => $rows->where('donor', '!=', self::NO_DONOR)->count()],
            'sections' => [['title' => 'Donors', 'note' => null, 'columns' => $columns, 'rows' => $out, 'total' => null]],
            'note' => 'Committed is approved spending not yet paid. An activity with several donors is counted for each of them.'];
    }

    private function name(?string $source): string
    {
        return blank($source) ? self::NO_DONOR : trim($source);
    }
}
