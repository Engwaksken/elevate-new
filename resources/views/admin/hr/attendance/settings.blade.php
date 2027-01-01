@extends('layouts.admin')
@section('title','Staff Attendance settings | ElevateHer360 Administration')
@section('content')
@php $weekdays = [1 => 'Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday', 'Sunday'];
$summary = fn ($s) => $s->days ? collect($s->days)->map(fn ($h, $d) => substr($weekdays[$d], 0, 3).' '.$h['start'].'-'.$h['end'])->implode(', ') : 'Not measured'; @endphp
<div class="admin-page-header"><div><span class="admin-eyebrow">Staff Attendance</span><h1>Settings</h1><p>Public holidays and approved leave come from <a href="{{ route('admin.hr.leave-settings.index') }}">Leave settings</a>.</p></div></div>
@include('admin.hr.attendance._nav')
@if(! $settings->confirmed())<div class="alert alert-warning" role="status">These rules are proposals. Reports can be verified after you check and save them.</div>@endif
<section class="admin-panel" style="margin-bottom:16px"><div class="admin-panel-head"><div><h2>Rules</h2></div></div><form method="POST" action="{{ route('admin.hr.attendance.settings.rules') }}">@csrf<div class="modal-grid">
    <div class="form-group"><label for="r-target">Target (%) *</label><input id="r-target" type="number" name="target" min="1" max="100" step="0.01" required value="{{ old('target', $settings->get('target')) }}"><small class="form-hint">Staff strictly below it get a message.</small></div>
    <div class="form-group"><label for="r-week">Week starts on *</label><select id="r-week" name="week_starts">@foreach($weekdays as $n => $d)<option value="{{ $n }}" @selected((int) old('week_starts', $settings->get('week_starts')) === $n)>{{ $d }}</option>@endforeach</select></div>
    <div class="form-group"><label for="r-pairing">Hours worked are counted from *</label><select id="r-pairing" name="pairing">@foreach(\App\Services\Attendance\AttendanceSettings::PAIRING as $k => $l)<option value="{{ $k }}" @selected(old('pairing', $settings->get('pairing')) === $k)>{{ $l }}</option>@endforeach</select></div>
    <div class="form-group"><label for="r-field">Fieldwork and official travel *</label><select id="r-field" name="fieldwork">@foreach(\App\Services\Attendance\AttendanceSettings::FIELDWORK as $k => $l)<option value="{{ $k }}" @selected(old('fieldwork', $settings->get('fieldwork')) === $k)>{{ $l }}</option>@endforeach</select></div>
    <div class="form-group"><label for="r-repeat">Presses this close together are one (minutes) *</label><input id="r-repeat" type="number" name="repeat_minutes" min="0" max="30" required value="{{ old('repeat_minutes', $settings->get('repeat_minutes')) }}"></div>
</div><label class="modal-check"><input type="checkbox" name="confirm" value="1" required> <span>HR agreed to these rules.</span></label><p><button class="btn btn-primary">Save rules</button></p></form></section>
<section class="admin-panel" style="margin-bottom:16px"><div class="admin-panel-head"><div><h2>Working hours</h2><p>Staff without their own hours follow the default: {{ $summary($default) }}. Coming earlier or staying later, such as 06:00 to 23:00, counts in full: clock times up to 04:00 the next morning belong to the same day.</p></div><button type="button" class="btn btn-primary btn-sm" data-modal-open="hours-new">Add</button></div>
<div class="admin-table-wrap"><table class="admin-table"><thead><tr><th>Name</th><th>Days</th><th>Rules</th><th>Staff</th><th class="table-actions">Action</th></tr></thead><tbody>
@forelse($schedules as $s)<tr><td><strong>{{ $s->name }}</strong>@if($s->is_default)<small class="admin-cell-hint">Default</small>@endif</td><td>{{ $summary($s) }}</td><td>{{ $s->flexible ? 'Flexible. ' : 'Late after '.$s->grace_minutes.' min. ' }}{{ $s->minimum_minutes ? 'At least '.$s->minimum_minutes.' min worked.' : '' }}</td><td>{{ $s->assignments_count }}</td>
<td class="table-actions"><button type="button" class="btn btn-outline btn-sm" data-modal-open="hours-{{ $s->id }}">Edit</button>@if(! $s->assignments_count)<form method="POST" action="{{ route('admin.hr.attendance.settings.schedule.destroy', $s) }}">@csrf @method('DELETE')<button class="btn btn-outline btn-sm">Delete</button></form>@endif</td></tr>
@empty<tr><td colspan="5"><div class="admin-empty">None saved. The default above is used.</div></td></tr>@endforelse
</tbody></table></div></section>
@if($schedules->isNotEmpty())
<section class="admin-panel"><div class="admin-panel-head"><div><h2>Staff with their own hours</h2></div><button type="button" class="btn btn-primary btn-sm" data-modal-open="hours-give">Give hours</button></div>
<div class="admin-table-wrap"><table class="admin-table"><thead><tr><th class="row-no">No.</th><th>Staff member</th><th>Working hours</th><th>From</th><th class="table-actions">Action</th></tr></thead><tbody>
@forelse($assignments as $a)<tr><td>{{ $assignments->firstItem() + $loop->index }}</td><td>{{ $a->employee?->user?->name }}</td><td>{{ $a->schedule?->name }}</td><td>{{ $a->starts_on->format('d M Y') }}</td><td class="table-actions"><form method="POST" action="{{ route('admin.hr.attendance.settings.unassign', $a) }}">@csrf @method('DELETE')<button class="btn btn-outline btn-sm">Remove</button></form></td></tr>
@empty<tr><td colspan="5"><div class="admin-empty">Everyone follows the default.</div></td></tr>@endforelse
</tbody></table></div><div class="admin-pagination">{{ $assignments->links() }}</div></section>
<div class="eh-modal" id="hours-give" aria-hidden="true"><div class="eh-modal-dialog"><div class="eh-modal-header"><div><h2>Give working hours</h2></div><button type="button" class="eh-modal-close" data-modal-close aria-label="Close"><i class="fas fa-xmark" aria-hidden="true"></i></button></div>
<form method="POST" action="{{ route('admin.hr.attendance.settings.assign') }}">@csrf<div class="eh-modal-body"><div class="modal-grid">
    <div class="form-group"><label for="g-hours">Working hours *</label><select id="g-hours" name="attendance_schedule_id" required>@foreach($schedules as $s)<option value="{{ $s->id }}">{{ $s->name }}</option>@endforeach</select></div>
    <div class="form-group"><label for="g-from">From *</label><input id="g-from" type="date" name="starts_on" required></div>
    <div class="form-group" style="grid-column:1/-1"><label for="g-staff">Staff *</label><select id="g-staff" name="employee_ids[]" multiple size="8" required>@foreach($employees as $e)<option value="{{ $e->id }}">{{ $e->user?->name }}</option>@endforeach</select></div>
