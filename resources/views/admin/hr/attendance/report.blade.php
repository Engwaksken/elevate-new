@extends('layouts.admin')
@section('title','Staff Attendance '.$report->period().' | ElevateHer360 Administration')
@section('content')
@php $chip = ['met' => 'approved', 'below' => 'rejected', 'provisional' => 'pending', 'not_applicable' => 'draft']; $aChip = ['sent' => 'approved', 'failed' => 'rejected', 'queued' => 'pending']; $target = rtrim(rtrim($report->target, '0'), '.'); @endphp
<div class="admin-page-header">
    <div><span class="admin-eyebrow"><a href="{{ route('admin.hr.attendance.index') }}">Staff Attendance</a></span><h1>{{ $report->period() }}</h1>
    <p>{{ \App\Models\AttendanceReport::STATUS_LABELS[$report->status] }}{{ $report->version > 1 ? ', version '.$report->version.' ('.$report->revision_reason.')' : '' }}. Target {{ $target }}%.@if($report->verified_at) Verified by {{ $report->verifier?->name }} on {{ $report->verified_at->format('d M Y') }}.@endif</p></div>
    <div class="admin-page-actions"><x-export-buttons />
        @if($manages && $report->status === 'draft' && ! $outOfDate)<form method="POST" action="{{ route('admin.hr.attendance.reports.verify', $report) }}">@csrf<button class="btn btn-primary">Verify</button></form>@endif
        @if($manages && $report->status === 'verified')<form method="POST" action="{{ route('admin.hr.attendance.reports.release', $report) }}">@csrf<button class="btn btn-primary">Release and send messages</button></form>@endif
    </div>
</div>
@include('admin.hr.attendance._nav')
@if($outOfDate)
<div class="alert alert-warning" role="status">Records changed after this report was prepared.
    <form method="POST" action="{{ route('admin.hr.attendance.reports.prepare') }}" style="display:inline">@csrf<input type="hidden" name="type" value="{{ $report->type }}"><input type="hidden" name="date" value="{{ $report->period_start->toDateString() }}"><button class="btn btn-primary btn-sm">Prepare again</button></form></div>
@elseif($manages && $unresolved && in_array($report->status, ['draft', 'verified'], true))
<div class="alert alert-warning" role="status">{{ $unresolved }} day(s) have no complete clock times. Those people stay provisional and get no message until you correct the days.</div>
@endif
<div class="admin-stats-grid compact">
    @foreach(\App\Models\AttendanceReportLine::OUTCOMES as $k => $label)<div class="admin-stat"><span class="admin-stat-icon"><i class="fas fa-users" aria-hidden="true"></i></span><div><small>{{ $label }}</small><strong>{{ $outcomes[$k] ?? 0 }}</strong></div></div>@endforeach
</div>
<div class="admin-panel" style="margin-bottom:16px">
<form method="GET" class="admin-toolbar" data-auto-filter>
    <div class="search-box"><i class="fas fa-magnifying-glass" aria-hidden="true"></i><input name="search" value="{{ request('search') }}" placeholder="Search name or staff number..." aria-label="Search"></div>
    <select name="department" aria-label="Department"><option value="">All departments</option>@foreach($departments->keys()->reject(fn ($d) => $d === 'No department') as $d)<option @selected(request('department') === $d)>{{ $d }}</option>@endforeach</select>
    <select name="outcome" aria-label="Result"><option value="">All results</option>@foreach(\App\Models\AttendanceReportLine::OUTCOMES as $k => $label)<option value="{{ $k }}" @selected(request('outcome') === $k)>{{ $label }}</option>@endforeach</select>
    <button class="btn btn-primary btn-sm">Apply</button><a href="{{ route('admin.hr.attendance.reports.show', $report) }}" class="btn btn-outline btn-sm">Reset</a>
</form>
<div class="admin-table-wrap"><table class="admin-table">
<thead><tr><th class="row-no">No.</th><th>Staff member</th><th>Scheduled</th><th>Attended</th><th>Not attended</th><th>Approved absence</th><th>Unresolved</th><th>Late</th><th>Left early</th><th>Hours</th><th>Attendance</th><th>Result</th></tr></thead>
<tbody>
@forelse($lines as $line)
    <tr>
        <td>{{ $lines->firstItem() + $loop->index }}</td>
        <td><a href="{{ route('admin.hr.attendance.person', ['employee' => $line->employee_id, 'month' => $report->period_start->format('Y-m')]) }}"><strong>{{ $line->name }}</strong></a><small class="admin-cell-hint">{{ $line->department }}</small></td>
        <td>{{ $line->scheduled_days }}</td><td>{{ $line->attended_days }}</td><td>{{ $line->absent_days }}</td><td>{{ $line->approved_days }}</td><td>{{ $line->unresolved_days }}</td><td>{{ $line->late_days }}</td><td>{{ $line->early_days }}</td><td>{{ $line->hours() }}</td>
        <td>{{ $line->result() }}</td><td><span class="status-chip {{ $chip[$line->outcome] }}">{{ \App\Models\AttendanceReportLine::OUTCOMES[$line->outcome] }}</span></td>
    </tr>
