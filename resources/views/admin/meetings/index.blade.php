@extends('layouts.admin')
@section('title','Staff meetings | ElevateHer360 Administration')
@section('content')
@if($canManage)@include('admin.dashboard._tabs')@endif
<div class="admin-page-header"><div><span class="admin-eyebrow">Administration</span><h1>Staff meetings</h1><p>{{ $canManage ? 'Schedule meetings, record attendance, share the minutes and follow up the actions.' : 'Meetings you are invited to, and their minutes.' }}</p></div>
    <div class="admin-page-actions"><x-export-buttons />@if($canManage)<button type="button" class="btn btn-primary" data-modal-open="meetingForm"><i class="fas fa-plus" aria-hidden="true"></i> New meeting</button>@endif</div></div>
<div class="admin-stats-grid compact">
    <x-stat-card label="Upcoming" :value="$stats['upcoming']" icon="fa-calendar-days" :href="route('admin.meetings.index', ['status' => 'upcoming'])" />
    <x-stat-card label="Minutes not shared yet" :value="$stats['due']" icon="fa-pen-to-square" :href="route('admin.meetings.index', ['status' => 'due'])" :tone="$stats['due'] ? 'warning' : 'success'" />
    <x-stat-card label="Minutes shared" :value="$stats['shared']" icon="fa-file-lines" :href="route('admin.meetings.index', ['status' => 'shared'])" />
</div>
<div class="admin-panel">
<form method="GET" class="admin-toolbar" role="search" data-auto-filter>
    <div class="search-box"><i class="fas fa-magnifying-glass" aria-hidden="true"></i><input name="search" value="{{ request('search') }}" placeholder="Search meetings and minutes..." aria-label="Search meetings"></div>
    <select name="status" aria-label="Status"><option value="">All meetings</option>@foreach(['upcoming' => 'Upcoming', 'due' => 'Minutes not shared yet', 'shared' => 'Minutes shared', 'cancelled' => 'Cancelled'] as $key => $label)<option value="{{ $key }}" @selected(request('status') === $key)>{{ $label }}</option>@endforeach</select>
    <select name="type" aria-label="Type"><option value="">All types</option>@foreach(\App\Models\StaffMeeting::TYPES as $t)<option @selected(request('type') === $t)>{{ $t }}</option>@endforeach</select>
    <button class="btn btn-primary btn-sm">Apply</button><a href="{{ route('admin.meetings.index') }}" class="btn btn-outline btn-sm">Reset</a>
</form>
<div class="admin-table-wrap"><table class="admin-table">
<thead><tr><th>Meeting</th><th>Date</th><th>Place</th><th>Chair</th><th>Minute taker</th><th>Invited</th><th>Status</th></tr></thead>
<tbody>
@forelse($meetings as $m)
@php [$state, $style] = $m->state(); @endphp
<tr>
    <td><a href="{{ route('admin.meetings.show', $m) }}"><strong>{{ $m->title }}</strong></a>@if($m->locks_calendar) <i class="fas fa-lock" title="Calendars locked" aria-label="Calendars locked" style="color:#667085;font-size:.8em"></i>@endif<small class="admin-cell-hint">{{ $m->type }}{{ $m->isRepeating() ? ' · '.$m->repeatLabel() : '' }}</small></td>
    <td style="white-space:nowrap">{{ $m->starts_at->format('d M Y, H:i') }}</td>
    <td>{{ $m->venue ?: 'Online' }}</td>
    <td>{{ $m->chair?->name ?? '-' }}</td>
    <td>{{ $m->secretary?->name ?? '-' }}</td>
    <td>{{ $m->attendees_count }}</td>
    <td><span class="status-chip" style="{{ $style }}">{{ $state }}</span></td>
</tr>
@empty
<tr><td colspan="7"><div class="admin-empty">No meetings to show.</div></td></tr>
@endforelse
</tbody></table></div>
<div class="admin-pagination">{{ $meetings->links() }}</div>
</div>
@if($canManage)@include('admin.meetings._modal', ['meeting' => null])@endif
@endsection
