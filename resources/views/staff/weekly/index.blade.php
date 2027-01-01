@extends('layouts.admin')
@section('title','My weekly report | ElevateHer360')
@section('content')
@php
    $states = \App\Http\Controllers\Staff\WeeklyReportController::STATES;
    $chips = \App\Http\Controllers\Staff\WeeklyReportController::CHIPS;
    $thisWeek = $current['monday'];
    $open = fn ($monday) => route('staff.weekly.index', ['week' => $monday->toDateString()]);
    $toFix = ($stats['returned'] ?? 0) + ($stats['overdue'] ?? 0);
    $toFixHint = collect([($stats['returned'] ?? 0) ? $stats['returned'].' returned' : null, ($stats['overdue'] ?? 0) ? $stats['overdue'].' overdue' : null])->filter()->join(', ');
    $waiting = $stats['submitted'] ?? 0;
    $accepted = $stats['accepted'] ?? 0;
    $writable = ! $current['report'] || $current['report']->isEditable();
@endphp
<div class="admin-page-header"><div><span class="admin-eyebrow">People &amp; Performance</span><h1>My weekly report</h1><p>Your week's tasks are listed for you. Plan the hours and deliverables at the start of the week, add what was achieved, and submit by the end of Friday.</p></div>
<div class="admin-page-actions"><a class="btn btn-primary" href="{{ $open($thisWeek) }}" data-record-modal-link><i class="fas {{ $writable ? 'fa-pen' : 'fa-eye' }}" aria-hidden="true"></i> {{ $writable ? "Write this week's report" : "View this week's report" }}</a></div></div>
@include('staff.weekly._nav', ['page' => 'index'])
<div class="admin-stats-grid">
    <x-stat-card data-no-link label="This week" :value="$states[$current['state']]" icon="fa-calendar-week" :hint="$writable ? 'Due '.\App\Models\WeeklyReport::friday($thisWeek)->format('l d M') : 'Sent '.$current['report']->submitted_at?->format('l d M')" :tone="['accepted' => 'success', 'submitted' => 'info', 'returned' => 'warning', 'overdue' => 'danger'][$current['state']] ?? null" />
    <x-stat-card data-no-link label="To send or fix" :value="$toFix" icon="fa-triangle-exclamation" :hint="$toFixHint ?: 'Nothing to fix'" :tone="$toFix ? 'warning' : null" />
    <x-stat-card data-no-link label="Awaiting review" :value="$waiting" icon="fa-hourglass-half" :hint="$waiting ? 'With your supervisor' : 'Nothing waiting'" :tone="$waiting ? 'info' : null" />
    <x-stat-card data-no-link label="Accepted" :value="$accepted" icon="fa-circle-check" :hint="$accepted ? 'Counted in your KPIs' : 'None yet'" :tone="$accepted ? 'success' : null" />
    <x-stat-card data-no-link label="Sent on time" :value="$sent ? round($onTime / $sent * 100).'%' : '-'" icon="fa-clock" :hint="$sent ? $onTime.' of '.$sent.' '.\Illuminate\Support\Str::plural('report', $sent) : 'No reports sent yet'" />
</div>
<div class="admin-panel">
<div class="wr-week" style="margin-bottom:12px"><h2 style="margin:0">My weeks</h2>
<form method="GET" action="{{ route('staff.weekly.index') }}" class="wr-week"><div class="form-group" style="margin:0"><label for="wr-week">Open another week</label><input id="wr-week" type="date" name="week" required max="{{ today()->addWeeks(5)->toDateString() }}" title="Choose any day of the week"></div><button class="btn btn-outline">Open</button></form></div>
<div class="admin-table-wrap"><table class="admin-table"><thead><tr><th>Week</th><th>Activities</th><th>Submitted</th><th>Status</th><th class="table-actions">Actions</th></tr></thead><tbody>
@foreach($weeks as $week)
@php $report = $week['report']; $editable = ! $report || $report->isEditable(); $range = $week['monday']->format('d M').' to '.$week['monday']->copy()->addDays(6)->format('d M Y'); @endphp
<tr><td><strong>{{ $range }}</strong>@if($week['monday']->isSameDay($thisWeek))<small class="admin-cell-hint">This week</small>@elseif($week['monday']->isFuture())<small class="admin-cell-hint">Plan ahead</small>@endif</td>
<td>{{ $report?->items_count ?: '-' }}</td>
<td>{{ $report?->submitted_at?->format('D d M H:i') ?? '-' }}@if($week['late'])<small class="admin-cell-hint">Late</small>@endif</td>
<td><span class="status-chip {{ $chips[$week['state']] }}">{{ $states[$week['state']] }}</span>@if($report?->status === 'returned' && $report->review_comment)<small class="admin-cell-hint">{{ $report->review_comment }}</small>@endif</td>
<td class="table-actions"><div class="action-group"><a class="btn btn-outline btn-sm" href="{{ $open($week['monday']) }}" data-record-modal-link>{{ $editable ? ($week['monday']->isFuture() ? 'Plan' : 'Write') : 'View' }}<span class="sr-only"> {{ $range }}</span></a>@if(! $editable)<a class="btn btn-outline btn-sm" href="{{ route('staff.weekly.pdf', $report) }}">Export PDF</a>@endif</div></td></tr>
@endforeach
</tbody></table></div>
<div class="admin-pagination">{{ $weeks->links() }}</div>
</div>
@include('partials.record-modal-host', ['view' => $dialog, 'data' => $dialogData, 'listUrl' => $dialog ? route('staff.weekly.index') : null])
@endsection
