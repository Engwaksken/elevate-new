<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * One month's payroll. HR: draft -> submitted. Finance: returned (back to HR) or
 * accepted (a payment voucher is prepared); paid when that voucher is paid.
 */
class PayrollRun extends Model
{
    public const STATUS_LABELS = ['draft' => 'Draft', 'returned' => 'Returned to HR', 'submitted' => 'With finance', 'accepted' => 'On a voucher', 'paid' => 'Paid'];

    protected $fillable = ['reference', 'period', 'currency', 'status', 'notes', 'finance_notes', 'prepared_by', 'submitted_at', 'reviewed_by', 'reviewed_at'];

    protected $attributes = ['status' => 'draft', 'currency' => 'UGX'];

    protected $casts = ['submitted_at' => 'datetime', 'reviewed_at' => 'datetime'];

    public function items(): HasMany { return $this->hasMany(PayrollItem::class)->orderBy('employee_name'); }
    public function vouchers(): HasMany { return $this->hasMany(PaymentVoucher::class); }
    public function preparer(): BelongsTo { return $this->belongsTo(User::class, 'prepared_by'); }
    public function reviewer(): BelongsTo { return $this->belongsTo(User::class, 'reviewed_by'); }

    public function isEditable(): bool { return in_array($this->status, ['draft', 'returned'], true); }
    public function monthStart(): Carbon { return Carbon::createFromFormat('!Y-m', $this->period); }
    public function periodLabel(): string { return $this->monthStart()->format('F Y'); }

    /** @return array<string, float> totals; cost = gross pay + employer NSSF, the full amount to fund */
    public function totals(): array
    {
        $sum = fn (string $column) => round((float) $this->items->sum($column), 2);
        $gross = round($sum('basic_salary') + $sum('allowances'), 2);

        return [
            'gross' => $gross, 'paye' => $sum('paye'), 'nssf_employee' => $sum('nssf_employee'), 'nssf_employer' => $sum('nssf_employer'),
            'other_deductions' => $sum('other_deductions'), 'net' => $sum('net_pay'), 'cost' => round($gross + $sum('nssf_employer'), 2),
        ];
    }
}
