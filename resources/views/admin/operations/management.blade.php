@extends('layouts.admin')
@section('title','Operations management | ElevateHer360 Administration')
@section('content')
@include('admin.operations._nav')
<div class="admin-page-header"><div><span class="admin-eyebrow">Operations</span><h1>Management dashboard</h1><p>{{ $label }}{{ $branch ? ' · '.$branch->name : '' }}{{ $department ? ' · '.$department->name : '' }}. Worked out from live records on {{ $refreshed->format('d M Y, H:i') }}, not yet approved.</p></div>
    <div class="admin-page-actions"><x-export-buttons :formats="[]"><a href="{{ request()->fullUrlWithQuery(['export' => 'pdf']) }}"><i class="fas fa-file-pdf" aria-hidden="true"></i> Management pack (PDF)</a></x-export-buttons></div></div>
<section class="admin-panel executive-section">
<form method="GET" class="admin-toolbar" data-auto-filter>
    <select name="period" aria-label="Period"><option value="month">Month</option><option value="quarter" @selected($period === 'quarter')>Quarter</option></select>
    <input type="month" name="month" value="{{ $month }}" max="{{ now()->format('Y-m') }}" aria-label="Month, or any month of the quarter">
    <select name="branch" aria-label="Branch"><option value="">All branches</option>@foreach($branches as $b)<option value="{{ $b->id }}" @selected($branch?->id === $b->id)>{{ $b->name }}</option>@endforeach</select>
    <select name="department" aria-label="Department"><option value="">All departments</option>@foreach($departments as $d)<option value="{{ $d->id }}" @selected($department?->id === $d->id)>{{ $d->name }}</option>@endforeach</select>
    <button class="btn btn-primary btn-sm">Apply</button><a href="{{ route('admin.operations.management') }}" class="btn btn-outline btn-sm">Reset</a>
</form>
@include('admin.operations._metrics', ['filtered' => $branch || $department])
<p class="form-hint">Targets are the proposed ones from the requirements document until the module leads approve them. "No data" means there is nothing to measure yet; it is not a zero.</p>
</section>
<section class="admin-panel executive-section">
<div class="admin-panel-head"><div><h2>Branch comparison</h2><p>All operations records, now.</p></div></div>
<div class="admin-table-wrap"><table class="admin-table"><thead><tr><th>Branch</th><th>Records</th><th>Open</th><th>Overdue</th><th>Awaiting check</th></tr></thead><tbody>
@forelse($compare as $c)<tr><td>@if($c['id'])<a href="{{ route('admin.operations.records.index', ['branch' => $c['id']]) }}">{{ $c['name'] }}</a>@else{{ $c['name'] }}@endif</td><td>{{ $c['total'] }}</td><td>{{ $c['open'] }}</td><td>{{ $c['overdue'] }}</td><td>{{ $c['check'] }}</td></tr>
@empty<tr><td colspan="5"><div class="admin-empty">No operations records yet.</div></td></tr>@endforelse
</tbody></table></div></section>
<section class="admin-panel executive-section">
<div class="admin-panel-head"><div><h2>Overdue, oldest first</h2></div></div>
<div class="admin-table-wrap"><table class="admin-table"><thead><tr><th>Record</th><th>Owner</th><th>Branch</th><th>Due</th></tr></thead><tbody>
@forelse($overdue as $r)<tr><td><a href="{{ route('admin.operations.records.show', $r) }}"><strong>{{ $r->title }}</strong></a><small class="admin-cell-hint">{{ $r->reference }}</small></td><td>{{ $r->owner?->name ?? 'Not assigned' }}</td><td>{{ $r->branch?->name ?? 'Whole organisation' }}</td><td>{{ $r->due_date->format('d M Y') }}</td></tr>
@empty<tr><td colspan="4"><div class="admin-empty">Nothing is overdue.</div></td></tr>@endforelse
</tbody></table></div></section>
@endsection
