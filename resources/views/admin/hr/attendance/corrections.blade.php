@extends('layouts.admin')
@section('title','Staff Attendance corrections | ElevateHer360 Administration')
@section('content')
<div class="admin-page-header"><div><span class="admin-eyebrow">Staff Attendance</span><h1>Corrections</h1><p>What staff asked to have corrected.</p></div></div>
@include('admin.hr.attendance._nav')
<div class="admin-panel">
<form method="GET" class="admin-toolbar" data-auto-filter>
@include('admin.hr.attendance._search')
<select name="status" aria-label="Status">@foreach(['pending' => 'To decide', 'accepted' => 'Accepted', 'declined' => 'Declined', 'all' => 'All'] as $k => $label)<option value="{{ $k }}" @selected($status === $k)>{{ $label }}</option>@endforeach</select><button class="btn btn-primary btn-sm">Apply</button><a href="{{ route('admin.hr.attendance.corrections') }}" class="btn btn-outline btn-sm">Reset</a></form>
<div class="admin-table-wrap"><table class="admin-table"><thead><tr><th class="row-no">No.</th><th>Staff member</th><th>Day</th><th>Asked for</th><th>Reason</th><th>Status</th><th class="table-actions">Action</th></tr></thead><tbody>
@forelse($corrections as $c)<tr>
    <td>{{ $corrections->firstItem() + $loop->index }}</td><td><a href="{{ route('admin.hr.attendance.person', ['employee' => $c->employee_id, 'month' => $c->date->format('Y-m')]) }}">{{ $c->employee?->user?->name }}</a></td><td>{{ $c->date->format('D d M Y') }}</td>
    <td>{{ \App\Models\AttendanceAdjustment::KINDS[$c->kind] ?? $c->kind }}{{ $c->start_time ? ' '.$c->start_time.' to '.$c->end_time : '' }}</td><td>{{ $c->reason }}</td>
    <td><span class="status-chip {{ ['accepted' => 'approved', 'declined' => 'rejected'][$c->status] ?? 'pending' }}">{{ ucfirst($c->status) }}</span>@if($c->decider)<small class="admin-cell-hint">{{ $c->decider->name }}{{ $c->decision_note ? ': '.$c->decision_note : '' }}</small>@endif</td>
    <td class="table-actions">@if($c->status === 'pending' && (int) $c->employee?->user_id !== (int) auth()->id())<button type="button" class="btn btn-primary btn-sm" data-modal-open="decide{{ $c->id }}">Decide</button>@endif</td></tr>
@empty<tr><td colspan="7"><div class="admin-empty">Nothing here.</div></td></tr>@endforelse
</tbody></table></div><div class="admin-pagination">{{ $corrections->links() }}</div></div>
@foreach($corrections->where('status', 'pending') as $c)
<div class="eh-modal" id="decide{{ $c->id }}" aria-hidden="true"><div class="eh-modal-dialog"><div class="eh-modal-header"><div><h2>{{ $c->employee?->user?->name }}, {{ $c->date->format('d M Y') }}</h2><p>{{ $c->reason }}</p></div><button type="button" class="eh-modal-close" data-modal-close aria-label="Close"><i class="fas fa-xmark" aria-hidden="true"></i></button></div>
<form method="POST" action="{{ route('admin.hr.attendance.corrections.decide', $c) }}">@csrf<div class="eh-modal-body"><div class="form-group"><label for="note{{ $c->id }}">Note to the staff member</label><textarea id="note{{ $c->id }}" name="note" rows="2" maxlength="1000"></textarea><small class="form-hint">Needed when you decline.</small></div></div>
<div class="eh-modal-footer"><button class="btn btn-outline" name="decision" value="decline">Decline</button><button class="btn btn-primary" name="decision" value="accept">Accept</button></div></form></div></div>
@endforeach
@endsection
