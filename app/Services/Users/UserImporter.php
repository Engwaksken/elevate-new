<?php

namespace App\Services\Users;

use App\Http\Controllers\Admin\UserController;
use App\Models\Branch;
use App\Models\Department;
use App\Models\Role;
use App\Models\User;
use App\Support\PersonalDetails;
use App\Support\SpreadsheetImport;

/**
 * Checks a bulk user upload. The controller creates the accounts the same way as
 * the single "Add user" form (temporary password emailed, employee record for staff).
 */
class UserImporter extends SpreadsheetImport
{
    public const TYPES = ['staff', 'participant', 'mentor', 'employer'];

    public const STATUSES = ['active', 'inactive', 'suspended', 'pending'];

    public static function columns(): array
    {
        return [
            'name' => [true, 'Jane Namubiru', 'Full name'],
            'email' => [true, 'jane@example.org', 'Must not already have an account'],
            'phone' => [false, '+256700000000', ''],
            'gender' => [false, 'Female', 'Female, Male, Other or Prefer not to say'],
            'pwd' => [false, 'No', 'Person with disability: Yes or No; No if blank'],
            'impairment' => [false, '', 'Needed when pwd is Yes, separated by ; (visual, hearing, physical, intellectual, psychosocial, speech, multiple, other)'],
            'impairment_other' => [false, '', 'Needed when impairment includes other'],
            'user_type' => [false, 'staff', 'staff, participant, mentor or employer; staff if blank'],
            'roles' => [false, 'M&E Officer', 'Role names, separated by ;'],
            'department' => [false, 'Programmes', 'Staff only: department name or code'],
            'branches' => [false, 'Kampala', 'Branch names or codes, separated by ; (participants: one)'],
            'status' => [false, 'active', 'active, inactive, suspended or pending; active if blank'],
        ];
    }

    /**
     * @param  array<int, int>|null  $ownBranches  branch ids a branch-limited officer may use (null = no limit)
     * @return array{records: array<int, array<string, mixed>>, errors: array<int, string>}
     */
    public function check(array $rows, ?array $ownBranches = null): array
    {
        [$headers, $rows, $errors] = $this->prepare($rows, 'user');
        if ($errors) {
            return ['records' => [], 'errors' => $errors];
        }

        $roles = Role::get(['id', 'name', 'slug']);
        $departments = Department::where('is_active', true)->get(['id', 'name', 'code']);
        $branches = Branch::get(['id', 'name', 'code']);
        $existingEmails = User::pluck('email')->map(fn ($e) => mb_strtolower($e))->flip();
        $seen = [];
        $records = [];

        $find = fn ($collection, string $ref) => $collection->first(fn ($m) => mb_strtolower($m->name) === mb_strtolower($ref)
            || (isset($m->slug) && mb_strtolower($m->slug) === mb_strtolower($ref))
            || (isset($m->code) && $m->code && mb_strtolower($m->code) === mb_strtolower($ref)));

        foreach ($rows as $index => $row) {
            $line = $index + 2;
            $value = $this->reader($headers, $row);
            $problems = [];

            $name = $value('name');
            $email = mb_strtolower((string) $value('email'));
            if (! $name) {
                $problems[] = 'name is required';
            } elseif (mb_strlen($name) > 190) {
                $problems[] = 'name is longer than 190 characters';
            }
            if ($email === '') {
                $problems[] = 'email is required';
            } elseif (! filter_var($email, FILTER_VALIDATE_EMAIL)) {
                $problems[] = "email \"{$email}\" is not valid";
            } elseif (isset($existingEmails[$email])) {
                $problems[] = "{$email} already has an account";
            } elseif (isset($seen[$email])) {
                $problems[] = "{$email} appears twice in the file";
            }
            $seen[$email] = true;

            $phone = $value('phone');
            if ($phone !== null && mb_strlen($phone) > 30) {
                $problems[] = 'phone is longer than 30 characters';
            }

            $details = $this->details($value, $problems);

            $type = mb_strtolower((string) $value('user_type')) ?: ($ownBranches === null ? 'staff' : 'participant');
            if (! in_array($type, self::TYPES, true)) {
                $problems[] = "user_type \"{$type}\" should be one of ".implode(', ', self::TYPES);
            } elseif ($ownBranches !== null && $type !== 'participant') {
                $problems[] = 'you can only add participant accounts';
            }

            $status = mb_strtolower((string) $value('status')) ?: 'active';
            if (! in_array($status, self::STATUSES, true)) {
                $problems[] = "status \"{$status}\" should be one of ".implode(', ', self::STATUSES);
            }

            $roleIds = [];
            foreach ($this->list($value('roles')) as $ref) {
                $role = $find($roles, $ref);
                if (! $role) {
                    $problems[] = "unknown role \"{$ref}\"";

                    continue;
                }
                $partnerRole = in_array($role->slug, UserController::PARTICIPANT_ROLE_SLUGS, true);
                if ($type === 'staff' && $partnerRole) {
                    $problems[] = "\"{$role->name}\" is a participant/partner role and cannot be given to staff";
                } elseif ($type !== 'staff' && ! $partnerRole) {
                    $problems[] = "\"{$role->name}\" is a staff role and cannot be given to a {$type}";
                } else {
                    $roleIds[] = $role->id;
                }
            }

            $departmentId = null;
            if ($ref = $value('department')) {
                $department = $find($departments, $ref);
                if ($type !== 'staff') {
                    $problems[] = 'only staff can have a department';
                } elseif (! $department) {
                    $problems[] = "unknown or inactive department \"{$ref}\"";
                } elseif ($ownBranches === null) {
                    $departmentId = $department->id;
                }
            }

            $branchIds = [];
            foreach ($this->list($value('branches')) as $ref) {
                $branch = $find($branches, $ref);
                if (! $branch) {
                    $problems[] = "unknown branch \"{$ref}\"";
                } elseif ($ownBranches !== null && ! in_array($branch->id, $ownBranches, true)) {
                    $problems[] = "branch \"{$branch->name}\" is not one of yours";
                } else {
                    $branchIds[] = $branch->id;
                }
            }
            $branchIds = array_values(array_unique($branchIds));
            if ($type === 'participant' && count($branchIds) > 1) {
                $problems[] = 'a participant can be placed in one branch only';
            }
            if ($ownBranches !== null && $branchIds === []) {
                $problems[] = 'choose one of your branches';
            }

            if ($problems) {
                $errors[] = $this->rowError($line, $problems);

                continue;
            }

            $records[] = [
                'name' => $name, 'email' => $email, 'phone' => $phone, 'user_type' => $type, 'status' => $status,
                'roles' => array_values(array_unique($roleIds)), 'department_id' => $departmentId, 'branches' => $branchIds,
                'details' => $details,
            ];
        }

        return ['records' => $errors ? [] : $records, 'errors' => $errors];
    }

