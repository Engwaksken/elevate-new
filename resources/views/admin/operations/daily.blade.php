@extends('layouts.admin')
@section('title','Operations | ElevateHer360 Administration')
@section('content')
@include('admin.operations._nav')
<div class="admin-page-header"><div><span class="admin-eyebrow">Operations</span><h1>Daily operations</h1><p>Your open work, what is due and what is waiting for you. Updated {{ now()->format('d M Y, H:i') }}.</p></div>
    <div class="admin-page-actions">@include('admin.operations.records._buttons')</div></div>
<div class="admin-stats-grid compact">
    <x-stat-card label="My open work" :value="$stats['open']" icon="fa-list-check" />
    <x-stat-card label="Due today" :value="$stats['today']" icon="fa-calendar-day" :tone="$stats['today'] ? 'warning' : null" />
    <x-stat-card label="Overdue" :value="$stats['overdue']" icon="fa-triangle-exclamation" :tone="$stats['overdue'] ? 'danger' : 'success'" />
    <x-stat-card label="Waiting for my decision" :value="$stats['decide']" icon="fa-stamp" :tone="$stats['decide'] ? 'warning' : 'success'" />
    <x-stat-card label="Completed today" :value="$stats['done']" icon="fa-circle-check" />
</div>
<section class="admin-panel">
<div class="admin-panel-head"><div><h2>Action queue</h2><p>Overdue, due in the next 7 days, your own requests and anything waiting for you.</p></div></div>
<div class="admin-table-wrap"><table class="admin-table">
<thead><tr><th>Record</th><th>Type</th><th>Assigned to</th><th>Due</th><th>Status</th></tr></thead><tbody>
@forelse($queue as $row)
<tr><td><a href="{{ $row['url'] }}"><strong>{{ $row['title'] }}</strong></a><small class="admin-cell-hint">{{ $row['ref'] }}</small></td><td>{{ $row['type'] }}</td><td>{{ $row['who'] }}</td>
<td style="white-space:nowrap">{{ $row['due']->isToday() ? 'Today' : ($row['due']->isTomorrow() ? 'Tomorrow' : ($row['due']->isYesterday() ? 'Yesterday' : $row['due']->format('d M Y'))) }}</td><td>@include('admin.operations.records._status', ['label' => $row['status']])</td></tr>
@empty
<tr><td colspan="5"><div class="admin-empty">Nothing is waiting.</div></td></tr>
@endforelse
</tbody></table></div></section>
@include('admin.operations.records._new')
@endsection
