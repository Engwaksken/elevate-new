@extends('layouts.admin')
@section('title','Administration report | ElevateHer360 Administration')
@section('content')
@include('admin.administration._nav')
<div class="admin-page-header"><div><span class="admin-eyebrow">Administration</span><h1>Reports and analytics</h1><p>Every administration register at a glance.</p></div><div class="admin-page-actions"><x-export-buttons /></div></div>
<div class="admin-stats-grid compact">
    <x-stat-card label="Needs attention or active" :value="$rows->sum('open')" icon="fa-circle-half-stroke" data-no-link />
    <x-stat-card label="Overdue" :value="$rows->sum('overdue')" icon="fa-triangle-exclamation" :tone="$rows->sum('overdue') ? 'danger' : 'success'" data-no-link />
    <x-stat-card label="Due in 30 days" :value="$rows->sum('soon')" icon="fa-calendar-day" data-no-link />
    <x-stat-card :label="'Spent in '.$year.' (UGX)'" :value="\App\Support\FinanceAccess::compact($rows->sum('spent'))" :title="'UGX '.number_format($rows->sum('spent'), 2)" icon="fa-coins" data-no-link />
</div>
<div class="admin-panel">
<form method="GET" class="admin-toolbar" data-auto-filter><select name="year" aria-label="Year">@foreach(range(now()->year, 2024) as $y)<option @selected($year === $y)>{{ $y }}</option>@endforeach</select><button class="btn btn-primary btn-sm">Apply</button></form>
<div class="admin-table-wrap"><table class="admin-table">
<thead><tr><th>Register</th><th>Entries</th><th>In {{ $year }}</th><th>Open or active</th><th>Overdue</th><th>Due in 30 days</th><th>Spent in {{ $year }} (UGX)</th></tr></thead>
<tbody>@foreach($rows as $r)<tr>
    <td><a href="{{ route('admin.administration.registers.index', $r->key) }}"><strong>{{ $r->label }}</strong></a><small class="admin-cell-hint">{{ $r->section }}</small></td>
    <td>{{ number_format($r->total) }}</td><td>{{ number_format($r->year) }}</td><td>{{ number_format($r->open) }}</td>
    <td>@if($r->overdue)<a href="{{ route('admin.administration.registers.index', [$r->key, 'status' => 'overdue']) }}" style="color:#b42318"><strong>{{ number_format($r->overdue) }}</strong></a>@else 0 @endif</td>
    <td>{{ number_format($r->soon) }}</td><td>{{ $r->spent === null ? '-' : number_format($r->spent) }}</td>
</tr>@endforeach</tbody></table></div>
<p class="form-hint">Spending counts paid utility bills and finished maintenance, repairs and improvements. Equipment repairs and maintenance requests are added in <a href="{{ route('admin.administration.maintenance', ['year' => $year]) }}">Maintenance history</a>. Requests, meetings and the management figures are in <a href="{{ route('admin.operations.index') }}">Operations</a>.</p>
</div>
@endsection