@empty
    <tr><td colspan="12"><div class="admin-empty">Nobody found.</div></td></tr>
@endforelse
</tbody></table></div>
<div class="admin-pagination">{{ $lines->links() }}</div>
</div>
<section class="admin-panel" style="margin-bottom:16px"><div class="admin-panel-head"><div><h2>By department</h2></div></div>
<div class="admin-table-wrap"><table class="admin-table"><thead><tr><th>Department</th><th>Staff</th><th>Scheduled days</th><th>Attended days</th><th>Unresolved</th><th>Attendance</th><th>Below target</th></tr></thead><tbody>
@foreach($departments as $name => $group)<tr><td>{{ $name }}</td><td>{{ $group->count() }}</td><td>{{ $group->sum('scheduled_days') }}</td><td>{{ $group->sum('attended_days') }}</td><td>{{ $group->sum('unresolved_days') }}</td><td>{{ $group->sum('unresolved_days') ? 'Not final' : ($group->sum('scheduled_days') ? number_format($group->sum('attended_days') * 100 / $group->sum('scheduled_days'), 2).'%' : 'N/A') }}</td><td>{{ $group->where('outcome', 'below')->count() }}</td></tr>@endforeach
</tbody></table></div></section>
@if($manages && $advisories->isNotEmpty())
<section class="admin-panel"><div class="admin-panel-head"><div><h2>Messages</h2><p>For staff below {{ $target }}%. They are sent when you release the report.</p></div></div>
<div class="admin-table-wrap"><table class="admin-table"><thead><tr><th class="row-no">No.</th><th>Staff member</th><th>Status</th><th>Sent</th><th>Read</th><th class="table-actions">Action</th></tr></thead><tbody>
@foreach($advisories as $a)<tr>
    <td>{{ $loop->iteration }}</td><td>{{ $a->employee?->user?->name }}@if($a->previous_id)<small class="admin-cell-hint">Replaces an earlier message</small>@endif</td>
    <td><span class="status-chip {{ $aChip[$a->status] ?? 'draft' }}">{{ \App\Models\AttendanceAdvisory::STATUS_LABELS[$a->status] }}</span>@if($a->note)<small class="admin-cell-hint">{{ $a->note }}</small>@endif</td>
    <td>{{ $a->sent_at?->format('d M Y H:i') ?? '-' }}</td><td>{{ $a->read_at?->format('d M Y H:i') ?? '-' }}</td>
    <td class="table-actions"><button type="button" class="btn btn-outline btn-sm" data-modal-open="message{{ $a->id }}">Open</button></td></tr>@endforeach
</tbody></table></div></section>
@foreach($advisories as $a)
<div class="eh-modal" id="message{{ $a->id }}" aria-hidden="true"><div class="eh-modal-dialog"><div class="eh-modal-header"><div><h2>Message to {{ $a->employee?->user?->name }}</h2></div><button type="button" class="eh-modal-close" data-modal-close aria-label="Close"><i class="fas fa-xmark" aria-hidden="true"></i></button></div>
<form method="POST" action="{{ route('admin.hr.attendance.messages.update', $a) }}">@csrf<div class="eh-modal-body">
    <div class="form-group"><label for="body{{ $a->id }}">Message</label><textarea id="body{{ $a->id }}" name="body" rows="12" maxlength="5000" @readonly($a->status !== 'draft')>{{ $a->body }}</textarea></div>
    @if(! in_array($a->status, ['withdrawn', 'cancelled'], true))<div class="form-group"><label for="reason{{ $a->id }}">{{ $a->status === 'draft' ? 'Reason for not sending' : 'Reason for withdrawing' }}</label><input id="reason{{ $a->id }}" name="reason" maxlength="500"></div>@endif
</div><div class="eh-modal-footer"><button type="button" class="btn btn-outline" data-modal-close>Close</button>
    @if($a->status === 'draft')<button class="btn btn-outline" name="action" value="cancel">Do not send</button><button class="btn btn-primary" name="action" value="save">Save message</button>
    @elseif(! in_array($a->status, ['withdrawn', 'cancelled'], true))<button class="btn btn-outline" name="action" value="withdraw">Withdraw</button>@if($a->status === 'failed')<button class="btn btn-primary" name="action" value="retry">Send again</button>@endif @endif
</div></form></div></div>
@endforeach
@endif
@endsection
