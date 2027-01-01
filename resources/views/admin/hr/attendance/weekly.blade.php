@extends('layouts.admin')
@section('title','Weekly attendance | ElevateHer360 Administration')
@section('content')
{{-- Every week of a month, or of one clock file ($import). --}}
@php
    $unmatched = $people->whereNull('employee_id')->count();
    $away = fn ($f) => $f['percent'] === null && $f['leave'] > 0;
    $percent = fn ($f) => $away($f) ? 'On leave' : ($f['percent'] === null ? '-' : $f['percent'].'%');
    $under = $daily ? 'under '.round($daily / 60, 2).' hours' : 'under their hours';
    $hours = fn (int $m) => $m ? sprintf('%d:%02d', intdiv($m, 60), $m % 60) : '-';
@endphp
<style>
.aw-cell strong{display:block;font-size:1rem;color:#067647}.aw-cell.below strong{color:#b42318}.aw-cell.away strong{color:#475467}.aw-cell small{color:#667085;white-space:nowrap}
.aw-day{font-size:.8rem;white-space:nowrap}.aw-absent{color:#b42318}.aw-muted{color:#667085}.eh-modal .aw-days th,.eh-modal .aw-days td{padding-left:7px;padding-right:7px}
</style>
<div class="admin-page-header"><div><span class="admin-eyebrow">{!! $import ? '<a href="'.e(route('admin.hr.attendance.imports')).'">Clock files</a>' : 'Staff Attendance' !!}</span><h1>Weekly attendance</h1><p>{{ $import ? $import->file_name : $month->format('F Y') }}. Days attended out of five, Monday to Friday.</p></div>
<div class="admin-page-actions">@if($import)<a class="btn btn-outline" href="{{ route('admin.hr.attendance.imports.show', ['import' => $import, 'rows' => 'all']) }}">Rows of the file</a>@endif<x-export-buttons /></div></div>
@include('admin.hr.attendance._nav')
@if($unmatched)<div class="alert alert-warning" role="status">{{ $unmatched }} of {{ $people->count() }} people on the device are not matched to a staff member yet, so their attendance does not count in reports. <a href="{{ route('admin.hr.attendance.numbers') }}">Match them now</a>.</div>@endif
@if($import?->rows_rejected)<div class="alert alert-warning" role="status">{{ $import->rows_rejected }} row(s) could not be read. <a href="{{ route('admin.hr.attendance.imports.show', ['import' => $import, 'rows' => 'rejected']) }}">See them</a>.</div>@endif
<div class="admin-stats-grid compact">@foreach([['People', 'fa-users', $people->count()], ['Days attended', 'fa-calendar-check', number_format($total['attended']).' of '.number_format($total['counted'])], ['Attendance', 'fa-percent', $percent($total)], ['Not matched to staff', 'fa-id-badge', $unmatched]] as [$label, $icon, $n])<div class="admin-stat" data-no-link><span class="admin-stat-icon"><i class="fas {{ $icon }}" aria-hidden="true"></i></span><div><small>{{ $label }}</small><strong>{{ $n }}</strong></div></div>@endforeach</div>
<div class="admin-panel">
<form method="GET" class="admin-toolbar" data-auto-filter>
@include('admin.hr.attendance._search')
@if(! $import)<input type="month" name="month" value="{{ $month->format('Y-m') }}" max="{{ now()->format('Y-m') }}" aria-label="Month">@endif
<button class="btn btn-primary btn-sm">Show</button><a href="{{ url()->current() }}" class="btn btn-outline btn-sm">Reset</a></form>
<div class="admin-table-wrap"><table class="admin-table"><thead><tr><th class="row-no">No.</th><th>Staff member</th>@foreach($weeks as $w)<th>{{ $w['label'] }}@if($w['part'])<small style="display:block;font-weight:500;text-transform:none">Part of the week</small>@endif</th>@endforeach<th>All weeks</th><th class="table-actions">Action</th></tr></thead><tbody>
@forelse($people as $n => $p)<tr><td>{{ $n + 1 }}</td><td><strong>{{ $p['name'] }}</strong>@if(! $p['employee_id'])<small class="admin-cell-hint">Name on the device, not matched yet</small>@endif</td>
@foreach([...array_values($p['weeks']), $p['total']] as $f)<td class="aw-cell {{ $f['below'] ? 'below' : ($away($f) ? 'away' : '') }}"><strong>{{ $percent($f) }}</strong>@if($away($f))<small>{{ $f['leave'] }} {{ $f['leave'] === 1 ? 'day' : 'days' }}</small>@else<small>{{ $f['attended'] }} of {{ $f['counted'] }} days</small>@if($f['leave'])<small style="display:block">{{ $f['leave'] }} on leave</small>@endif @endif @if($f['short'])<small style="display:block">{{ $f['short'] }} {{ $under }}</small>@endif @if($f['extra'])<small style="display:block">{{ $hours($f['extra']) }} extra</small>@endif</td>@endforeach
<td class="table-actions"><button type="button" class="btn btn-outline btn-sm" data-modal-open="days{{ $n }}">See days</button>@if($manages && $p['employee_id']) <a class="btn btn-outline btn-sm" href="{{ route('admin.hr.attendance.person', ['employee' => $p['employee_id'], 'month' => $month->format('Y-m')]) }}">Open full month</a>@endif</td></tr>
@empty<tr><td colspan="{{ count($weeks) + 4 }}"><div class="admin-empty">@if($search !== '') No staff found for "{{ $search }}" in this period. @else Nobody clocked in this period. <a href="{{ route('admin.hr.attendance.imports') }}">Upload a clock file</a> or choose another month. @endif</div></td></tr>@endforelse
</tbody>@if($people->isNotEmpty())<tfoot><tr><td></td><td><strong>{{ $search !== '' ? 'Staff found' : 'Everyone' }}</strong></td>@foreach([...array_values($all), $total] as $f)<td class="aw-cell {{ $f['below'] ? 'below' : ($away($f) ? 'away' : '') }}"><strong>{{ $percent($f) }}</strong>@if($away($f))<small>{{ $f['leave'] }} {{ $f['leave'] === 1 ? 'day' : 'days' }}</small>@else<small>{{ $f['attended'] }} of {{ $f['counted'] }} days</small>@if($f['leave'])<small style="display:block">{{ $f['leave'] }} on leave</small>@endif @endif</td>@endforeach<td></td></tr></tfoot>@endif</table></div>
<p class="form-hint">A day counts as attended when the person clocked in or out. If the device recorded only clock-ins, one after 15:00 is read as leaving.@if($daily) Days {{ $under }} are marked. They still count here, but not in Reports. Lunch is taken off the hours. Extra hours do not make up for a short day.@endif Staff on approved leave are listed even if they did not clock in. Public holidays and approved leave are left out of the count, so a week can have fewer than five days. Red means below the {{ rtrim(rtrim($target, '0'), '.') }}% target. Final results, with corrections, are in <a href="{{ route('admin.hr.attendance.index') }}">Reports</a>.</p></div>
@foreach($people as $n => $p)
<div class="eh-modal" id="days{{ $n }}" aria-hidden="true" role="dialog" aria-modal="true" aria-labelledby="days-title{{ $n }}"><div class="eh-modal-dialog eh-modal-lg"><div class="eh-modal-header"><div><h2 id="days-title{{ $n }}">{{ $p['name'] }}</h2><p>@if($away($p['total']))On leave, {{ $p['total']['leave'] }} {{ $p['total']['leave'] === 1 ? 'day' : 'days' }}@else{{ $p['total']['attended'] }} of {{ $p['total']['counted'] }} days, {{ $percent($p['total']) }}{{ $p['total']['leave'] ? ', '.$p['total']['leave'].' on leave' : '' }}@endif</p></div><button type="button" class="eh-modal-close" data-modal-close aria-label="Close"><i class="fas fa-xmark" aria-hidden="true"></i></button></div>
<div class="eh-modal-body"><div class="admin-table-wrap"><table class="admin-table aw-days" style="min-width:0!important"><thead><tr><th>Week</th>@foreach(['Mon', 'Tue', 'Wed', 'Thu', 'Fri'] as $d)<th>{{ $d }}</th>@endforeach<th>Hours</th><th>Attended</th></tr></thead><tbody>
@foreach($p['weeks'] as $key => $f)<tr><td class="aw-day">{{ $weeks[$key]['label'] }}</td>
@foreach($f['days'] as $d)<td class="aw-day">@if($d['in'] || $d['out']){{ $d['in'] ?? 'No clock-in' }}<br>{{ $d['out'] ?? 'No clock-out' }}@endif @if($d['balance'] < 0)<br><span class="aw-absent">{{ $hours(-$d['balance']) }} too few</span>@elseif($d['balance'] > 0)<br><span class="aw-muted">{{ $hours($d['balance']) }} extra</span>@endif @if($d['state'] === 'absent')<span class="aw-absent">Absent</span>@elseif(in_array($d['state'], ['holiday', 'leave'], true))<span class="aw-muted">{{ $d['state'] === 'holiday' ? 'Holiday' : 'Leave' }}</span>@elseif($d['state'] === 'none' && ! $d['in'] && ! $d['out'])<span class="aw-muted">-</span>@endif</td>@endforeach
<td class="aw-day">{{ $hours($f['minutes']) }}@if($f['extra'])<br><span class="aw-muted">{{ $hours($f['extra']) }} extra</span>@endif</td><td class="aw-cell {{ $f['below'] ? 'below' : ($away($f) ? 'away' : '') }}"><strong>{{ $percent($f) }}</strong><small>{{ $away($f) ? $f['leave'].($f['leave'] === 1 ? ' day' : ' days') : $f['attended'].' of '.$f['counted'] }}</small></td></tr>@endforeach
</tbody></table></div>
@php $weekend = array_filter($p['days'], fn ($day) => \Carbon\Carbon::parse($day)->isWeekend(), ARRAY_FILTER_USE_KEY); @endphp
@if($weekend)<p class="form-hint">Also clocked at the weekend: {{ collect($weekend)->map(fn ($d, $day) => \Carbon\Carbon::parse($day)->format('D d M').' '.($d['in'] ?? '?').' to '.($d['out'] ?? '?'))->implode(', ') }}.</p>@endif
</div><div class="eh-modal-footer"><button type="button" class="btn btn-outline" data-modal-close>Close</button></div></div></div>
@endforeach
@endsection
