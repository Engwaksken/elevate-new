@extends('layouts.admin')
@section('title','Staff Attendance | ElevateHer360 Administration')
@section('content')
@php $chip = ['draft' => 'draft', 'verified' => 'pending', 'released' => 'approved', 'superseded' => 'draft']; $can = \App\Support\AttendanceAccess::manages(auth()->user()); @endphp
<div class="admin-page-header">
    <div><span class="admin-eyebrow">Human resources</span><h1>Staff Attendance</h1><p>{{ $works ? 'Weekly and monthly reports from the clocking device.' : 'Released attendance reports of your team.' }}</p></div>
    @if($works)<div class="admin-page-actions"><button type="button" class="btn btn-primary" data-modal-open="prepare-report"><i class="fas fa-plus" aria-hidden="true"></i> Prepare report</button></div>@endif
</div>
@include('admin.hr.attendance._nav')
@if($stats)<div class="admin-stats-grid compact">
    @foreach($stats as $label => $value)<div class="admin-stat"><span class="admin-stat-icon"><i class="fas fa-clock" aria-hidden="true"></i></span><div><small>{{ $label }}</small><strong>{{ number_format($value) }}</strong></div></div>@endforeach
</div>@endif
@if($works && $latest)
<div class="alert alert-info" role="status">@if($latest->status === 'imported')Latest clock file: <strong>{{ $latest->file_name }}</strong>. <a href="{{ route('admin.hr.attendance.imports.show', $latest) }}">View staff attendance</a>. The list below is for weekly and monthly reports, which you prepare from it.@else<strong>{{ $latest->file_name }}</strong> was uploaded but not imported yet, so its attendance does not show. <a href="{{ route('admin.hr.attendance.imports.show', $latest) }}">Continue</a>.@endif</div>
@endif
<div class="admin-panel">
<form method="GET" class="admin-toolbar" data-auto-filter>
    @include('admin.hr.attendance._search')
    <select name="type" aria-label="Period"><option value="">Weeks and months</option><option value="weekly" @selected(request('type') === 'weekly')>Weeks</option><option value="monthly" @selected(request('type') === 'monthly')>Months</option></select>
    @if($works)<select name="status" aria-label="Versions"><option value="">Current versions</option><option value="superseded" @selected(request('status') === 'superseded')>With replaced versions</option></select>@endif
    <button class="btn btn-primary btn-sm">Apply</button><a href="{{ route('admin.hr.attendance.index') }}" class="btn btn-outline btn-sm">Reset</a>
</form>
@if($search !== '')<p class="form-hint">The numbers count only the staff found by your search.</p>@endif
<div class="admin-table-wrap"><table class="admin-table">
<thead><tr><th>Period</th><th>Staff</th><th>Target met</th><th>Below target</th><th>Provisional</th><th>Status</th><th class="table-actions">Action</th></tr></thead>
<tbody>
@forelse($reports as $report)
    <tr>
        <td><strong>{{ $report->period() }}</strong><small class="admin-cell-hint">{{ ucfirst($report->type) }}{{ $report->version > 1 ? ', version '.$report->version : '' }}</small></td>
        <td>{{ $report->lines_count }}</td><td>{{ $report->met_count }}</td><td>{{ $report->below_count }}</td><td>{{ $report->provisional_count }}</td>
        <td><span class="status-chip {{ $chip[$report->status] }}">{{ \App\Models\AttendanceReport::STATUS_LABELS[$report->status] }}</span></td>
        <td class="table-actions">@if($can || $report->status === 'released')<a class="btn btn-outline btn-sm" href="{{ route('admin.hr.attendance.reports.show', ['report' => $report] + array_filter(['search' => $search])) }}">Open</a>@endif</td>
    </tr>
@empty
    <tr><td colspan="7"><div class="admin-empty">{{ $search !== '' ? 'No report with this staff member.' : 'No reports yet.' }}{{ $search === '' && $works ? ' Import a clock file, then prepare one.' : '' }}</div></td></tr>
@endforelse
</tbody></table></div>
<div class="admin-pagination">{{ $reports->links() }}</div>
</div>
@if($works)
<div class="eh-modal" id="prepare-report" aria-hidden="true"><div class="eh-modal-dialog"><div class="eh-modal-header"><div><h2>Prepare report</h2><p>A draft for the same period is calculated again.</p></div><button type="button" class="eh-modal-close" data-modal-close aria-label="Close"><i class="fas fa-xmark" aria-hidden="true"></i></button></div>
<form method="POST" action="{{ route('admin.hr.attendance.reports.prepare') }}">@csrf<div class="eh-modal-body"><div class="modal-grid">
    <div class="form-group"><label for="pr-type">Period *</label><select id="pr-type" name="type" required><option value="weekly">Week</option><option value="monthly">Month</option></select></div>
    <div class="form-group"><label for="pr-date">Any day in it *</label><input id="pr-date" type="date" name="date" required value="{{ now()->subWeek()->toDateString() }}" max="{{ now()->toDateString() }}"></div>
    <div class="form-group" style="grid-column:1/-1"><label for="pr-reason">Reason for a new version</label><textarea id="pr-reason" name="reason" rows="2" maxlength="500"></textarea><small class="form-hint">Needed only if the period already has a verified report.</small></div>
</div></div><div class="eh-modal-footer"><button type="button" class="btn btn-outline" data-modal-close>Cancel</button><button class="btn btn-primary">Prepare</button></div></form></div></div>
@endif
@endsection
