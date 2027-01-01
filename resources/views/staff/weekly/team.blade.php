@extends('layouts.admin')
@section('title','Weekly reports | ElevateHer360')
@section('content')
@php $states = \App\Http\Controllers\Staff\WeeklyReportController::STATES; $chip = \App\Http\Controllers\Staff\WeeklyReportController::CHIPS; $url = fn ($week = null) => route('staff.weekly.'.$page, $week ? ['week' => $week->toDateString()] : []); $count = $rows->countBy('state'); @endphp
<div class="admin-page-header"><div><span class="admin-eyebrow">People &amp; Performance</span><h1>{{ $page === 'team' ? 'Weekly reports to review' : 'Weekly report status' }}</h1><p>{{ $page === 'team' ? 'Reports from the people you supervise. They are due by the end of Friday.' : 'Who has submitted a weekly report. What people wrote stays between them and their supervisor.' }}</p></div><div class="admin-page-actions"><x-export-buttons :url="route('staff.weekly.'.$page)" :params="['week' => $monday->toDateString()]" /></div></div>
@include('staff.weekly._nav')
<div class="admin-panel"><div class="wr-week"><strong>Week of {{ $monday->format('d M') }} to {{ $monday->copy()->addDays(6)->format('d M Y') }}</strong><div class="pl-actions">
<a class="btn btn-outline btn-sm" href="{{ $url($monday->copy()->subWeek()) }}">Previous week</a>
@unless($monday->isSameDay(\App\Services\WeeklyReportService::monday(null)))<a class="btn btn-outline btn-sm" href="{{ $url() }}">This week</a>@endunless
<a class="btn btn-outline btn-sm" href="{{ $url($monday->copy()->addWeek()) }}">Next week</a></div></div></div>
<div class="admin-stats-grid"><x-stat-card label="Accepted" :value="$count['accepted'] ?? 0" icon="fa-circle-check" tone="success" /><x-stat-card label="Awaiting review" :value="$count['submitted'] ?? 0" icon="fa-hourglass-half" /><x-stat-card label="Overdue" :value="$count['overdue'] ?? 0" icon="fa-triangle-exclamation" :tone="($count['overdue'] ?? 0) ? 'danger' : null" /><x-stat-card label="On leave" :value="$count['leave'] ?? 0" icon="fa-umbrella-beach" /></div>
@if($older->isNotEmpty())<div class="admin-panel"><strong>Earlier weeks waiting for you</strong><ul class="pl-diff">@foreach($older as $r)<li><a href="{{ route('staff.weekly.show', $r) }}" data-record-modal-link>{{ $r->user->name }}: {{ $r->range() }}</a></li>@endforeach</ul></div>@endif
<div class="admin-panel"><div class="admin-table-wrap"><table class="admin-table"><thead><tr><th>Staff member</th><th>Department</th>@if($page === 'status')<th>Supervisor</th>@endif<th>Submitted</th><th>Status</th>@if($page === 'team')<th class="table-actions">Actions</th>@endif</tr></thead><tbody>
@forelse($rows as $row)<tr><td><strong>{{ $row['employee']->user->name }}</strong></td><td>{{ $row['employee']->department?->name ?? '-' }}</td>@if($page === 'status')<td>{{ $row['employee']->supervisor?->name ?? 'Not set' }}</td>@endif
<td>{{ $row['report']?->submitted_at?->format('D d M H:i') ?? '-' }}@if($row['late'])<small class="admin-cell-hint">Late</small>@endif</td><td><span class="status-chip {{ $chip[$row['state']] }}">{{ $states[$row['state']] }}</span></td>
@if($page === 'team')<td class="table-actions">@if($row['report'] && $row['report']->status !== 'draft')<a class="btn btn-outline btn-sm" href="{{ route('staff.weekly.show', $row['report']) }}" data-record-modal-link>{{ $row['report']->status === 'submitted' ? 'Review' : 'Open' }}<span class="sr-only"> {{ $row['employee']->user->name }}</span></a>@else - @endif</td>@endif</tr>
@empty<tr><td colspan="6"><div class="admin-empty">Nobody to show.</div></td></tr>@endforelse</tbody></table></div></div>
@include('partials.record-modal-host', ['view' => $dialog, 'data' => $dialogData, 'listUrl' => $dialog ? $url($monday) : null])
@endsection
