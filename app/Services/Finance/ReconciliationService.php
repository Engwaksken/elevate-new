<?php

namespace App\Services\Finance;

use App\Models\BankReconciliation;
use App\Models\PaymentVoucher;
use Illuminate\Support\Collection;

/**
 * Compares the books with the bank at month end:
 *  book balance  = opening + receipts - bank charges - payments made from the account in the month;
 *  adjusted bank = statement balance + deposits in transit - payments not yet on a statement.
 * The month agrees when the two are equal.
 */
class ReconciliationService
{
    /** Payments that can belong to this reconciliation, each with its current "bank_state". */
    public function payments(BankReconciliation $recon): Collection
    {
        $start = $recon->monthStart();
        $end = $start->copy()->endOfMonth();
        $later = BankReconciliation::where('period', '>', $recon->period)->pluck('id')->all();

        return PaymentVoucher::where('status', 'paid')->where('currency', $recon->currency)->where('paid_at', '<=', $end)
            ->where(fn ($q) => $q
                // This account: paid this month, or earlier and not yet matched to an earlier statement.
                ->where(fn ($w) => $w->where('paid_from_account', $recon->account_name)
                    ->where(fn ($c) => $c->where('paid_at', '>=', $start)->orWhereNull('bank_reconciliation_id')
                        ->orWhereIn('bank_reconciliation_id', [$recon->id, ...$later])))
                // No account recorded yet: offered in the month it was paid.
                ->orWhere(fn ($w) => $w->whereNull('paid_from_account')->where('paid_at', '>=', $start)))
            ->orderBy('paid_at')->orderBy('id')->get()
            ->each(function (PaymentVoucher $v) use ($recon) {
                $matchedTo = $v->bank_reconciliation_id === null ? null : (int) $v->bank_reconciliation_id;
                $v->bank_state = $v->paid_from_account === null ? '' : ($matchedTo === (int) $recon->id ? 'cleared' : 'outstanding');
                // Already matched to a later statement: shown here, changed there.
                $v->bank_locked = $matchedTo !== null && $matchedTo !== (int) $recon->id;
            });
    }

    /** Figures and payment rows; the signed-off copy once completed. */
    public function figures(BankReconciliation $recon): array
    {
        if ($recon->isCompleted() && $recon->snapshot) {
            return $recon->snapshot;
        }

        $mine = $this->payments($recon)->where('bank_state', '!=', '');
        $start = $recon->monthStart();
        $outstanding = $mine->where('bank_state', 'outstanding');
        $row = fn ($v) => [$v->paid_at->format('d M Y'), $v->voucher_number, $v->payee_name, $v->payment_reference ?: '-', (float) $v->amount];

        $paid = round((float) $mine->filter(fn ($v) => $v->paid_at->gte($start))->sum('amount'), 2);
        $unpresented = round((float) $outstanding->sum('amount'), 2);
        $book = round((float) $recon->opening_balance + (float) $recon->receipts - (float) $recon->bank_charges - $paid, 2);
        $bank = round((float) $recon->statement_balance + (float) $recon->deposits_in_transit - $unpresented, 2);

        return [
            'opening' => (float) $recon->opening_balance, 'receipts' => (float) $recon->receipts, 'charges' => (float) $recon->bank_charges, 'paid' => $paid, 'book' => $book,
            'statement' => (float) $recon->statement_balance, 'in_transit' => (float) $recon->deposits_in_transit, 'unpresented' => $unpresented, 'bank' => $bank,
            'difference' => round($bank - $book, 2),
            'cleared_rows' => $mine->where('bank_state', 'cleared')->map($row)->values()->all(),
            'outstanding_rows' => $outstanding->map($row)->values()->all(),
        ];
    }

    /** The figures in the shape the finance report page, PDF and CSV use (see MonthlyReports). */
    public function report(BankReconciliation $recon): array
    {
        $f = $this->figures($recon);
        $list = fn (string $title, array $rows) => [
            'title' => $title, 'columns' => ['Paid on' => false, 'Voucher' => false, 'Payee' => false, 'Reference' => false, 'Amount' => true],
            'rows' => $rows, 'total' => ['Total', '', '', '', round(array_sum(array_column($rows, 4)), 2)], 'note' => null,
        ];
        $statement = fn (string $title, array $rows, array $total) => ['title' => $title, 'columns' => ['Item' => false, 'Amount' => true], 'rows' => $rows, 'total' => $total, 'note' => null];

        return [
            'stats' => ['Book balance' => $f['book'], 'Adjusted bank balance' => $f['bank'], 'Difference' => $f['difference']],
            'sections' => [
                $statement('Balance in the books', [
                    ['Opening balance', $f['opening']], ['Add: receipts', $f['receipts']], ['Less: bank charges', $f['charges']], ['Less: payments made in the month', $f['paid']],
                ], ['Closing book balance', $f['book']]),
                $statement('Balance at the bank', [
                    ['Closing balance on the statement', $f['statement']], ['Add: deposits not yet on the statement', $f['in_transit']], ['Less: payments not yet on the statement', $f['unpresented']],
                ], ['Adjusted bank balance', $f['bank']]),
                $list('Payments on this statement', $f['cleared_rows']),
                $list('Payments not yet on the statement', $f['outstanding_rows']),
            ],
            'note' => ($recon->isCompleted()
                ? 'Signed off by '.($recon->completer?->name ?? '-').' on '.$recon->completed_at?->format('d M Y').'. Prepared by '.($recon->preparer?->name ?? '-').'.'
                : 'Draft: not signed off.').($recon->notes ? ' Notes: '.$recon->notes : ''),
        ];
    }
}
