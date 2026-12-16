<?php

namespace App\Models;

use App\Services\Payroll\StatutoryDeductions;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** One employee's pay for the month. Net pay (and PAYE/NSSF when automatic) is worked out on save. */
class PayrollItem extends Model
{
    protected $fillable = ['payroll_run_id', 'employee_id', 'employee_name', 'employee_number', 'job_title', 'basic_salary', 'allowances', 'statutory_auto', 'paye', 'nssf_employee', 'nssf_employer', 'other_deductions', 'net_pay', 'notes'];

    protected $attributes = ['basic_salary' => 0, 'allowances' => 0, 'statutory_auto' => true, 'paye' => 0, 'nssf_employee' => 0, 'nssf_employer' => 0, 'other_deductions' => 0];

    protected $casts = ['basic_salary' => 'decimal:2', 'allowances' => 'decimal:2', 'statutory_auto' => 'boolean', 'paye' => 'decimal:2', 'nssf_employee' => 'decimal:2', 'nssf_employer' => 'decimal:2', 'other_deductions' => 'decimal:2', 'net_pay' => 'decimal:2'];

    protected static function booted(): void
    {
        static::saving(function (PayrollItem $item) {
            if ($item->statutory_auto) {
                $item->fill(app(StatutoryDeductions::class)->for($item->gross()));
            }
            $item->net_pay = round($item->gross() - (float) $item->paye - (float) $item->nssf_employee - (float) $item->other_deductions, 2);
        });
    }

    public function run(): BelongsTo { return $this->belongsTo(PayrollRun::class, 'payroll_run_id'); }
    public function employee(): BelongsTo { return $this->belongsTo(Employee::class); }

    public function gross(): float { return round((float) $this->basic_salary + (float) $this->allowances, 2); }
}
