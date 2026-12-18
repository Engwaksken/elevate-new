<nav class="admin-tab-nav" aria-label="Safeguarding">
@foreach([['admin.safeguarding.dashboard', 'Dashboard', 'fa-gauge-high'], ['admin.safeguarding.cases.index', 'Cases', 'fa-folder-open'], ['admin.safeguarding.report', 'Report a concern', 'fa-plus']] as [$route, $label, $icon])
    @php $on = request()->routeIs($route) || ($route === 'admin.safeguarding.cases.index' && request()->routeIs('admin.safeguarding.cases.*')); @endphp
    <a href="{{ route($route) }}" class="admin-tab-button {{ $on ? 'active' : '' }}" @if($on) aria-current="page" @endif style="text-decoration:none;display:inline-flex;align-items:center;gap:6px"><i class="fas {{ $icon }}" aria-hidden="true"></i> {{ $label }}</a>
@endforeach
</nav>
