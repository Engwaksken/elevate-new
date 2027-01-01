@extends('layouts.admin')
@section('title','Staff Attendance in the clock file | ElevateHer360 Administration')
@section('content')
@php $unmatched = $people->whereNull('employee_id')->count(); @endphp
<div class="admin-page-header"><div><span class="admin-eyebrow"><a href="{{ route('admin.hr.attendance.imports') }}">Clock files</a></span><h1>Staff Attendance</h1><p>{{ $import->file_name }}{{ $import->period_start ? ', '.$import->period_start->format('d M').' to '.$import->period_end->format('d M Y') : '' }}</p></div>
<div class="admin-page-actions"><a class="btn btn-outline" href="{{ route('admin.hr.attendance.imports.show', ['import' => $import, 'rows' => 'all']) }}">Rows of the file</a><x-export-buttons /></div></div>
@include('admin.hr.attendance._nav')
@if($unmatched)<div class="alert alert-warning" role="status">{{ $unmatched }} of {{ $people->count() }} people are not linked to a staff record yet, so this attendance does not count for them. <a href="{{ route('admin.hr.attendance.numbers') }}">Link them now</a>.</div>@endif
@if($import->rows_rejected)<div class="alert alert-warning" role="status">{{ $import->rows_rejected }} row(s) could not be read. <a href="{{ route('admin.hr.attendance.imports.show', ['import' => $import, 'rows' => 'rejected']) }}">See them</a>.</div>@endif
<div class="admin-stats-grid compact">@foreach([['People', 'fa-users', $people->count()], ['Days clocked', 'fa-calendar-check', $people->sum(fn ($p) => count($p['days']))], ['Days missing a clock time', 'fa-triangle-exclamation', $people->sum(fn ($p) => count($p['days']) - $p['complete'])], ['Not linked to staff', 'fa-id-badge', $unmatched]] as [$label, $icon, $n])<div class="admin-stat" data-no-link><span class="admin-stat-icon"><i class="fas {{ $icon }}" aria-hidden="true"></i></span><div><small>{{ $label }}</small><strong>{{ number_format($n) }}</strong></div></div>@endforeach</div>
<div class="admin-panel"><div class="admin-table-wrap"><table class="admin-table"><thead><tr><th class="row-no">No.</th><th>Staff member</th><th>Device number</th><th>Days clocked</th><th>Missing a clock time</th><th>Hours</th><th class="table-actions">Action</th></tr></thead><tbody>
@forelse($people as $n => $p)<tr><td>{{ $n + 1 }}</td><td><strong>{{ $p['name'] }}</strong>@if(! $p['employee_id'])<small class="admin-cell-hint">Name in the file, not linked yet</small>@endif</td><td>{{ $p['number'] }}</td><td>{{ count($p['days']) }}</td><td>{{ count($p['days']) - $p['complete'] }}</td><td>{{ $hours($p['minutes']) ?: '-' }}</td>
<td class="table-actions"><button type="button" class="btn btn-outline btn-sm" data-modal-open="days{{ $n }}">See days</button>@if($manages && $p['employee_id'] && $import->period_start) <a class="btn btn-outline btn-sm" href="{{ route('admin.hr.attendance.person', ['employee' => $p['employee_id'], 'month' => $import->period_start->format('Y-m')]) }}">Open full month</a>@endif</td></tr>
@empty<tr><td colspan="7"><div class="admin-empty">Nobody clocked in this file.</div></td></tr>@endforelse
</tbody></table></div>
<p class="form-hint">These are the times in the file, from the first clock-in to the last clock-out. Leave, corrections and working hours are added when you <a href="{{ route('admin.hr.attendance.index') }}">prepare a report</a>.</p></div>
@foreach($people as $n => $p)
<div class="eh-modal" id="days{{ $n }}" aria-hidden="true" role="dialog" aria-modal="true" aria-labelledby="days-title{{ $n }}"><div class="eh-modal-dialog"><div class="eh-modal-header"><div><h2 id="days-title{{ $n }}">{{ $p['name'] }}</h2><p>{{ count($p['days']) }} day(s) clocked</p></div><button type="button" class="eh-modal-close" data-modal-close aria-label="Close"><i class="fas fa-xmark" aria-hidden="true"></i></button></div>
<div class="eh-modal-body"><div class="admin-table-wrap"><table class="admin-table" style="min-width:0!important"><thead><tr><th>Day</th><th>In</th><th>Out</th><th>Hours</th></tr></thead><tbody>
@foreach($p['days'] as $date => $d)<tr><td>{{ \Carbon\Carbon::parse($date)->format('D d M') }}</td><td>{{ $d['in'] ?? 'Missing' }}</td><td>{{ $d['out'] ?? 'Missing' }}</td><td>{{ $hours($d['minutes']) ?: '-' }}</td></tr>@endforeach
</tbody></table></div></div><div class="eh-modal-footer"><button type="button" class="btn btn-outline" data-modal-close>Close</button></div></div></div>
@endforeach
@endsection
