@extends('layouts.admin')
@section('title','Meeting room booking | ElevateHer360 Administration')
@section('content')
@php
    use App\Models\RoomBooking;
    $bookable = $rooms->where('status', 'Available');
    $span = fn ($b) => $b->starts_at->isSameDay($b->ends_at) ? $b->starts_at->format('H:i').' to '.$b->ends_at->format('H:i') : $b->starts_at->format('D H:i').' to '.$b->ends_at->format('D d M, H:i');
    $again = $errors->any() && old('_modal') === 'room-book';
    // A new booking starts at the next full hour today, or at 09:00 on another day.
    $start = $day->isToday() ? now()->addHour()->startOfHour() : $day->copy()->setTime(9, 0);
    $o = fn ($f, $d = null) => $again ? old($f) : ($edit ? ($edit->{$f} instanceof \DateTimeInterface ? $edit->{$f}->format('Y-m-d\TH:i') : $edit->{$f}) : $d);
    $go = fn ($date) => route('admin.rooms.index', array_filter(['date' => $date->toDateString(), 'who' => request('who'), 'room' => request('room')]));
@endphp
@if(\App\Support\AdministrationAccess::views($me))@include('admin.administration._nav', ['section' => 'facilities'])@endif
<div class="admin-page-header"><div><span class="admin-eyebrow">Meeting facilities</span><h1>Meeting room booking</h1><p>See which rooms are free and book one.</p></div>
    <div class="admin-page-actions">@if($bookable->isNotEmpty())<button type="button" class="btn btn-primary" data-modal-open="room-book"><i class="fas fa-plus" aria-hidden="true"></i> Book a room</button>@endif</div></div>
@if($rooms->isEmpty())
<div class="admin-panel"><div class="admin-empty">No rooms have been added yet. @if($keepsRooms)<a href="{{ route('admin.administration.registers.index', 'meeting_rooms') }}">Add your meeting rooms</a> first.@else Ask the operations team to add them.@endif</div></div>
@else
<section class="admin-panel executive-section">
    <div class="admin-panel-head" style="display:flex;justify-content:space-between;align-items:center;gap:12px;flex-wrap:wrap"><div><h2>{{ $day->isToday() ? 'Today, ' : '' }}{{ $day->format('l d F Y') }}</h2></div>
        <div style="display:flex;gap:8px;align-items:center;flex-wrap:wrap">
            <a class="btn btn-outline btn-sm" href="{{ $go($day->copy()->subDay()) }}" aria-label="Day before">&larr;</a>
            <form method="GET" data-auto-filter><input type="date" name="date" value="{{ $day->toDateString() }}" aria-label="Choose a date" onchange="this.form.submit()"></form>
            <a class="btn btn-outline btn-sm" href="{{ $go($day->copy()->addDay()) }}" aria-label="Day after">&rarr;</a>
            @unless($day->isToday())<a class="btn btn-outline btn-sm" href="{{ $go(today()) }}">Today</a>@endunless
        </div></div>
    <div class="od-split" style="margin:0">
        @foreach($rooms as $room)
        @php $slots = $today[$room->id] ?? collect(); $busy = $slots->first(fn ($b) => $b->starts_at->lte(now()) && $b->ends_at->gt(now())); $open = $room->status === 'Available'; @endphp
        <div class="rb-room"><h3>{{ $room->title }}
            @if(! $open)<span class="status-chip" style="background:#f2f4f7;color:#475467">Not available</span>
            @elseif($day->isToday())<span class="status-chip" style="{{ $busy ? 'background:#fee4e2;color:#b42318' : 'background:#dcfae6;color:#05603a' }}">{{ $busy ? 'In use now' : 'Free now' }}</span>@endif</h3>
            <small class="admin-cell-hint">{{ collect([$room->building?->title, $room->branch?->name, ! empty($room->data['capacity']) ? 'holds '.\App\Models\StockItem::quantity($room->data['capacity']) : null, $room->data['equipment'] ?? null])->filter()->join(' · ') }}</small>
            <ul>@forelse($slots as $b)<li><span><strong>{{ $span($b) }}</strong></span><span style="text-align:right">{{ $b->titleFor($me, $visible) }}<small class="admin-cell-hint">{{ $b->booker?->name ?? 'Former staff member' }}</small></span></li>@empty<li>{{ $open ? 'Free all day.' : 'No bookings.' }}</li>@endforelse</ul></div>
        @endforeach
    </div>
