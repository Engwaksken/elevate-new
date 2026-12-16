<?php

/*
| Uganda statutory deductions used to fill payroll (monthly, resident individuals, UGX).
| Update these when URA or NSSF change their rates; payrolls already sent keep their figures.
*/
return [
    'statutory_currency' => 'UGX',
    // Each band taxes the part of monthly pay above "over" (and below the next band) at "rate" percent.
    'paye_bands' => [
        ['over' => 235000, 'rate' => 10],
        ['over' => 335000, 'rate' => 20],
        ['over' => 410000, 'rate' => 30],
        ['over' => 10000000, 'rate' => 40],
    ],
    'nssf_employee_rate' => 5,
    'nssf_employer_rate' => 10,
];
