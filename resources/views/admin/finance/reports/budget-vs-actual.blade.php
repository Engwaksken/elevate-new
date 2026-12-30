@extends('layouts.admin')
@section('title','Budget vs actual | ElevateHer360 Administration')
@section('content')
@php
    $fmt = fn ($n) => number_format((float) $n, 0);
    $burnColour = fn ($b) => $b === null ? '#667085' : ($b > 100 ? '#b42318' : ($b >= 90 ? '#b54708' : '#027a48'));
    $query = request()->query();
@endphp
<style>
.bva td.num,.bva th.num{text-align:right;white-space:nowrap}
.bva tr.act td{font-weight:600;background:#f9fafb}
.bva tr.line td:nth-child(1){padding-left:28px;font-weight:400}
.bva .bar{height:6px;background:#eaecf0;border-radius:4px;overflow:hidden;width:90px;display:inline-block;vertical-align:middle;margin-left:6px}
.bva .bar span{display:block;height:100%}
</style>
<div class="admin-page-header">
    <div><span class="admin-eyebrow">Finance reports</span><h1>Budget vs actual</h1><p>Per activity: what was budgeted, what has been paid, what is waiting for payment or committed, and what is left.</p></div>
    <div class="admin-page-actions">
        <x-export-buttons :formats="[]"><a href="{{ route('admin.finance.reports.budget-vs-actual', $query + ['format' => 'csv']) }}"><i class="fas fa-file-csv" aria-hidden="true"></i> Export CSV</a>
        <a href="{{ route('admin.finance.reports.budget-vs-actual', $query + ['format' => 'pdf']) }}"><i class="fas fa-file-pdf" aria-hidden="true"></i> Export PDF</a></x-export-buttons>
    </div>
</div>
@include('admin.finance.partials.nav')
@include('admin.finance.partials.reports-nav')

<div class="admin-stats-grid compact">
    @foreach([['budget', 'Budget', 'fa-coins'], ['actual', 'Actual (paid)', 'fa-money-bill-wave'], ['pending', 'Approved, unpaid', 'fa-hourglass-half'], ['committed', 'Committed', 'fa-handshake'], ['available', 'Available', 'fa-piggy-bank']] as [$k, $label, $icon])
        <div class="admin-stat" data-no-link><span class="admin-stat-icon"><i class="fas {{ $icon }}" aria-hidden="true"></i></span><div><small>{{ $label }}</small><strong title="{{ $fmt($totals[$k]) }}">{{ \App\Support\FinanceAccess::compact($totals[$k]) }}</strong></div></div>
    @endforeach
    <div class="admin-stat" data-no-link><span class="admin-stat-icon"><i class="fas fa-gauge" aria-hidden="true"></i></span><div><small>Burn rate</small><strong style="color:{{ $burnColour($totals['burn']) }}">{{ $totals['burn'] === null ? '-' : $totals['burn'].'%' }}</strong></div></div>
</div>
@if(count($totals['currencies']) > 1)<div class="alert alert-warning" role="status">Activities use more than one currency ({{ implode(', ', $totals['currencies']) }}). Totals add them together; filter by funding source or project to compare like with like.</div>@endif

<div class="admin-panel">
<form method="GET" class="admin-toolbar">
    <div class="search-box"><i class="fas fa-magnifying-glass" aria-hidden="true"></i><input name="search" value="{{ $filters['search'] ?? '' }}" placeholder="Search activity..." aria-label="Search activity"></div>
    <select name="workplan_id" aria-label="Workplan"><option value="">All workplans</option>@foreach($workplans as $w)<option value="{{ $w->id }}" @selected((int) ($filters['workplan_id'] ?? 0) === $w->id)>{{ $w->title }}</option>@endforeach</select>
    <select name="project_id" aria-label="Project"><option value="">All projects</option>@foreach($projects as $p)<option value="{{ $p->id }}" @selected((int) ($filters['project_id'] ?? 0) === $p->id)>{{ $p->name }}</option>@endforeach</select>
    <select name="funding_source" aria-label="Funding source"><option value="">All funding</option>@foreach($fundingSources as $f)<option @selected(($filters['funding_source'] ?? '') === $f)>{{ $f }}</option>@endforeach</select>
    <label>Paid from <input type="date" name="from" value="{{ $filters['from'] ?? '' }}"></label>
    <label>to <input type="date" name="to" value="{{ $filters['to'] ?? '' }}"></label>
    <button class="btn btn-primary btn-sm">Apply</button><a href="{{ route('admin.finance.reports.budget-vs-actual') }}" class="btn btn-outline btn-sm">Reset</a>
</form>
@if(! empty($filters['from']) || ! empty($filters['to']))<p class="form-hint">Actual counts vouchers paid in the period; committed, pending and available are as of today.</p>@endif

<div class="admin-table-wrap"><table class="admin-table bva">
    <thead><tr><th>Activity / budget line</th><th class="num">Budget</th><th class="num">Actual (paid)</th><th class="num">Approved, unpaid</th><th class="num">Committed</th><th class="num">Variance</th><th>Burn</th><th class="num">Available</th></tr></thead>
    <tbody>
    @forelse($activities as $row)
        <tr class="act">
            <td>{{ $row['activity']->activity_code ? $row['activity']->activity_code.' · ' : '' }}{{ $row['activity']->title }}<small class="admin-cell-hint" style="font-weight:400">{{ $row['activity']->workplan?->title }}{{ $row['activity']->project ? ' · '.$row['activity']->project->name : '' }} · {{ $row['currency'] }}</small></td>
            <td class="num">{{ $fmt($row['budget']) }}</td><td class="num">{{ $fmt($row['actual']) }}</td><td class="num">{{ $fmt($row['pending']) }}</td><td class="num">{{ $fmt($row['committed']) }}</td>
            <td class="num" style="color:{{ $row['variance'] < 0 ? '#b42318' : 'inherit' }}">{{ $fmt($row['variance']) }}</td>
            <td style="white-space:nowrap"><span style="color:{{ $burnColour($row['burn']) }}">{{ $row['burn'] === null ? '-' : $row['burn'].'%' }}</span>@if($row['burn'] !== null)<span class="bar" aria-hidden="true"><span style="width:{{ min(100, $row['burn']) }}%;background:{{ $burnColour($row['burn']) }}"></span></span>@endif</td>
            <td class="num" style="color:{{ $row['available'] < 0 ? '#b42318' : 'inherit' }}">{{ $fmt($row['available']) }}</td>
        </tr>
        @foreach($row['lines'] as $l)
        <tr class="line">
            <td>{{ $l['line']->label() }}</td>
            <td class="num">{{ $fmt($l['budget']) }}</td><td class="num">{{ $fmt($l['actual']) }}</td><td class="num">{{ $fmt($l['pending']) }}</td><td class="num">{{ $fmt($l['committed']) }}</td>
            <td class="num" style="color:{{ $l['variance'] < 0 ? '#b42318' : 'inherit' }}">{{ $fmt($l['variance']) }}</td>
            <td style="color:{{ $burnColour($l['burn']) }}">{{ $l['burn'] === null ? '-' : $l['burn'].'%' }}</td>
            <td class="num" style="color:{{ $l['available'] < 0 ? '#b42318' : 'inherit' }}">{{ $fmt($l['available']) }}</td>
        </tr>
        @endforeach
    @empty
        <tr><td colspan="8"><div class="admin-empty">No activities with budget lines match these filters. Add budget lines under Finance › Budget lines.</div></td></tr>
    @endforelse
    </tbody>
    @if($activities->isNotEmpty())
    <tfoot><tr class="act"><td><strong>Total</strong></td><td class="num">{{ $fmt($totals['budget']) }}</td><td class="num">{{ $fmt($totals['actual']) }}</td><td class="num">{{ $fmt($totals['pending']) }}</td><td class="num">{{ $fmt($totals['committed']) }}</td><td class="num">{{ $fmt($totals['variance']) }}</td><td>{{ $totals['burn'] === null ? '-' : $totals['burn'].'%' }}</td><td class="num">{{ $fmt($totals['available']) }}</td></tr></tfoot>
    @endif
</table></div>
</div>
@endsection
