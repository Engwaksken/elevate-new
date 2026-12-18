<?php

namespace App\Support;

use App\Models\Employee;
use App\Models\Position;
use App\Models\User;

/**
 * Fills a blank job title from the person's role. Roles are access, job titles
 * are posts, so each staff role maps to the post it usually means ("HR" -> "HR
 * Officer"). Roles that are not posts (administrator, viewer, participant
 * roles) are not used. With several roles, the first in this list wins
 * (most senior first). A title HR has deactivated is not given out again.
 */
class RoleJobTitles
{
    public const MAP = [
        'executive-director' => 'Executive Director',
        'programs-lead' => 'Programs Lead',
        'operations-lead' => 'Operations Lead',
        'meal-lead' => 'MEAL Lead',
        'communications-lead' => 'Communications Lead',
        'program-manager' => 'Program Manager',
        'accountant' => 'Accountant',
        'finance' => 'Finance Officer',
        'hr' => 'HR Officer',
        'procurement-officer' => 'Procurement Officer',
        'program-officer' => 'Program Officer',
        'me-officer' => 'M&E Officer',
        'operations-officer' => 'Operations Officer',
        'mentorship-coordinator' => 'Mentorship Coordinator',
        'placement-officer' => 'Jobs & Placement Officer',
        'career-coach' => 'Career Coach',
        'instructor' => 'Trainer',
        'library-administrator' => 'Library Administrator',
        'asset-stores-officer' => 'Assets & Stores Officer',
        'it-lead' => 'IT Officer',
        'it-assistant' => 'IT Assistant',
        'safeguarding-officer' => 'Safeguarding Officer',
        'office-assistant' => 'Office Assistant',
    ];

    /** The job title a user's roles suggest, if any. */
    public static function titleFor(User $user): ?string
    {
        $slugs = $user->roles()->pluck('slug')->all();
        foreach (self::MAP as $slug => $title) {
            if (in_array($slug, $slugs, true)) {
                return $title;
            }
        }

        return null;
    }

    /** The position for that title: an existing one (any case) or a new active one. Null if none or deactivated. */
    public static function positionFor(User $user, ?int $departmentId = null): ?Position
    {
        if (! $user->isStaff() || ! ($title = self::titleFor($user))) {
            return null;
        }
        $position = Position::whereRaw('LOWER(title) = ?', [mb_strtolower($title)])->first()
            ?? Position::create(['title' => $title, 'department_id' => $departmentId, 'is_active' => true]);

        return $position->is_active ? $position : null;
    }

    /** Give the employee their role's job title when they have none. Returns true when one was set. */
    public static function fillBlank(Employee $employee): bool
    {
        if ($employee->position_id || ! $employee->user) {
            return false;
        }
        if ($position = self::positionFor($employee->user, $employee->department_id)) {
            $employee->update(['position_id' => $position->id]);

            return true;
        }

        return false;
    }
}
