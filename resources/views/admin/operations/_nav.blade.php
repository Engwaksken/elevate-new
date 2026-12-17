{{-- Levels of the operations dashboard, each shown only to people who may open it. --}}
@php
    $opsUser = auth()->user();
    $opsManages = \App\Support\OperationsAccess::manages($opsUser);
    $opsBoardOnly = \App\Support\OperationsAccess::boardOnly($opsUser);
    $opsTabs = array_filter([
        'admin.operations.index' => $opsBoardOnly ? null : ['Daily', 'fa-list-check'],
        'admin.operations.management' => $opsManages ? ['Management', 'fa-chart-line'] : null,
        'admin.operations.board' => \App\Support\OperationsAccess::seesBoard($opsUser) ? ['Board', 'fa-landmark'] : null,
        'admin.operations.calendar' => $opsBoardOnly ? null : ['Calendar', 'fa-calendar-days'],
        'admin.operations.records.index' => $opsBoardOnly ? null : [$opsManages ? 'All records' : 'My records', 'fa-folder-open'],
    ]);
@endphp
@if($opsManages || $opsBoardOnly)@include('admin.dashboard._tabs')@endif
@if(count($opsTabs) > 1)
<nav class="admin-tab-nav" aria-label="Operations">
    @foreach($opsTabs as $route => [$label, $icon])
        @php $current = request()->routeIs($route) || ($route === 'admin.operations.records.index' && request()->routeIs('admin.operations.records.*')); @endphp
        <a href="{{ route($route) }}" class="admin-tab-button {{ $current ? 'active' : '' }}" @if($current) aria-current="page" @endif style="text-decoration:none;display:inline-flex;align-items:center;gap:6px;white-space:nowrap"><i class="fas {{ $icon }}" aria-hidden="true"></i> {{ $label }}</a>
    @endforeach
</nav>
@endif
