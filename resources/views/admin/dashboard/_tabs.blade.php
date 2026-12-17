{{-- The staff dashboard's tabs: the person's own role dashboard, then the areas their roles cover. --}}
@php $dashboardTabs = \App\Support\DashboardAreas::for(auth()->user()); @endphp
@if(count($dashboardTabs) > 1)
<nav class="admin-tab-nav" aria-label="Dashboard">
    @foreach($dashboardTabs as $tab)
        @php $current = request()->routeIs($tab['route']) || ($tab['route'] === 'admin.compliance.dashboard' && request()->routeIs('admin.risks.*')) || ($tab['route'] === 'admin.administration.dashboard' && request()->routeIs('admin.meetings.*', 'admin.administration.*', 'admin.rooms.*')) || ($tab['route'] === 'admin.assets.dashboard' && request()->routeIs('admin.assets.*', 'admin.stock.*')) || ($tab['route'] === 'admin.operations.index' && request()->routeIs('admin.operations.*')); @endphp
        <a href="{{ route($tab['route']) }}" class="admin-tab-button {{ $current ? 'active' : '' }}" @if($current) aria-current="page" @endif style="text-decoration:none;display:inline-flex;align-items:center;gap:6px;white-space:nowrap"><i class="fas {{ $tab['icon'] }}" aria-hidden="true"></i> {{ $tab['label'] }}</a>
    @endforeach
</nav>
@endif
