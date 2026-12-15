<?php

namespace App\Services\HR;

use App\Models\Employee;
use App\Models\User;
use App\Support\EmployeeNumber;
use App\Support\RoleJobTitles;
use Illuminate\Database\UniqueConstraintViolationException;

/**
 * Every staff account is an employee: this creates the directory record
 * (with an automatic employee number) the first time it is needed, and
 * places the person in a department when one is chosen on their account.
 */
class EmployeeProvisioner
{
    /**
     * @param  bool  $setDepartment  true when the caller chose a department (null = no department)
     */
    public function ensureFor(User $user, ?int $departmentId = null, bool $setDepartment = false): ?Employee
    {
        if (! $user->isStaff()) {
            return Employee::where('user_id', $user->id)->first();
        }

        $employee = Employee::where('user_id', $user->id)->first() ?? $this->create($user, $departmentId);

        if ($setDepartment && (int) $employee->department_id !== (int) $departmentId) {
            $employee->update(['department_id' => $departmentId]);
        }
        RoleJobTitles::fillBlank($employee);

        return $employee;
    }

    /** Staff accounts that have no employee record yet. */
    public function missingStaffQuery()
    {
        return User::where('user_type', 'staff')->whereDoesntHave('employee');
    }

    /** Create records for every staff account without one; returns how many were added. */
    public function syncAllStaff(): int
    {
        $count = 0;
        $this->missingStaffQuery()->orderBy('id')->each(function (User $user) use (&$count) {
            RoleJobTitles::fillBlank($this->create($user, null));
            $count++;
        });

        return $count;
    }

    /** Give every staff employee without a job title the one their role suggests; returns how many were filled. */
    public function fillBlankJobTitles(): int
    {
        $count = 0;
        Employee::whereNull('position_id')->whereHas('user', fn ($q) => $q->where('user_type', 'staff'))
            ->with('user')->orderBy('id')
            ->each(function (Employee $employee) use (&$count) {
                $count += RoleJobTitles::fillBlank($employee) ? 1 : 0;
            });

        return $count;
    }

    private function create(User $user, ?int $departmentId): Employee
    {
        // Two people added at the same moment could pick the same number: retry with the next one.
        for ($attempt = 1; ; $attempt++) {
            try {
                return Employee::create([
                    'user_id' => $user->id,
                    'employee_number' => EmployeeNumber::next(),
                    'department_id' => $departmentId,
                    'status' => 'active',
                ]);
            } catch (UniqueConstraintViolationException $e) {
                if ($existing = Employee::where('user_id', $user->id)->first()) {
                    return $existing;
                }
                if ($attempt >= 3) {
                    throw $e;
                }
            }
        }
    }
}
