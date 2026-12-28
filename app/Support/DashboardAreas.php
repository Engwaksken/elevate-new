<?php

namespace App\Support;

use App\Models\User;
use App\Services\Dashboard\StaffWorkspaceService;

/**
 * The tabs of the one staff dashboard. Everyone starts on their own role's dashboard; the
 * detailed areas beside it depend on the person's roles and on what they may open.
 */
final class DashboardAreas
{
    /** key => [route, label, icon, any of these permissions, role workspaces that get the tab] */
    private const AREAS = [
        'operations' => ['admin.operations.index', 'Operations', 'fa-gears', ['operations.board'], ['admin', 'operations']],
        'administration' => ['admin.administration.dashboard', 'Administration', 'fa-building', ['reports.view', 'finance.view', 'hr.view', 'procurement.view'], ['admin', 'operations']],
        'procurement' => ['admin.procurement.dashboard', 'Procurement', 'fa-cart-shopping', ['procurement.view'], ['admin', 'procurement', 'finance', 'operations']],
        'hr' => ['admin.hr.dashboard', 'Human Resources', 'fa-people-roof', ['hr.view'], ['admin', 'hr', 'operations']],
        'projects' => ['admin.projects.dashboard', 'Projects', 'fa-diagram-project', ['programmes.view'], ['admin', 'programmes', 'programmeOfficer', 'meal', 'operations']],
        'meal' => ['admin.meal.dashboard', 'MEAL', 'fa-bullseye', ['meal.view'], ['admin', 'programmes', 'programmeOfficer', 'meal']],
        'learning' => ['admin.learning.dashboard', 'Learning', 'fa-chart-pie', \App\Http\Controllers\Admin\LearningDashboardController::PERMISSIONS, ['admin', 'programmes', 'programmeOfficer', 'meal']],
        'compliance' => ['admin.compliance.dashboard', 'Compliance & Risks', 'fa-shield-halved', ['reports.view', 'finance.view', 'hr.view', 'procurement.view'], ['admin', 'operations']],
        'assets' => ['admin.assets.dashboard', 'Assets', 'fa-laptop', ['assets.view'], ['admin', 'operations', 'assets']],
        'executive' => ['admin.executive-dashboard', 'Executive Dashboard', 'fa-building-columns', ['reports.view', 'planning.manage'], ['admin', 'programmes', 'meal', 'operations']],
    ];

    /** key => [route, label, icon, who opens it]: dashboards made for one role rather than a permission. */
    private const ROLE_AREAS = [
        'communications' => ['admin.communications.dashboard', 'Communications', 'fa-bullhorn', [RoleDashboards::class, 'communications']],
        'placement' => ['admin.placement.dashboard', 'Jobs & Placement', 'fa-briefcase', [RoleDashboards::class, 'placement']],
        'safeguarding' => ['admin.safeguarding.dashboard', 'Safeguarding', 'fa-shield-heart', [self::class, 'safeguarding']],
        'office' => ['admin.office-care.index', 'Office care', 'fa-broom', [self::class, 'officeCare']],
    ];

    /** @return list<array{route:string,label:string,icon:string}> */
    public static function for(User $user): array
    {
        $workspaces = app(StaffWorkspaceService::class)->keysFor($user);
        $tabs = [['route' => 'admin.dashboard', 'label' => 'My dashboard', 'icon' => 'fa-gauge-high']];
        foreach (self::AREAS as [$route, $label, $icon, $permissions, $roles]) {
            // Roles made in the system have no workspace of their own: their permissions decide.
            if ((! $workspaces || array_intersect($roles, $workspaces)) && $user->hasAnyPermission($permissions)) {
                $tabs[] = compact('route', 'label', 'icon');
            }
        }
        foreach (self::ROLE_AREAS as [$route, $label, $icon, $opens]) {
            if ($opens($user)) {
                $tabs[] = compact('route', 'label', 'icon');
            }
        }

        return $tabs;
    }

    public static function safeguarding(User $user): bool
    {
        return SafeguardingAccess::ready() && SafeguardingAccess::handles($user);
    }

    public static function officeCare(User $user): bool
    {
        return OfficeCareAccess::ready() && OfficeCareAccess::views($user);
    }

    /** Pages that keep "Dashboard" selected in the sidebar. */
    public static function routes(): array
    {
        return ['admin.dashboard', 'admin.risks.*', 'admin.administration.*', 'admin.communications.*', 'admin.placement.*', 'admin.office-care.*', ...array_values(array_diff(array_column(self::AREAS, 0), ['admin.hr.dashboard', 'admin.operations.index']))];
    }
}
