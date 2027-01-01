@if($errors->any())<div class="alert alert-danger" role="alert">@foreach(array_unique($errors->all()) as $e)<div>{{ $e }}</div>@endforeach</div>@endif
@php $me = auth()->user(); $imports = \App\Support\AttendanceAccess::imports($me); $manages = \App\Support\AttendanceAccess::manages($me); @endphp
@if($imports)
<nav class="admin-tab-nav" aria-label="Attendance">
    @foreach([['summary', 'Summary', 'fa-chart-pie', true, ['summary']], ['weekly', 'Weekly attendance', 'fa-calendar-week', true, ['weekly']], ['index', 'Reports', 'fa-clipboard-list', true, ['index', 'reports.*', 'person']], ['imports', 'Clock files', 'fa-file-csv', true, ['imports', 'imports.*']], ['numbers', 'Match staff', 'fa-id-badge', true, ['numbers']], ['corrections', 'Corrections', 'fa-pen-to-square', $manages, ['corrections']], ['settings', 'Settings', 'fa-sliders', $manages, ['settings']]] as [$route, $label, $icon, $show, $active])
        @continue(! $show)
        @php $on = request()->routeIs(array_map(fn ($a) => 'admin.hr.attendance.'.$a, $active)); @endphp
        <a href="{{ route('admin.hr.attendance.'.$route) }}" class="admin-tab-button {{ $on ? 'active' : '' }}" @if($on) aria-current="page" @endif style="text-decoration:none;display:inline-flex;align-items:center;gap:6px"><i class="fas {{ $icon }}" aria-hidden="true"></i> {{ $label }}</a>
    @endforeach
</nav>
@endif
