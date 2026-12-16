<?php

namespace App\Services\Payroll;

/** PAYE and NSSF for one month's gross pay, from config/payroll.php. */
class StatutoryDeductions
{
    /** @return array{paye: float, nssf_employee: float, nssf_employer: float} */
    public function for(float $gross): array
    {
        $bands = config('payroll.paye_bands');
        $paye = 0.0;
        foreach ($bands as $i => $band) {
            $top = min($gross, $bands[$i + 1]['over'] ?? $gross);
            $paye += max(0, $top - $band['over']) * $band['rate'] / 100;
        }

        return [
            'paye' => round($paye, 2),
            'nssf_employee' => round($gross * config('payroll.nssf_employee_rate') / 100, 2),
            'nssf_employer' => round($gross * config('payroll.nssf_employer_rate') / 100, 2),
        ];
    }
}