</section>
<section class="admin-panel">
    <div class="admin-panel-head" style="display:flex;justify-content:space-between;align-items:center;gap:12px;flex-wrap:wrap"><div><h2>Coming up</h2></div><x-export-buttons /></div>
    <form method="GET" class="admin-toolbar" data-auto-filter><input type="hidden" name="date" value="{{ $day->toDateString() }}">
        <select name="who" aria-label="Whose bookings"><option value="">All bookings</option><option value="mine" @selected($mine)>My bookings</option></select>
        <select name="room" aria-label="Room"><option value="">All rooms</option>@foreach($rooms as $room)<option value="{{ $room->id }}" @selected((int) request('room') === $room->id)>{{ RoomBooking::roomName($room) }}</option>@endforeach</select>
        <button class="btn btn-primary btn-sm">Apply</button></form>
    <div class="admin-table-wrap"><table class="admin-table"><thead><tr><th>Booked for</th><th>When</th><th>Room</th><th>Booked by</th><th class="table-actions">Actions</th></tr></thead><tbody>
    @forelse($bookings as $b)
    <tr><td><strong>{{ $b->titleFor($me, $visible) }}</strong>@if($b->people)<small class="admin-cell-hint">{{ $b->people }} people</small>@endif @if($b->notes && $b->canChange($me))<small class="admin-cell-hint">{{ $b->notes }}</small>@endif</td>
        <td><a href="{{ $go($b->starts_at) }}">{{ $b->starts_at->format('D d M Y') }}</a><small class="admin-cell-hint">{{ $span($b) }}</small></td>
        <td>{{ RoomBooking::roomName($b->room) }}</td><td>{{ $b->booker?->name ?? 'Former staff member' }}</td>
        <td class="table-actions">@if($b->canChange($me))<div style="display:flex;gap:6px;flex-wrap:wrap"><a class="btn btn-outline btn-sm" href="{{ request()->fullUrlWithQuery(['edit' => $b->id]) }}">Change</a><button type="button" class="btn btn-outline btn-sm" data-modal-open="room-cancel-{{ $b->id }}">Cancel</button></div>
            @elseif($b->staff_meeting_id && in_array((int) $b->staff_meeting_id, $visible, true))<a class="btn btn-outline btn-sm" href="{{ route('admin.meetings.show', $b->staff_meeting_id) }}">Open meeting</a>@endif</td></tr>
    @empty<tr><td colspan="5"><div class="admin-empty">No bookings coming up.</div></td></tr>@endforelse
    </tbody></table></div>
    <div class="admin-pagination">{{ $bookings->links() }}</div>
</section>

