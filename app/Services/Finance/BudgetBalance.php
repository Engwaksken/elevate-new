<?php

namespace App\Services\Finance;

use App\Models\BudgetLine;
use Illuminate\Support\Collection;

/**
 * Budget position of budget lines:
 *  - spent: payment vouchers that are approved or paid;
 *  - committed: approved requisitions not yet on a voucher, and purchase
 *    requests from approval onwards whose orders have no voucher yet,
 *    and the unpaid part of authorized staff refunds;
 *  - available: budget - committed - spent.
 */
class BudgetBalance
{
    public const COMMITTED_PR_STATUSES = ['approved', 'sourcing', 'ordered', 'received'];

    /** @return array{budget: float, committed: float, spent: float, available: float} */
    public function line(BudgetLine $line): array
    {
        return $this->lines(collect([$line]))[$line->id];
    }

    /**
     * @param  Collection<int, BudgetLine>  $lines
     * @return array<int, array{budget: float, committed: float, spent: float, available: float}>
     */
    public function lines(Collection $lines): array
    {
        $ids = $lines->pluck('id')->all();
        if ($ids === []) {
            return [];
        }

        $spent = \App\Models\PaymentVoucher::whereIn('budget_line_id', $ids)->whereIn('status', ['approved', 'paid'])
            ->groupBy('budget_line_id')->selectRaw('budget_line_id, sum(amount) as total')->pluck('total', 'budget_line_id');

        $requisitions = \App\Models\FinanceRequisition::whereIn('budget_line_id', $ids)->where('status', 'approved')
            ->whereDoesntHave('vouchers', fn ($v) => $v->where('status', '!=', 'cancelled'))
            ->groupBy('budget_line_id')->selectRaw('budget_line_id, sum(amount) as total')->pluck('total', 'budget_line_id');

        $purchases = \App\Models\PurchaseRequest::whereIn('budget_line_id', $ids)->whereIn('status', self::COMMITTED_PR_STATUSES)
            ->whereDoesntHave('purchaseOrders.vouchers', fn ($v) => $v->where('status', '!=', 'cancelled'))
            ->groupBy('budget_line_id')->selectRaw('budget_line_id, sum(estimated_total) as total')->pluck('total', 'budget_line_id');

        // Refunds the Executive Director authorized, less what is already paid (paid vouchers count as spent).
        $refunds = \App\Models\StaffRefund::whereIn('budget_line_id', $ids)->where('status', 'authorized')
            ->groupBy('budget_line_id')->selectRaw('budget_line_id, sum(amount_requested - paid_amount) as total')->pluck('total', 'budget_line_id');

        $result = [];
        foreach ($lines as $line) {
            $budget = (float) $line->amount;
            $committed = (float) ($requisitions[$line->id] ?? 0) + (float) ($purchases[$line->id] ?? 0) + (float) ($refunds[$line->id] ?? 0);
            $used = (float) ($spent[$line->id] ?? 0);
            $result[$line->id] = ['budget' => $budget, 'committed' => $committed, 'spent' => $used, 'available' => round($budget - $committed - $used, 2)];
        }

        return $result;
    }
}
