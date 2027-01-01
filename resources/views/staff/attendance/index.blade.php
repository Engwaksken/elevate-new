@extends('layouts.admin')
@section('title','My Attendance | ElevateHer360')
@section('content')
<div class="admin-page-header"><div><span class="admin-eyebrow">Self-service</span><h1>My Attendance</h1><p>From the clocking device. Days stay provisional until HR verifies the report.</p></div>
@if($employee)<div class="admin-page-actions"><x-export-buttons /><button type="button" class="btn btn-primary" data-modal-open="ask-correction">Ask for a correction</button></div>@endif</div>
@if($errors->any())<div class="alert alert-danger" role="alert">@foreach($errors->all() as $e)<div>{{ $e }}</div>@endforeach</div>@endif
@if(! $employee)
<div class="admin-panel"><div class="admin-empty">You have no staff record yet, so there is no attendance to show. Ask HR.</div></div>
@else
<div class="admin-stats-grid compact">@foreach(['Attended' => $summary['attended_days'].' of '.$summary['scheduled_days'], 'To be resolved' => $summary['unresolved_days'], 'Late arrivals' => $summary['late_days'], 'Hours' => sprintf('%d:%02d', intdiv($summary['worked_minutes'], 60), $summary['worked_minutes'] % 60)] as $label => $value)<div class="admin-stat"><span class="admin-stat-icon"><i class="fas fa-clock" aria-hidden="true"></i></span><div><small>{{ $label }}</small><strong>{{ $value }}</strong></div></div>@endforeach</div>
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
<div class="eh-modal" id="ask-correction" aria-hidden="true"><div class="eh-modal-dialog"><div class="eh-modal-header"><div><h2>Ask for a correction</h2><p>HR decides and you get an answer here.</p></div><button type="button" class="eh-modal-close" data-modal-close aria-label="Close"><i class="fas fa-xmark" aria-hidden="true"></i></button></div>
<form method="POST" action="{{ route('staff.attendance.corrections.store') }}">@csrf<div class="eh-modal-body"><div class="modal-grid">
    <div class="form-group"><label for="c-date">Day *</label><input id="c-date" type="date" name="date" required max="{{ now()->toDateString() }}" value="{{ old('date') }}"></div>
    <div class="form-group"><label for="c-kind">What happened *</label><select id="c-kind" name="kind" required>@foreach(\App\Services\Attendance\AttendanceDays::REQUEST_KINDS as $k => $l)<option value="{{ $k }}" @selected(old('kind') === $k)>{{ $l }}</option>@endforeach</select></div>
    <div class="form-group"><label for="c-in">I arrived at</label><input id="c-in" type="time" name="start_time" value="{{ old('start_time') }}"></div><div class="form-group"><label for="c-out">I left at</label><input id="c-out" type="time" name="end_time" value="{{ old('end_time') }}"><small class="form-hint">Only for a forgotten or wrong clock time.</small></div>
    <div class="form-group" style="grid-column:1/-1"><label for="c-reason">Explain *</label><textarea id="c-reason" name="reason" rows="3" required minlength="5" maxlength="1000">{{ old('reason') }}</textarea></div>
</div></div><div class="eh-modal-footer"><button type="button" class="btn btn-outline" data-modal-close>Cancel</button><button class="btn btn-primary">Send</button></div></form></div></div>
@endif
@endsection
