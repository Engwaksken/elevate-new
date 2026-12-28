<?php

namespace App\Support;

use App\Http\Controllers\Admin\UserController;
use Illuminate\Support\Collection;

/**
 * Groups the long role list by area so the user form is easy to scan. Areas and the
 * roles in them are listed A to Z.
 * Roles not listed here (for example custom ones) appear under "Other".
 */
final class RoleGroups
{
    public const STAFF_GROUPS = [
        'Leadership & administration' => ['super-administrator', 'administrator', 'executive-director', 'board-chair', 'board-member', 'viewer'],
        'Programmes & learning' => ['programs-lead', 'program-manager', 'pm-team-lead', 'program-officer', 'instructor', 'mentorship-coordinator', 'career-coach', 'placement-officer', 'library-administrator'],
        'Monitoring & evaluation' => ['meal-lead', 'me-officer'],
        'Operations, HR & finance' => ['operations-lead', 'operations-officer', 'hr', 'finance', 'accountant', 'procurement-officer', 'asset-stores-officer', 'office-assistant', 'consultant'],
        'Safeguarding' => ['safeguarding-officer'],
        'Communications & IT' => ['communications-lead', 'it-lead'],
    ];

    public const PARTNER_GROUP = 'Participants & partners';

    /** Short hints shown under roles that have no description of their own. */
    public const HINTS = [
        'super-administrator' => 'Full access to everything',
        'administrator' => 'Full access to everything',
        'executive-director' => 'Organisation-wide overview and approvals',
        'board-chair' => 'Approves the Executive Director\'s KPIs, which only they can see',
        'board-member' => 'Reads the approved quarterly operations snapshots',
        'viewer' => 'Read-only access to every area',
        'programs-lead' => 'Runs all programmes and branches',
        'program-manager' => 'Manages programmes across branches',
        'pm-team-lead' => 'Follows the organizational work plan; supervision and KPIs stay with each supervisor',
        'program-officer' => 'Works with participants at assigned branches',
        'instructor' => 'Teaches assigned courses',
        'meal-lead' => 'Owns indicators, results and reports',
        'me-officer' => 'Collects and verifies results',
        'operations-lead' => 'Oversees operations, assets and procurement',
        'hr' => 'Employees, leave, appraisals and recruitment',
        'finance' => 'Approves purchases and budgets',
        'accountant' => 'Budget lines, requisition review and vouchers',
        'procurement-officer' => 'Raises and processes purchases',
        'asset-stores-officer' => 'Manages assets and stores',
        'it-lead' => 'Works the IT support queue and sees the audit logs',
        'communications-lead' => 'Events, website content and stories cleared for public use',
        'safeguarding-officer' => 'Receives and follows up safeguarding concerns; nobody else sees them',
        'office-assistant' => 'Daily cleaning checklist, rooms to set up and office supplies',
        'student' => 'Learner on a course',
        'alumni' => 'Graduate of a programme',
        'job-seeker' => 'Uses the job board',
        'mentor' => 'Mentors participants',
        'employer' => 'Posts jobs for participants',
    ];

    /**
     * @param  Collection<int, \App\Models\Role>  $roles
     * @return array<string, array{audience: string, roles: Collection}>  audience is "staff" or "partner"
     */
    public static function group(Collection $roles): array
    {
        $roles = $roles->sortBy('name', SORT_NATURAL | SORT_FLAG_CASE)->values();
        $groups = [];
        $placed = [];

        foreach (collect(self::STAFF_GROUPS)->sortKeys() as $label => $slugs) {
            $members = $roles->whereIn('slug', $slugs)->values();
            if ($members->isNotEmpty()) {
                $groups[$label] = ['audience' => 'staff', 'roles' => $members];
                array_push($placed, ...$slugs);
            }
        }

        $partnerSlugs = UserController::PARTICIPANT_ROLE_SLUGS;
        $other = $roles->reject(fn ($role) => in_array($role->slug, [...$placed, ...$partnerSlugs], true))->values();
        if ($other->isNotEmpty()) {
            $groups['Other'] = ['audience' => 'staff', 'roles' => $other];
        }

        $partners = $roles->filter(fn ($role) => in_array($role->slug, $partnerSlugs, true))->values();
        if ($partners->isNotEmpty()) {
            $groups[self::PARTNER_GROUP] = ['audience' => 'partner', 'roles' => $partners];
        }

        return $groups;
    }

    public static function hint($role): ?string
    {
        return filled($role->description) ? (string) $role->description : (self::HINTS[$role->slug] ?? null);
    }
}
