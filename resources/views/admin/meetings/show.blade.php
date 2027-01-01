@extends('layouts.admin')
@section('title', $meeting->title.' | Staff meetings')
@section('content')
@php
    [$state, $style] = $meeting->state();
    $recording = $canRecord && ! $meeting->cancelled_at && $meeting->hasStarted();
    $minutesErrors = $errors->any() && ! old('_modal');
@endphp
@if($canManage)@include('admin.dashboard._tabs')@endif
<div class="admin-page-header"><div><span class="admin-eyebrow">Staff meeting · {{ $meeting->type }}</span><h1>{{ $meeting->title }}</h1><p>{{ $meeting->starts_at->format('l d F Y, H:i') }}@if($meeting->ends_at) to {{ $meeting->ends_at->format($meeting->ends_at->isSameDay($meeting->starts_at) ? 'H:i' : 'd F Y, H:i') }}@endif <span class="status-chip" style="{{ $style }}">{{ $state }}</span></p></div>
<div class="admin-page-actions">
    <a href="{{ route('admin.meetings.index') }}" class="btn btn-outline">All meetings</a>
    @if($canRead && filled($meeting->minutes))<x-export-buttons :formats="[]"><a href="{{ route('admin.meetings.pdf', $meeting) }}"><i class="fas fa-file-pdf" aria-hidden="true"></i> Export minutes (PDF)</a></x-export-buttons>@endif
    @if($canManage && ! $meeting->cancelled_at)
        @unless($meeting->hasMinutes())
            <form method="POST" action="{{ route('admin.meetings.cancel', $meeting) }}" onsubmit="return confirm('Cancel this meeting? Everyone invited is told if it has not started.')">@csrf<button class="btn btn-outline">Cancel meeting</button></form>
            @if($meeting->isRepeating() && $later->isNotEmpty())<form method="POST" action="{{ route('admin.meetings.cancel', $meeting) }}" onsubmit="return confirm('Cancel this meeting and the {{ $later->count() }} later ones in the series? Meetings that already have minutes stay.')">@csrf<input type="hidden" name="scope" value="following"><button class="btn btn-outline">Cancel this and later</button></form>@endif
        @endunless
        <button type="button" class="btn btn-primary" data-modal-open="meetingForm"><i class="fas fa-pen" aria-hidden="true"></i> Edit</button>
    @endif
    @if($canDelete)<form method="POST" action="{{ route('admin.meetings.destroy', $meeting) }}" onsubmit="return confirm('Delete this meeting and its minutes for good?')">@csrf @method('DELETE')<button class="btn btn-outline" style="color:#b42318">Delete</button></form>@endif
</div></div>

<div class="od-split">
    <section class="admin-panel">
        <div class="admin-panel-head"><div><h2>Details</h2></div></div>
        <ul>
            <li><span>Venue</span><strong>{{ $meeting->venue ?: 'Online' }}</strong></li>
            @if($meeting->meeting_link)<li><span>Online link</span><strong><a href="{{ $meeting->meeting_link }}" target="_blank" rel="noopener noreferrer">Join meeting</a></strong></li>@endif
            <li><span>Chair</span><strong>{{ $meeting->chair?->name ?? '-' }}</strong></li>
            <li><span>Minute taker</span><strong>{{ $meeting->secretary?->name ?? '-' }}</strong></li>
            @if($meeting->isRepeating())<li><span>Repeats</span><strong>{{ $meeting->repeatLabel() }}</strong></li>@endif
            @if($meeting->locks_calendar)<li><span>Calendars</span><strong><i class="fas fa-lock" aria-hidden="true"></i> Locked for everyone invited</strong></li>@endif
        </ul>
        @if($meeting->isRepeating() && $later->isNotEmpty())
        <p style="margin:12px 0 4px;font-weight:600">Next in the series</p>
        <ul>@foreach($later->take(5) as $next)<li><span><a href="{{ route('admin.meetings.show', $next) }}">{{ $next->starts_at->format('D d M Y, H:i') }}</a></span></li>@endforeach</ul>
        @if($later->count() > 5)<small class="admin-cell-hint">and {{ $later->count() - 5 }} more</small>@endif
        @endif
    </section>
    <section class="admin-panel">
        <div class="admin-panel-head"><div><h2>Agenda</h2></div></div>
        <p style="white-space:pre-line;margin:0">{{ $meeting->agenda ?: 'No agenda added.' }}</p>
    </section>
</div>

