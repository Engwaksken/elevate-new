@extends('layouts.admin')
@section('title', 'Leave Calendar | ElevateHer360')
@section('content')
@php
    $dayText = fn (float $n) => rtrim(rtrim(number_format($n, 1), '0'), '.').' '.($n == 1.0 ? 'day' : 'days');
    $dates = fn (array $e) => $e['start']->isSameDay($e['end']) ? $e['start']->format('d M Y') : $e['start']->format($e['start']->isSameYear($e['end']) ? 'd M' : 'd M Y').' to '.$e['end']->format('d M Y');
    $monthUrl = fn ($month) => route('hr.leave-calendar', array_merge(request()->except(['month', 'export', 'export_columns']), ['month' => $month->format('Y-m')]));
@endphp
@include('calendar.partials.styles')
<style>
    .schedule-day.today{box-shadow:inset 0 0 0 2px #800000}
    .leave-holiday{display:block;margin-top:4px;font-size:.78rem;color:#555}
    .leave-meta{display:block;font-size:.78rem;color:#555}
    .leave-meta b{font-weight:inherit;white-space:nowrap}
</style>
<div class="admin-page-header"><div><span class="admin-eyebrow">Schedule</span><h1>Leave Calendar</h1><p>Staff with approved leave. Weekends and public holidays are not counted as leave days.</p></div>
<div class="admin-page-actions"><x-export-buttons /><a class="btn btn-outline" href="{{ route('hr.leave.index') }}"><i class="fas fa-umbrella-beach"></i> My Leave</a></div></div>
<div class="admin-stats-grid compact">
    <x-stat-card label="Staff on leave" :value="$stats['people']" icon="fa-user-clock" :hint="'In '.$start->format('F Y')" data-no-link />
    <x-stat-card label="Approved requests" :value="$stats['periods']" icon="fa-circle-check" data-no-link />
    <x-stat-card label="Working days away" :value="$stats['days']" icon="fa-calendar-minus" :hint="$stats['busiest'] ? 'Up to '.$stats['busiest'].' away on one day' : null" data-no-link />
    <x-stat-card label="Public holidays" :value="$stats['holidays']" icon="fa-flag" data-no-link />
</div>
<div class="admin-panel"><form method="GET" action="{{ route('hr.leave-calendar') }}" class="schedule-toolbar" data-auto-filter>
<a class="cal-step" href="{{ $monthUrl($start->subMonth()) }}" title="Previous month" aria-label="Previous month"><i class="fas fa-chevron-left" aria-hidden="true"></i></a>
<input type="month" name="month" value="{{ $start->format('Y-m') }}" aria-label="Month">
<select name="department_id" aria-label="Department"><option value="">All departments</option>@foreach($departments as $department)<option value="{{ $department->id }}" @selected((int) request('department_id') === $department->id)>{{ $department->name }}</option>@endforeach</select>
<input type="hidden" name="view" value="{{ $activeView }}">
<a class="cal-step" href="{{ $monthUrl($start->addMonth()) }}" title="Next month" aria-label="Next month"><i class="fas fa-chevron-right" aria-hidden="true"></i></a>
<button class="btn btn-primary btn-sm">Show</button>
</form></div>
<div class="calendar-view-tabs" role="tablist" aria-label="Leave calendar views">
    <button type="button" class="calendar-view-tab" id="calendarViewTab" role="tab" aria-controls="calendarViewPanel" aria-selected="{{ $activeView === 'calendar' ? 'true' : 'false' }}" tabindex="{{ $activeView === 'calendar' ? '0' : '-1' }}" data-calendar-tab="calendar">Calendar</button>
    <button type="button" class="calendar-view-tab" id="agendaViewTab" role="tab" aria-controls="agendaViewPanel" aria-selected="{{ $activeView === 'agenda' ? 'true' : 'false' }}" tabindex="{{ $activeView === 'agenda' ? '0' : '-1' }}" data-calendar-tab="agenda">Leave list ({{ $entries->count() }})</button>
</div>
<section id="calendarViewPanel" role="tabpanel" aria-labelledby="calendarViewTab" data-calendar-panel="calendar" @if($activeView !== 'calendar') hidden @endif>
<h2>{{ $start->format('F Y') }}</h2>
<div class="schedule-scroll"><div class="schedule-grid">
@foreach(['Mon','Tue','Wed','Thu','Fri','Sat','Sun'] as $day)<div class="schedule-weekday">{{ $day }}</div>@endforeach
@for($date = $gridStart; $date->lte($gridEnd); $date = $date->addDay())
<div class="schedule-day {{ $date->month !== $start->month ? 'outside' : '' }} {{ $date->isToday() ? 'today' : '' }}"><strong>{{ $date->day }}</strong>
@if(isset($holidays[$date->toDateString()]))<span class="leave-holiday"><i class="fas fa-flag" aria-hidden="true"></i> {{ $holidays[$date->toDateString()] }}</span>@endif
@foreach($days[$date->toDateString()] ?? [] as $entry)
<div class="schedule-item" title="{{ $entry['name'] }}: {{ $dates($entry) }}, {{ $dayText($entry['days']) }}"><strong>{{ $entry['name'] }}</strong><span class="leave-meta">{{ $entry['type'] }} · <b>{{ $dayText($entry['days']) }}</b></span></div>
@endforeach</div>@endfor
</div></div>
</section>
<section id="agendaViewPanel" role="tabpanel" aria-labelledby="agendaViewTab" data-calendar-panel="agenda" @if($activeView !== 'agenda') hidden @endif>
<div class="admin-panel"><div class="admin-table-wrap"><table class="admin-table">
<thead><tr><th>Name</th><th>Department</th><th>Leave</th><th>Dates</th><th>Leave days</th></tr></thead><tbody>
@forelse($entries as $entry)<tr><td><strong>{{ $entry['name'] }}</strong></td><td>{{ $entry['department'] ?: '-' }}</td><td>{{ $entry['type'] }}</td><td>{{ $dates($entry) }}</td><td>{{ $dayText($entry['days']) }}</td></tr>
@empty<tr><td colspan="5"><div class="admin-empty">No approved leave in {{ $start->format('F Y') }}.</div></td></tr>@endforelse
</tbody></table></div></div>
</section>
@endsection

@include('calendar.partials.view-tabs-script')