@php $editing = $again && old('booking_id') ? (int) old('booking_id') : $edit?->id; $choices = $edit && ! $bookable->contains('id', $edit->room_id) ? $bookable->concat($rooms->where('id', $edit->room_id)) : $bookable; @endphp
<div class="eh-modal" id="room-book" aria-hidden="true" role="dialog" aria-modal="true" aria-labelledby="room-book-h" @if($again || $edit) data-modal-autoopen @endif><div class="eh-modal-dialog">
<div class="eh-modal-header"><div><h2 id="room-book-h">{{ $editing ? 'Change booking' : 'Book a room' }}</h2><p>All staff can see what the room is booked for.</p></div><button type="button" class="eh-modal-close" data-modal-close aria-label="Close"><i class="fas fa-xmark" aria-hidden="true"></i></button></div>
<form method="POST" action="{{ $editing ? route('admin.rooms.update', $editing) : route('admin.rooms.store') }}">@csrf @if($editing) @method('PUT')<input type="hidden" name="booking_id" value="{{ $editing }}">@endif<input type="hidden" name="_modal" value="room-book">
<div class="eh-modal-body">
@if($again)<div class="icm-notice" role="alert"><span>{{ $errors->first() }}</span></div>@endif
<div class="modal-grid">
    <div class="form-group full"><label for="rb-r">Room *</label><select id="rb-r" name="room_id" required><option value="">Choose...</option>@foreach($choices as $room)<option value="{{ $room->id }}" @selected((int) $o('room_id') === $room->id)>{{ RoomBooking::roomName($room) }}{{ ! empty($room->data['capacity']) ? ' (holds '.\App\Models\StockItem::quantity($room->data['capacity']).')' : '' }}</option>@endforeach</select></div>
    <div class="form-group full"><label for="rb-t">What it is for *</label><input id="rb-t" name="title" value="{{ $o('title') }}" maxlength="255" required></div>
    <div class="form-group"><label for="rb-s">Starts *</label><input id="rb-s" type="datetime-local" name="starts_at" value="{{ $o('starts_at', $start->format('Y-m-d\TH:i')) }}" required></div>
    <div class="form-group"><label for="rb-e">Ends *</label><input id="rb-e" type="datetime-local" name="ends_at" value="{{ $o('ends_at', $start->copy()->addHour()->format('Y-m-d\TH:i')) }}" required></div>
    <div class="form-group"><label for="rb-p">Number of people</label><input id="rb-p" type="number" min="1" name="people" value="{{ $o('people') }}"></div>
    @unless($editing)<div class="form-group"><label for="rb-w">Repeat</label><select id="rb-w" name="weeks"><option value="1">Once</option>@foreach(range(2, 12) as $w)<option value="{{ $w }}" @selected((int) $o('weeks') === $w)>Every week for {{ $w }} weeks</option>@endforeach</select></div>@endunless
    <div class="form-group full"><label for="rb-n">Notes</label><textarea id="rb-n" name="notes" rows="2" maxlength="1000" placeholder="e.g. projector, tea for 10">{{ $o('notes') }}</textarea></div>
</div></div>
<div class="eh-modal-footer"><button type="button" class="btn btn-outline" data-modal-close>Back</button><button class="btn btn-primary">{{ $editing ? 'Save' : 'Book' }}</button></div>
</form></div></div>
@foreach($bookings as $b)
@continue(! $b->canChange($me))
@php $id = 'room-cancel-'.$b->id; $own = (int) $b->booked_by === (int) $me->id; $failed = $errors->any() && old('_modal') === $id; @endphp
<div class="eh-modal" id="{{ $id }}" aria-hidden="true" role="dialog" aria-modal="true" aria-labelledby="{{ $id }}-h" @if($failed) data-modal-autoopen @endif><div class="eh-modal-dialog">
<div class="eh-modal-header"><div><h2 id="{{ $id }}-h">Cancel this booking?</h2><p>{{ $b->title }}, {{ $b->starts_at->format('D d M Y, H:i') }}</p></div><button type="button" class="eh-modal-close" data-modal-close aria-label="Close"><i class="fas fa-xmark" aria-hidden="true"></i></button></div>
<form method="POST" action="{{ route('admin.rooms.cancel', $b) }}">@csrf<input type="hidden" name="_modal" value="{{ $id }}"><div class="eh-modal-body">@if($failed)<div class="icm-notice" role="alert"><span>{{ $errors->first() }}</span></div>@endif
<div class="form-group"><label for="{{ $id }}-x">Reason{{ $own ? '' : ' *' }}</label><textarea id="{{ $id }}-x" name="cancel_reason" rows="2" maxlength="500" @required(! $own)></textarea>@unless($own)<small class="form-hint">{{ $b->booker?->name ?? 'The person who booked it' }} is told.</small>@endunless</div></div>
<div class="eh-modal-footer"><button type="button" class="btn btn-outline" data-modal-close>Keep it</button><button class="btn btn-primary">Cancel booking</button></div></form></div></div>
@endforeach
@endif
@include('admin.operations._style')
<style>.rb-room{border:1px solid var(--ad-border,#e4e7ec);border-radius:12px;padding:14px}.rb-room h3{display:flex;justify-content:space-between;align-items:center;gap:8px;margin:0 0 2px;font-size:1rem}.rb-room ul{margin-top:8px}</style>
@endsection
