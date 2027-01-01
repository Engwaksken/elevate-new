@extends('layouts.admin')
@section('title','My Attendance | ElevateHer360')
@section('content')
<div class="admin-page-header"><div><span class="admin-eyebrow">Self-service</span><h1>My Attendance</h1><p>From the clocking device. Days stay provisional until HR verifies the report.</p></div>
@if($employee)<div class="admin-page-actions"><x-export-buttons /><button type="button" class="btn btn-primary" data-modal-open="ask-correction">Ask for a correction</button></div>@endif</div>
@if($errors->any())<div class="alert alert-danger" role="alert">@foreach($errors->all() as $e)<div>{{ $e }}</div>@endforeach</div>@endif
@if(! $employee)
<div class="admin-panel"><div class="admin-empty">You have no staff record yet, so there is no attendance to show. Ask HR.</div></div>
@else
@php $rate = $summary['scheduled_days'] ? round($summary['attended_days'] / $summary['scheduled_days'] * 100) : null; $average = $summary['attended_days'] ? intdiv($summary['worked_minutes'], $summary['attended_days']) : 0; $extra = collect($days)->where('status', 'attended')->sum(fn ($d) => max(0, \App\Services\Attendance\AttendanceCalculator::balance($d['worked'], $d['required'] ?? 0))); $clock = fn (int $m) => sprintf('%d:%02d', intdiv($m, 60), $m % 60); @endphp
<div class="admin-stats-grid">
    <x-stat-card label="Attended" :value="$summary['attended_days'].' of '.$summary['scheduled_days']" icon="fa-calendar-check" :hint="$rate === null ? 'No working days yet' : $rate.'% of working days'" />
    <x-stat-card label="Hours" :value="$clock($summary['worked_minutes'])" icon="fa-clock" :hint="$extra ? $clock($extra).' above the daily hours' : ($average ? 'About '.$clock($average).' a day' : 'In '.$month->format('F'))" />
    <x-stat-card label="Late arrivals" :value="$summary['late_days']" icon="fa-person-running" :hint="$summary['early_days'].' early '.($summary['early_days'] === 1 ? 'departure' : 'departures')" :tone="$summary['late_days'] ? 'warning' : null" />
    <x-stat-card label="Absent" :value="$summary['absent_days']" icon="fa-user-xmark" hint="Days missed or too short" :tone="$summary['absent_days'] ? 'danger' : null" />
    <x-stat-card label="To be resolved" :value="$summary['unresolved_days']" icon="fa-circle-question" :hint="$summary['missing_punches'] ? $summary['missing_punches'].' with a missing clock time' : ($summary['unresolved_days'] ? 'Ask for a correction' : 'Nothing to fix')" :tone="$summary['unresolved_days'] ? 'warning' : null" />
    <x-stat-card label="Leave and other approved days" :value="$summary['approved_days']" icon="fa-umbrella-beach" :hint="'In '.$month->format('F')" />
</div>
@if($messages->isNotEmpty())
<section class="admin-panel" id="messages" style="margin-bottom:16px"><div class="admin-panel-head"><div><h2>Messages from HR</h2></div></div>
@foreach($messages as $m)<details @if($loop->first && ! $m->withdrawn_at) open @endif style="margin-bottom:10px"><summary><strong>{{ $m->report->period() }}</strong>{{ $m->withdrawn_at ? ' (withdrawn)' : '' }}</summary><p style="white-space:pre-line">{{ $m->body }}</p></details>@endforeach
</section>
@endif
<div class="admin-panel" style="margin-bottom:16px"><form method="GET" class="admin-toolbar" data-auto-filter><input type="month" name="month" value="{{ $month->format('Y-m') }}" max="{{ now()->format('Y-m') }}" aria-label="Month"><button class="btn btn-primary btn-sm">Show</button></form>
@include('admin.hr.attendance._days', ['actions' => false])</div>
<section class="admin-panel" style="margin-bottom:16px"><div class="admin-panel-head"><div><h2>Verified results</h2></div></div><div class="admin-table-wrap"><table class="admin-table"><thead><tr><th>Period</th><th>Scheduled</th><th>Attended</th><th>Attendance</th><th>Result</th></tr></thead><tbody>
@forelse($history as $l)<tr><td>{{ $l->report->period() }}</td><td>{{ $l->scheduled_days }}</td><td>{{ $l->attended_days }}</td><td>{{ $l->result() }}</td><td>{{ \App\Models\AttendanceReportLine::OUTCOMES[$l->outcome] }}</td></tr>@empty<tr><td colspan="5"><div class="admin-empty">No verified results yet.</div></td></tr>@endforelse
</tbody></table></div></section>
@if($corrections->isNotEmpty())<section class="admin-panel"><div class="admin-panel-head"><div><h2>My correction requests</h2></div></div><div class="admin-table-wrap"><table class="admin-table"><thead><tr><th>Day</th><th>Reason</th><th>Status</th></tr></thead><tbody>
@foreach($corrections as $c)<tr><td>{{ $c->date->format('D d M Y') }}</td><td>{{ $c->reason }}</td><td><span class="status-chip {{ ['accepted' => 'approved', 'declined' => 'rejected'][$c->status] ?? 'pending' }}">{{ ucfirst($c->status) }}</span>@if($c->decision_note)<small class="admin-cell-hint">{{ $c->decision_note }}</small>@endif</td></tr>@endforeach
</tbody></table></div></section>@endif
<div class="eh-modal" id="ask-correction" aria-hidden="true" @if($errors->any()) data-modal-autoopen @endif><div class="eh-modal-dialog"><div class="eh-modal-header"><div><h2>Ask for a correction</h2><p>HR decides and you get an answer here.</p></div><button type="button" class="eh-modal-close" data-modal-close aria-label="Close"><i class="fas fa-xmark" aria-hidden="true"></i></button></div>
<form method="POST" action="{{ route('staff.attendance.corrections.store') }}">@csrf<div class="eh-modal-body"><div class="modal-grid">
    <div class="form-group"><label for="c-date">Day *</label><input id="c-date" type="date" name="date" required max="{{ now()->toDateString() }}" value="{{ old('date') }}"><small class="form-hint">The day that is wrong in the table.</small></div>
    <div class="form-group"><label for="c-kind">What happened *</label><select id="c-kind" name="kind" required>@foreach(\App\Services\Attendance\AttendanceDays::REQUEST_KINDS as $k => $l)<option value="{{ $k }}" @selected(old('kind') === $k)>{{ $l }}</option>@endforeach</select><small class="form-hint">Choose the closest answer.</small></div>
    <div class="form-group"><label for="c-in">I arrived at</label><input id="c-in" type="time" name="start_time" value="{{ old('start_time') }}"><small class="form-hint">Only for a forgotten or wrong clock time.</small></div><div class="form-group"><label for="c-out">I left at</label><input id="c-out" type="time" name="end_time" value="{{ old('end_time') }}"><small class="form-hint">Only for a forgotten or wrong clock time.</small></div>
    <div class="form-group" style="grid-column:1/-1"><label for="c-reason">Explain *</label><textarea id="c-reason" name="reason" rows="3" required minlength="5" maxlength="1000" placeholder="e.g. I forgot to clock out. I left after the staff meeting, which ended at 5 pm.">{{ old('reason') }}</textarea><small class="form-hint">HR reads this before deciding.</small></div>
</div></div><div class="eh-modal-footer"><button type="button" class="btn btn-outline" data-modal-close>Cancel</button><button class="btn btn-primary">Send</button></div></form></div></div>
@endif
@endsection
