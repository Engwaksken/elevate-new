<?php

namespace App\Services\Finance;

use Illuminate\Support\Facades\DB;

/** Yearly running numbers: REQ-2026-0001 for requisitions, PV-2026-0001 for vouchers. */
class FinanceNumbers
{
    public function requisition(): string
    {
        return $this->next('finance_requisitions', 'requisition_number', 'REQ');
    }

    public function voucher(): string
    {
        return $this->next('payment_vouchers', 'voucher_number', 'PV');
    }

    public function conceptNote(): string
    {
        return $this->next('concept_notes', 'reference_number', 'CN');
    }

    public function acknowledgement(): string
    {
        return $this->next('payment_acknowledgements', 'reference_number', 'ACK');
    }

    public function payroll(): string
    {
        return $this->next('payroll_runs', 'reference', 'PAY');
    }

    public function contract(): string
    {
        return $this->next('procurement_contracts', 'contract_number', 'CON');
    }

    public function refund(): string
    {
        return $this->next('staff_refunds', 'reference', 'RF');
    }

    private function next(string $table, string $column, string $prefix): string
    {
        $stem = $prefix.'-'.now()->format('Y').'-';
        $highest = DB::table($table)->where($column, 'like', $stem.'%')->pluck($column)
            ->map(fn ($n) => (int) substr((string) $n, strlen($stem)))->max() ?? 0;

        return $stem.str_pad((string) ($highest + 1), 4, '0', STR_PAD_LEFT);
    }
}