    /** Gender, PWD status and impairments for one row; adds to $problems when something is wrong. */
    private function details(\Closure $value, array &$problems): array
    {
        $details = [];
        if ($raw = $value('gender')) {
            $gender = $this->option($raw, PersonalDetails::GENDERS);
            $gender ? $details['gender'] = $gender : $problems[] = "gender \"{$raw}\" should be one of ".implode(', ', PersonalDetails::GENDERS);
        }

        $pwd = mb_strtolower((string) $value('pwd'));
        if (! in_array($pwd, ['', 'yes', 'y', '1', 'true', 'no', 'n', '0', 'false'], true)) {
            $problems[] = 'pwd should be Yes or No';
        }

        $types = [];
        foreach ($this->list($value('impairment')) as $ref) {
            $type = $this->option($ref, PersonalDetails::IMPAIRMENTS);
            $type ? $types[] = $type : $problems[] = "unknown impairment \"{$ref}\" (use ".implode(', ', array_keys(PersonalDetails::IMPAIRMENTS)).')';
        }

        if (! in_array($pwd, ['yes', 'y', '1', 'true'], true)) {
            if ($types) {
                $problems[] = 'impairment is filled in but pwd is not Yes';
            }

            return $details;
        }

        $other = $value('impairment_other');
        if ($value('impairment') === null) {
            $problems[] = 'impairment is required when pwd is Yes';
        }
        if (in_array('other', $types, true) && ! $other) {
            $problems[] = 'impairment_other is required when impairment includes other';
        }

        return $details + [
            'is_pwd' => true,
            'disability_types' => array_values(array_unique($types)),
            'disability_other' => in_array('other', $types, true) ? mb_substr((string) $other, 0, 255) : null,
        ];
    }

    /** Match a cell to an option by its key or label. */
    private function option(string $raw, array $options): ?string
    {
        $raw = mb_strtolower($raw);
        foreach ($options as $key => $label) {
            if (in_array($raw, [$key, str_replace('_', ' ', $key), mb_strtolower($label)], true)) {
                return $key;
            }
        }

        return null;
    }
}
