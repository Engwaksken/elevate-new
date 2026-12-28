@php
    $planTabs = [
        'admin.planning.strategy' => ['admin.planning.strategy.index', 'Strategic Plan', 'fa-compass', true],
        'admin.planning.workplans' => ['admin.planning.workplans.index', 'Work Plans', 'fa-list-check', \App\Support\PlanningAccess::opensWorkplans(auth()->user())],
        'admin.planning.actions' => ['admin.planning.actions.index', 'Action Tracker', 'fa-clipboard-list', ! \App\Support\OperationsAccess::boardOnly(auth()->user())],
        'admin.planning.funding' => ['admin.planning.funding.index', 'Fundraising', 'fa-seedling', \App\Support\FundingAccess::opens(auth()->user())],
        'admin.planning.income' => ['admin.planning.income.index', 'Income', 'fa-coins', \App\Support\FundingAccess::sees(auth()->user())],
        'admin.planning.changes' => ['admin.planning.changes.index', 'Plan Changes', 'fa-code-compare', \App\Support\PlanningAccess::opensWorkplans(auth()->user())],
    ];
@endphp
<nav class="admin-tab-nav" aria-label="Planning">
    @foreach($planTabs as $group => [$route, $label, $icon, $open])
        @continue(! $open)
        @php $current = request()->routeIs($group.'.*'); @endphp
        <a href="{{ route($route) }}" class="admin-tab-button {{ $current ? 'active' : '' }}" @if($current) aria-current="page" @endif style="text-decoration:none;display:inline-flex;align-items:center;gap:6px;white-space:nowrap"><i class="fas {{ $icon }}" aria-hidden="true"></i> {{ $label }}</a>
    @endforeach
</nav>
@include('admin.planning._style')
<style>.eh-admin-content>.admin-panel{margin-bottom:18px}</style>
