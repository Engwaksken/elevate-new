{{-- The staff dashboard's tabs: the person's own role dashboard, then the areas their roles cover. --}}
@php $dashboardTabs = \App\Support\DashboardAreas::for(auth()->user()); @endphp
@if(count($dashboardTabs) > 1)
<nav class="admin-tab-nav" aria-label="Dashboard" style="margin-bottom:18px">
    @foreach($dashboardTabs as $tab)
        @php $current = request()->routeIs($tab['route']); @endphp
        <a href="{{ route($tab['route']) }}" class="admin-tab-button {{ $current ? 'active' : '' }}" @if($current) aria-current="page" @endif style="text-decoration:none;display:inline-flex;align-items:center;gap:6px;white-space:nowrap"><i class="fas {{ $tab['icon'] }}" aria-hidden="true"></i> {{ $tab['label'] }}</a>
    @endforeach
</nav>
@endif