</div></div><div class="eh-modal-footer"><button type="button" class="btn btn-outline" data-modal-close>Cancel</button><button class="btn btn-primary">Save</button></div></form></div></div>
@endif
@foreach($schedules->push(null) as $s)
@php $id = $s?->id ?? 'new'; $h = $s?->days ?? $default->days; @endphp
<div class="eh-modal" id="hours-{{ $id }}" aria-hidden="true"><div class="eh-modal-dialog"><div class="eh-modal-header"><div><h2>{{ $s ? 'Edit '.$s->name : 'Add working hours' }}</h2><p>{{ $s ? 'This also changes periods that are not verified yet. For a change from a date on, add new hours and give them to staff.' : 'No days means attendance is not measured.' }}</p></div><button type="button" class="eh-modal-close" data-modal-close aria-label="Close"><i class="fas fa-xmark" aria-hidden="true"></i></button></div>
<form method="POST" action="{{ route('admin.hr.attendance.settings.schedule', $s) }}">@csrf<div class="eh-modal-body"><div class="form-group"><label for="n{{ $id }}">Name *</label><input id="n{{ $id }}" name="name" required maxlength="100" value="{{ $s?->name }}"></div>
    @foreach($weekdays as $n => $d)<div style="display:flex;gap:10px;align-items:center;flex-wrap:wrap;margin-bottom:8px"><label class="modal-check" style="min-width:130px;margin:0"><input type="checkbox" name="on[]" value="{{ $n }}" @checked(isset($h[$n]))> <span>{{ $d }}</span></label><input type="time" name="start[{{ $n }}]" value="{{ $h[$n]['start'] ?? '' }}" aria-label="{{ $d }} start"> <span>to</span> <input type="time" name="end[{{ $n }}]" value="{{ $h[$n]['end'] ?? '' }}" aria-label="{{ $d }} end"></div>@endforeach
    <small class="form-hint">An end earlier than the start is the next morning.</small>
    <div class="modal-grid"><div class="form-group"><label for="gr{{ $id }}">Late or early after (minutes) *</label><input id="gr{{ $id }}" type="number" name="grace_minutes" min="0" max="240" required value="{{ $s?->grace_minutes ?? 0 }}"></div>
    <div class="form-group"><label for="br{{ $id }}">Unpaid break (minutes) *</label><input id="br{{ $id }}" type="number" name="break_minutes" min="0" max="240" required value="{{ $s?->break_minutes ?? 0 }}"></div>
    <div class="form-group"><label for="mi{{ $id }}">Least time worked for a day to count (minutes) *</label><input id="mi{{ $id }}" type="number" name="minimum_minutes" min="0" max="1440" required value="{{ $s?->minimum_minutes ?? 0 }}"></div></div>
    <label class="modal-check"><input type="checkbox" name="flexible" value="1" @checked($s?->flexible)> <span>Flexible: people may come and leave at any time, so late arrivals and early departures are not counted</span></label>
    <label class="modal-check"><input type="checkbox" name="is_default" value="1" @checked($s?->is_default)> <span>Default for everyone without their own hours</span></label>
</div><div class="eh-modal-footer"><button type="button" class="btn btn-outline" data-modal-close>Cancel</button><button class="btn btn-primary">Save</button></div></form></div></div>
@endforeach
@endsection
