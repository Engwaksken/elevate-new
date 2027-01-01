@extends('layouts.admin')
@section('title','Device numbers | ElevateHer360 Administration')
@section('content')
<div class="admin-page-header"><div><span class="admin-eyebrow">Attendance</span><h1>Device numbers</h1><p>Whose number is whose on the clocking device. Names in the file are only a hint, so check them.</p></div>
<div class="admin-page-actions"><button type="button" class="btn btn-primary" data-modal-open="match-number" onclick="document.getElementById('match-id').value=''"><i class="fas fa-plus" aria-hidden="true"></i> Match a number</button></div></div>
@include('admin.hr.attendance._nav')
@if($errors->any())<div class="alert alert-danger" role="alert">@foreach(array_unique($errors->all()) as $e)<div>{{ $e }}</div>@endforeach</div>@endif
@if($unmatched->isNotEmpty())
<section class="admin-panel" style="margin-bottom:16px"><div class="admin-panel-head"><div><h2>Not matched yet</h2><p>{{ count($suggested) }} of {{ $unmatched->count() }} filled in from the names in the clock file. Check them, choose the others, then save. Numbers left on "Choose" stay here.</p></div></div>
<form method="POST" action="{{ route('admin.hr.attendance.numbers.match-all') }}">@csrf
<div class="admin-table-wrap"><table class="admin-table"><thead><tr><th>Number</th><th>Name in the file</th><th>Clock times</th><th>Between</th><th>Staff member</th></tr></thead><tbody>
@foreach($unmatched->values() as $n => $u)@php $guess = $suggested[$u->device_user_id] ?? null; $pick = (string) old("matches.$n.employee_id", $guess); @endphp<tr><td><strong>{{ $u->device_user_id }}</strong></td><td>{{ $names[$u->device_user_id] ?? '-' }}</td><td>{{ $u->times }}</td><td>{{ \Carbon\Carbon::parse($u->first_at)->format('d M') }} to {{ \Carbon\Carbon::parse($u->last_at)->format('d M Y') }}</td>
<td><input type="hidden" name="matches[{{ $n }}][device_user_id]" value="{{ $u->device_user_id }}"><select name="matches[{{ $n }}][employee_id]" aria-label="Staff member for number {{ $u->device_user_id }}" style="min-width:220px"><option value="">Choose</option>@foreach($employees as $e)<option value="{{ $e->id }}" @selected($pick === (string) $e->id)>{{ $e->user?->name }}{{ $e->employee_number ? ' ('.$e->employee_number.')' : '' }}</option>@endforeach</select>@if(! $guess)<small class="admin-cell-hint">No clear match by name</small>@endif</td></tr>@endforeach
</tbody></table></div>
<div style="display:flex;justify-content:flex-end;margin-top:12px"><button class="btn btn-primary"><i class="fas fa-check" aria-hidden="true"></i> Save matches</button></div></form></section>
@endif
<div class="admin-panel"><form method="GET" class="admin-toolbar" data-auto-filter><div class="search-box"><i class="fas fa-magnifying-glass" aria-hidden="true"></i><input name="search" value="{{ request('search') }}" placeholder="Search number or name..." aria-label="Search"></div><button class="btn btn-primary btn-sm">Apply</button></form>
<div class="admin-table-wrap"><table class="admin-table"><thead><tr><th>Number</th><th>Staff member</th><th>First day</th><th>Last day</th><th class="table-actions">Action</th></tr></thead><tbody>
@forelse($identities as $i)<tr><td><strong>{{ $i->device_user_id }}</strong></td><td>{{ $i->employee?->user?->name }}</td><td>{{ $i->starts_on?->format('d M Y') ?? '-' }}</td><td>{{ $i->ends_on?->format('d M Y') ?? '-' }}</td><td class="table-actions"><button type="button" class="btn btn-outline btn-sm" data-modal-open="end{{ $i->id }}">Change</button></td></tr>
@empty<tr><td colspan="5"><div class="admin-empty">No numbers matched yet.</div></td></tr>@endforelse
</tbody></table></div><div class="admin-pagination">{{ $identities->links() }}</div></div>
@foreach($identities as $i)
<div class="eh-modal" id="end{{ $i->id }}" aria-hidden="true"><div class="eh-modal-dialog"><div class="eh-modal-header"><div><h2>Number {{ $i->device_user_id }}, {{ $i->employee?->user?->name }}</h2></div><button type="button" class="eh-modal-close" data-modal-close aria-label="Close"><i class="fas fa-xmark" aria-hidden="true"></i></button></div>
<form method="POST" action="{{ route('admin.hr.attendance.numbers.unmatch', $i) }}">@csrf @method('DELETE')<div class="eh-modal-body"><div class="form-group"><label for="last{{ $i->id }}">Last day it was theirs</label><input id="last{{ $i->id }}" type="date" name="last_day" value="{{ $i->ends_on?->toDateString() }}"><small class="form-hint">Leave empty if the match was a mistake: all its clock times then belong to nobody until you match the number again.</small></div></div>
<div class="eh-modal-footer"><button type="button" class="btn btn-outline" data-modal-close>Cancel</button><button class="btn btn-primary">Save</button></div></form></div></div>
@endforeach
<div class="eh-modal" id="match-number" aria-hidden="true"><div class="eh-modal-dialog"><div class="eh-modal-header"><div><h2>Match a number</h2></div><button type="button" class="eh-modal-close" data-modal-close aria-label="Close"><i class="fas fa-xmark" aria-hidden="true"></i></button></div>
<form method="POST" action="{{ route('admin.hr.attendance.numbers.match') }}">@csrf<div class="eh-modal-body"><div class="modal-grid">
    <div class="form-group"><label for="match-id">Number on the device *</label><input id="match-id" name="device_user_id" required maxlength="64" value="{{ old('device_user_id') }}" placeholder="e.g. 7"><small class="form-hint">In a timecard report it is the number in brackets after the name.</small></div>
    <div class="form-group"><label for="match-employee">Staff member *</label><select id="match-employee" name="employee_id" required><option value="">Choose</option>@foreach($employees as $e)<option value="{{ $e->id }}" @selected((string) old('employee_id') === (string) $e->id)>{{ $e->user?->name }}{{ $e->employee_number ? ' ('.$e->employee_number.')' : '' }}</option>@endforeach</select></div>
    <div class="form-group"><label for="match-from">First day it was theirs</label><input id="match-from" type="date" name="starts_on" value="{{ old('starts_on') }}"><small class="form-hint">Only if someone else had the number before.</small></div>
</div></div><div class="eh-modal-footer"><button type="button" class="btn btn-outline" data-modal-close>Cancel</button><button class="btn btn-primary">Match</button></div></form></div></div>
@endsection
