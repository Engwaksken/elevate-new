{{-- HR operations sub-navigation shared by all HR admin pages. --}}
@php
    $hrNav = [
        ['admin.hr.dashboard', 'Overview', 'fa-gauge', ['admin.hr.dashboard']],
        ['admin.hr.employees.index', 'Employee Directory', 'fa-id-badge', ['admin.hr.employees.*']],
        ['staff.org-chart', 'Org Chart', 'fa-sitemap', ['staff.org-chart']],
        ['admin.hr.recruitment.index', 'Recruitment', 'fa-user-plus', ['admin.hr.recruitment.*']],
        ['admin.hr.policies.index', 'Policies', 'fa-scale-balanced', ['admin.hr.policies.*']],
        ['admin.hr.compliance.index', 'Documents & Compliance', 'fa-folder-open', ['admin.hr.compliance.*']],
        ['admin.hr.leave.index', 'Leave', 'fa-calendar-minus', ['admin.hr.leave.*']],
        ['admin.hr.leave-settings.index', 'Leave Settings', 'fa-sliders', ['admin.hr.leave-settings.*'], true],
        ['admin.greetings.index', 'Birthday & Holiday Messages', 'fa-cake-candles', ['admin.greetings.*'], true],
        ['admin.hr.appraisals.index', 'Appraisals', 'fa-clipboard-check', ['admin.hr.appraisals.*']],
        ['admin.payroll.index', 'Payroll', 'fa-money-check-dollar', ['admin.payroll.*']],
        ['admin.hr.exits.index', 'Exits', 'fa-door-open', ['admin.hr.exits.*']],
    ];
    $hrNavFull = auth()->user()?->hasAnyPermission(['hr.view', 'hr.manage']) || \App\Support\LeaveApprovalAccess::isHr(auth()->user());
@endphp
<nav class="admin-tab-nav hr-subnav" aria-label="HR operations">
    @foreach($hrNav as $navItem)
        @php([$route, $label, $icon, $active] = $navItem)
        {{-- Leads with directory access only (employees.view / employees.manage) see just the directory. --}}
        @continue(! $hrNavFull && ! in_array($route, ['admin.hr.employees.index', 'staff.org-chart'], true))
        @continue($route === 'admin.payroll.index' && ! \App\Support\PayrollAccess::canPrepare(auth()->user()))
        @if(Route::has($route) && (empty($navItem[4]) || \App\Support\LeaveApprovalAccess::isHr(auth()->user())))
            <a href="{{ route($route) }}" class="admin-tab-button {{ request()->routeIs(...$active) ? 'active' : '' }}" @if(request()->routeIs(...$active)) aria-current="page" @endif style="text-decoration:none;display:inline-flex;align-items:center;gap:6px;white-space:nowrap">
                <i class="fas {{ $icon }}" aria-hidden="true"></i> {{ $label }}
            </a>
        @endif
    @endforeach
</nav>
