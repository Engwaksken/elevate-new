@extends('layouts.admin')
@section('title','Operations calendar | ElevateHer360 Administration')
@section('content')
@include('admin.operations._nav')
<div class="admin-page-header"><div><span class="admin-eyebrow">Operations</span><h1>Operations calendar</h1><p>Everything due in the next {{ $days }} days that you may see, and what is already late.</p></div></div>
<div class="admin-stats-grid compact">
    <x-stat-card label="Items due" :value="$stats['total']" icon="fa-list-check" :hint="'Next '.$days.' days and late items'" data-no-link />
    <x-stat-card label="Overdue" :value="$stats['overdue']" icon="fa-triangle-exclamation" :tone="$stats['overdue'] ? 'danger' : 'success'" data-no-link />
    <x-stat-card label="Due in 7 days" :value="$stats['week']" icon="fa-calendar-day" data-no-link />
    <x-stat-card label="Areas involved" :value="$stats['modules']" icon="fa-layer-group" data-no-link />
</div>
<section class="admin-panel">
<form method="GET" class="admin-toolbar" data-auto-filter>
    <select name="days" aria-label="Period">@foreach([30, 60, 90] as $d)<option value="{{ $d }}" @selected($days === $d)>Next {{ $d }} days</option>@endforeach</select>
    <select name="module" aria-label="Module"><option value="">All modules</option>@foreach(\App\Services\Operations\OperationsCalendarService::MODULES as $name)<option value="{{ $name }}" @selected($module === $name)>{{ $name }} ({{ $modules[$name] ?? 0 }})</option>@endforeach</select>
    <button class="btn btn-primary btn-sm">Apply</button><a href="{{ route('admin.operations.calendar') }}" class="btn btn-outline btn-sm">Reset</a>
</form>
<div class="admin-table-wrap"><table class="admin-table"><thead><tr><th>Date</th><th>What</th><th>Module</th><th>Responsible</th></tr></thead><tbody>
@forelse($entries as $e)
<tr><td style="white-space:nowrap">{{ $e['date']->format('D d M Y') }}@if($e['overdue'])<small class="admin-cell-hint" style="color:#b42318;font-weight:700">Overdue</small>@endif</td><td><a href="{{ $e['url'] }}">{{ $e['title'] }}</a></td><td>{{ $e['module'] }}</td><td>{{ $e['person'] ?? '-' }}</td></tr>
@empty
<tr><td colspan="4"><div class="admin-empty">Nothing is due.</div></td></tr>
@endforelse
</tbody></table></div></section>
@endsection
