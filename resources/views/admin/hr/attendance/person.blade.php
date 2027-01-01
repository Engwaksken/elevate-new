@extends('layouts.admin')
@section('title',($employee->user?->name ?? 'Staff').' attendance | ElevateHer360 Administration')
@section('content')
@php $canCorrect = $manages && (int) $employee->user_id !== (int) auth()->id(); @endphp
<div class="admin-page-header"><div><span class="admin-eyebrow"><a href="{{ route('admin.hr.attendance.index') }}">Staff Attendance</a></span><h1>{{ $employee->user?->name }}</h1><p>{{ $employee->department?->name }} {{ $employee->employee_number }}</p></div></div>
@include('admin.hr.attendance._nav')
<div class="admin-panel" style="margin-bottom:16px">
<form method="GET" class="admin-toolbar" data-auto-filter><input type="month" name="month" value="{{ $month->format('Y-m') }}" max="{{ now()->format('Y-m') }}" aria-label="Month"><button class="btn btn-primary btn-sm">Show</button></form>
@include('admin.hr.attendance._days', ['actions' => $canCorrect])
</div>
@if($adjustments->isNotEmpty())
<section class="admin-panel" style="margin-bottom:16px"><div class="admin-panel-head"><div><h2>Corrections this month</h2><p>The device's own times are kept.</p></div></div>
<div class="admin-table-wrap"><table class="admin-table"><thead><tr><th>Day</th><th>Correction</th><th>Before</th><th>Reason</th><th>By</th><th class="table-actions">Action</th></tr></thead><tbody>
@foreach($adjustments as $a)<tr><td>{{ $a->date->format('D d M') }}</td><td>{{ \App\Models\AttendanceAdjustment::KINDS[$a->kind] ?? $a->kind }}{{ $a->start_time ? ' '.$a->start_time.' to '.$a->end_time : '' }}</td>
<td>{{ \App\Services\Attendance\AttendanceCalculator::LABELS[$a->original['status'] ?? ''] ?? '-' }}{{ ($a->original['times'] ?? []) ? ' ('.implode(', ', $a->original['times']).')' : '' }}</td><td>{{ $a->reason }}</td><td>{{ $a->creator?->name }}<small class="admin-cell-hint">{{ $a->created_at->format('d M Y H:i') }}</small></td>
<td class="table-actions">@if($a->revoked_at)Taken back @elseif($canCorrect)<form method="POST" action="{{ route('admin.hr.attendance.person.revoke', $a) }}">@csrf @method('DELETE')<button class="btn btn-outline btn-sm">Take back</button></form>@endif</td></tr>@endforeach
</tbody></table></div></section>
@endif
<section class="admin-panel" style="margin-bottom:16px"><div class="admin-panel-head"><div><h2>Results over time</h2></div></div>
<div class="admin-table-wrap"><table class="admin-table"><thead><tr><th>Period</th><th>Scheduled</th><th>Attended</th><th>Late</th><th>Attendance</th><th>Result</th></tr></thead><tbody>
@forelse($history as $l)<tr><td>{{ $l->report->period() }}</td><td>{{ $l->scheduled_days }}</td><td>{{ $l->attended_days }}</td><td>{{ $l->late_days }}</td><td>{{ $l->result() }}</td><td>{{ \App\Models\AttendanceReportLine::OUTCOMES[$l->outcome] }}</td></tr>@empty<tr><td colspan="6"><div class="admin-empty">No released reports yet.</div></td></tr>@endforelse
</tbody></table></div></section>
@if($advisories->isNotEmpty())
<section class="admin-panel"><div class="admin-panel-head"><div><h2>Messages</h2></div></div><div class="admin-table-wrap"><table class="admin-table"><thead><tr><th>Period</th><th>Status</th><th>Sent</th><th>Read</th></tr></thead><tbody>
@foreach($advisories as $a)<tr><td><a href="{{ route('admin.hr.attendance.reports.show', $a->report) }}">{{ $a->report->period() }}</a></td><td>{{ \App\Models\AttendanceAdvisory::STATUS_LABELS[$a->status] }}</td><td>{{ $a->sent_at?->format('d M Y') ?? '-' }}</td><td>{{ $a->read_at?->format('d M Y') ?? '-' }}</td></tr>@endforeach
</tbody></table></div></section>
@endif
@if($canCorrect)
<div class="eh-modal" id="correct-day" aria-hidden="true"><div class="eh-modal-dialog"><div class="eh-modal-header"><div><h2>Correct a day</h2></div><button type="button" class="eh-modal-close" data-modal-close aria-label="Close"><i class="fas fa-xmark" aria-hidden="true"></i></button></div>
<form method="POST" action="{{ route('admin.hr.attendance.person.adjust', $employee) }}">@csrf<div class="eh-modal-body"><div class="modal-grid">
    <div class="form-group"><label for="correct-date">Day *</label><input id="correct-date" type="date" name="date" required max="{{ now()->toDateString() }}" value="{{ old('date') }}"></div>
    <div class="form-group"><label for="correct-kind">Correction *</label><select id="correct-kind" name="kind" required>@foreach(\App\Models\AttendanceAdjustment::KINDS as $k => $label)<option value="{{ $k }}" @selected(old('kind') === $k)>{{ $label }}</option>@endforeach</select></div>
    <div class="form-group"><label for="correct-in">Clock-in</label><input id="correct-in" type="time" name="start_time" value="{{ old('start_time') }}"></div>
    <div class="form-group"><label for="correct-out">Clock-out</label><input id="correct-out" type="time" name="end_time" value="{{ old('end_time') }}"><small class="form-hint">Times are used only for "Clock times". Earlier than the clock-in means the next morning.</small></div>
    <div class="form-group" style="grid-column:1/-1"><label for="correct-reason">Reason *</label><textarea id="correct-reason" name="reason" rows="2" required minlength="5" maxlength="1000">{{ old('reason') }}</textarea></div>
</div></div><div class="eh-modal-footer"><button type="button" class="btn btn-outline" data-modal-close>Cancel</button><button class="btn btn-primary">Save</button></div></form></div></div>
@endif
@endsection