@if($recording)
<form method="POST" action="{{ route('admin.meetings.minutes', $meeting) }}" enctype="multipart/form-data" class="admin-panel executive-section" id="minutes">@csrf @method('PUT')
    <div class="admin-panel-head"><div><h2>Attendance and minutes</h2><p>{{ $meeting->minutes_shared_at ? 'Shared on '.$meeting->minutes_shared_at->format('d M Y, H:i').'. Changes you save show straight away.' : 'A draft is seen only by the chair, the minute taker and operations managers.' }}</p></div></div>
    @if($minutesErrors)<div class="alert alert-danger" role="alert">{{ $errors->first() }}</div>@endif
    <div class="admin-table-wrap" style="max-height:360px;overflow:auto"><table class="admin-table"><thead><tr><th>Staff member</th><th>Attendance</th></tr></thead><tbody>
    @foreach($meeting->attendees as $person)
        @php $chosen = $minutesErrors ? old('attendance.'.$person->id) : $person->pivot->attendance; @endphp
        <tr><td>{{ $person->name }}</td><td><select name="attendance[{{ $person->id }}]" aria-label="Attendance of {{ $person->name }}"><option value="">Not recorded</option>@foreach(\App\Models\StaffMeeting::ATTENDANCE as $key => $label)<option value="{{ $key }}" @selected($chosen === $key)>{{ $label }}</option>@endforeach</select></td></tr>
    @endforeach
    </tbody></table></div>
    <div class="form-group" style="margin-top:16px"><label for="mn-text">Minutes</label><textarea id="mn-text" name="minutes" rows="14" maxlength="100000" placeholder="What was discussed and decided. Add the actions below, so they can be followed up.">{{ $minutesErrors ? old('minutes') : $meeting->minutes }}</textarea></div>
    <div class="form-group"><label for="mn-file">Minutes files</label><x-many-files name="minutes_file" id="mn-file" accept=".pdf,.doc,.docx" /><small class="form-hint">Optional. You can choose several PDF or Word files, up to 10 MB each.@if($meeting->minutes_path) Now: <a href="{{ route('admin.meetings.file', $meeting) }}">{{ $meeting->minutes_name }}</a>@include('partials.more-files', ['record' => $meeting, 'url' => route('admin.meetings.file', $meeting)]). New files replace these.@endif</small></div>
    <div style="display:flex;gap:10px;flex-wrap:wrap;justify-content:flex-end">
        <button class="btn {{ $meeting->minutes_shared_at ? 'btn-primary' : 'btn-outline' }}">{{ $meeting->minutes_shared_at ? 'Save changes' : 'Save draft' }}</button>
        @unless($meeting->minutes_shared_at)<button class="btn btn-primary" name="share" value="1" onclick="return confirm('Share these minutes with everyone invited?')">Save and share</button>@endunless
    </div>
</form>
@else
<section class="admin-panel executive-section" id="minutes">
    <div class="admin-panel-head"><div><h2>Minutes</h2></div></div>
    @if($canRead)
        @if(filled($meeting->minutes))<div style="white-space:pre-line">{{ $meeting->minutes }}</div>@endif
        @if($meeting->minutes_path)<p><a href="{{ route('admin.meetings.file', $meeting) }}"><i class="fas fa-paperclip" aria-hidden="true"></i> {{ $meeting->minutes_name }}</a>@include('partials.more-files', ['record' => $meeting, 'url' => route('admin.meetings.file', $meeting)])</p>@endif
    @else
        <div class="admin-empty">{{ $meeting->cancelled_at ? 'This meeting was cancelled.' : ($meeting->hasStarted() ? 'The minutes have not been shared yet.' : 'Minutes can be added once the meeting has started.') }}</div>
    @endif
</section>
@endif

@if($canRecord || $canRead)
<section class="admin-panel executive-section" id="actions">
    <div class="admin-panel-head" style="display:flex;justify-content:space-between;align-items:center;gap:12px;flex-wrap:wrap"><div><h2>Actions</h2><p>Each one has an owner and a due date, and is reminded and escalated like other operations work.</p></div>
    @if($canRecord && ! $meeting->cancelled_at)<button type="button" class="btn btn-outline btn-sm" data-modal-open="new-action"><i class="fas fa-plus" aria-hidden="true"></i> Add action</button>@endif</div>
    <div class="admin-table-wrap"><table class="admin-table"><thead><tr><th>Action</th><th>Owner</th><th>Due</th><th>Status</th></tr></thead><tbody>
    @forelse($meeting->actions as $a)
    <tr><td>@if($canManage || in_array((int) auth()->id(), [(int) $a->owner_user_id, (int) $a->requester_user_id], true))<a href="{{ route('admin.operations.records.show', $a) }}">{{ $a->title }}</a>@else{{ $a->title }}@endif<small class="admin-cell-hint">{{ $a->reference }}</small></td><td>{{ $a->owner?->name ?? '-' }}</td><td>{{ $a->due_date->format('d M Y') }}</td><td>@include('admin.operations.records._status', ['label' => $a->statusLabel()])</td></tr>
    @empty<tr><td colspan="4"><div class="admin-empty">No actions recorded.</div></td></tr>@endforelse
    </tbody></table></div>
</section>
@endif

@unless($recording)
<section class="admin-panel executive-section">
    <div class="admin-panel-head"><div><h2>Staff invited ({{ $meeting->attendees->count() }})</h2></div></div>
    <div class="od-split" style="margin:0"><ul>@foreach($meeting->attendees as $person)<li><span>{{ $person->name }}</span>@if($canRead && $person->pivot->attendance)<strong>{{ \App\Models\StaffMeeting::ATTENDANCE[$person->pivot->attendance] ?? '' }}</strong>@endif</li>@endforeach</ul></div>
</section>
@endunless
@if($canManage && ! $meeting->cancelled_at)@include('admin.meetings._modal')@endif
@if($canRecord && ! $meeting->cancelled_at)@include('admin.operations.records._new', ['kinds' => ['action']])@endif
@include('admin.operations._style')
@endsection
