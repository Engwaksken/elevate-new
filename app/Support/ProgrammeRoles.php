<?php

namespace App\Support;

/**
 * Default access for the programme delivery roles. Used by the seeder and the
 * 2026_12_09 grant migration; both only add missing links, so permissions an
 * administrator added or removed later in Roles & Permissions are respected
 * on existing installs (the migration never removes anything).
 *
 * Programs Lead and Program Manager work across every branch. A Program Officer
 * gets the same day-to-day tools but App\Support\BranchScope limits them to the
 * branches assigned to their account.
 */
final class ProgrammeRoles
{
    public const DESCRIPTIONS = [
        'programs-lead' => 'Leads all programmes across every branch: programmes, projects, branches, cohorts, courses, participants, instructors, workplans and approvals.',
        'program-manager' => 'Manages programme delivery across every branch: cohorts, courses, enrolments, participants, instructor follow-up, workplans and approvals.',
        'program-officer' => 'Runs day-to-day delivery at the branches assigned to them: participants, enrolments, cohorts, instructor activity and workplan activities for those branches only.',
    ];

    private const OFFICER = [
        'programmes.view', 'cohorts.view', 'courses.view',
        'students.view', 'students.edit', 'users.view', 'users.edit',
        'mentors.view',
        'workplans.view', 'workplans.create', 'workplans.edit', 'milestones.manage', 'activities.manage', 'tasks.manage',
        'indicators.view', 'meal.view', 'calendar.manage', 'timetable.manage',
    ];

    private const MANAGER_EXTRA = [
        'cohorts.manage', 'courses.create', 'courses.edit',
        'mentors.manage', 'mentorship.match', 'workplans.approve', 'indicators.manage', 'notifications.send',
        // Organisation-wide reports, executive dashboard and search: not for branch-limited officers.
        'reports.view', 'reports.export',
    ];

    private const LEAD_EXTRA = [
        'programmes.manage', 'courses.delete', 'users.create', 'indicators.verify', 'meal.manage',
    ];

    /** @return array<string, array<int, string>> role slug => permission slugs */
    public static function grants(): array
    {
        $manager = [...self::OFFICER, ...self::MANAGER_EXTRA];

        return [
            'program-officer' => self::OFFICER,
            'program-manager' => $manager,
            'programs-lead' => [...$manager, ...self::LEAD_EXTRA],
        ];
    }
}
