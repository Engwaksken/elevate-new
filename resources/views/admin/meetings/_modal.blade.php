{{-- Schedule or edit a meeting. $meeting is null when adding. --}}
@php
    $useOld = $errors->any() && old('_modal') === 'meetingForm';
    $v = fn (string $f, $default = null) => $useOld ? old($f) : ($meeting?->{$f} ?? $default);
    $time = fn (string $f) => $useOld ? old($f) : $meeting?->{$f}?->format('Y-m-d\TH:i');
    $people = \App\Support\OperationsAccess::staff()->get(['id', 'name'])->concat(collect([$meeting?->chair, $meeting?->secretary])->filter())->unique('id')->sortBy('name');
    $invited = $useOld ? \App\Support\OperationsAccess::staff()->whereIn('id', array_filter((array) old('attendee_ids'), 'is_numeric'))->get(['id', 'name']) : ($meeting?->attendees ?? collect());
    $booked = \App\Models\RoomBooking::ready() ? $meeting?->booking : null;
    $rooms = \App\Models\RoomBooking::ready() ? \App\Models\RoomBooking::rooms()->where(fn ($q) => $q->where('status', 'Available')->orWhere('id', $booked?->room_id))->get() : collect();
@endphp
<div class="eh-modal" id="meetingForm" aria-hidden="true" role="dialog" aria-modal="true" aria-labelledby="meetingForm-title" @if($useOld) data-modal-autoopen @endif><div class="eh-modal-dialog eh-modal-lg">
<div class="eh-modal-header"><div><h2 id="meetingForm-title">{{ $meeting ? 'Edit meeting' : 'New meeting' }}</h2><p>{{ $meeting ? 'Staff are told if the time or place changes.' : 'Everyone invited is told. Use a past date to record a meeting already held.' }}</p></div><button type="button" class="eh-modal-close" data-modal-close aria-label="Close"><i class="fas fa-xmark" aria-hidden="true"></i></button></div>
<form method="POST" action="{{ $meeting ? route('admin.meetings.update', $meeting) : route('admin.meetings.store') }}">@csrf @if($meeting) @method('PUT') @endif
<input type="hidden" name="_modal" value="meetingForm">
<div class="eh-modal-body">
@if($useOld)<div class="icm-notice" role="alert"><span><i class="fas fa-triangle-exclamation" aria-hidden="true"></i> {{ $errors->first() }}</span></div>@endif
<div class="modal-grid">
    <div class="form-group full"><label for="mt-title">Meeting *</label><input id="mt-title" name="title" value="{{ $v('title') }}" maxlength="255" required placeholder="e.g. Monthly staff meeting"></div>
    <div class="form-group"><label for="mt-type">Type *</label><select id="mt-type" name="type" required>@foreach(\App\Models\StaffMeeting::TYPES as $t)<option @selected($v('type') === $t)>{{ $t }}</option>@endforeach</select></div>
    <div class="form-group"><label for="mt-venue">Venue</label><input id="mt-venue" name="venue" value="{{ $v('venue') }}" maxlength="255"></div>
    @if($rooms->isNotEmpty())
    <div class="form-group full"><label for="mt-room">Meeting room</label><select id="mt-room" name="room_id"><option value="">No room needed</option>@foreach($rooms as $room)<option value="{{ $room->id }}" @selected((int) ($useOld ? old('room_id') : $booked?->room_id) === $room->id)>{{ \App\Models\RoomBooking::roomName($room) }}{{ ! empty($room->data['capacity']) ? ' (holds '.\App\Models\StockItem::quantity($room->data['capacity']).')' : '' }}</option>@endforeach</select><small class="form-hint">Books the room and fills in the venue. Needs an end time.</small></div>
    @endif
    <div class="form-group"><label for="mt-start">Starts *</label><input id="mt-start" type="datetime-local" name="starts_at" value="{{ $time('starts_at') }}" required></div>
    <div class="form-group"><label for="mt-end">Ends</label><input id="mt-end" type="datetime-local" name="ends_at" value="{{ $time('ends_at') }}"></div>
    @if($meeting)
        @if($meeting->isRepeating())
        <div class="form-group full"><label for="mt-scope">Change</label><select id="mt-scope" name="scope"><option value="one" @selected(($useOld ? old('scope') : 'one') === 'one')>This meeting only</option><option value="following" @selected($useOld && old('scope') === 'following')>This and the later meetings in the series</option></select><small class="form-hint">{{ $meeting->repeatLabel() }}. Later meetings keep their own date and take the new time.</small></div>
        @endif
    @else
    <fieldset class="form-group full mt-repeat" style="border:1px solid #eaecf0;border-radius:10px;padding:12px 14px;margin:0">
        <legend style="font-weight:600;padding:0 6px;font-size:.9rem">Repeats</legend>
        <label style="display:flex;gap:8px;align-items:center;font-weight:500"><input type="checkbox" name="repeats" value="1" id="mt-repeats" @checked($useOld && old('repeats'))> Repeat every week on these days</label>
        <div class="mt-repeat-days" role="group" aria-label="Days of the week" style="display:flex;flex-wrap:wrap;gap:6px;margin:10px 0">
            @foreach(\App\Models\StaffMeeting::DAYS as $num => $day)
            <label style="display:inline-flex;align-items:center;gap:5px;border:1px solid #d0d5dd;border-radius:999px;padding:4px 12px;font-weight:500;cursor:pointer"><input type="checkbox" name="repeat_days[]" value="{{ $num }}" @checked($useOld && in_array((string) $num, (array) old('repeat_days'), true))> {{ $day }}</label>
            @endforeach
        </div>
        <label for="mt-until" style="font-weight:500">Last date</label>
        <input id="mt-until" type="date" name="repeat_until" value="{{ $useOld ? old('repeat_until') : '' }}" max="{{ now()->addDays(\App\Models\StaffMeeting::MAX_REPEAT_DAYS)->toDateString() }}">
        <small class="form-hint">Each date becomes its own meeting with its own minutes and room booking. Up to {{ \App\Models\StaffMeeting::MAX_REPEATS }} dates, within a year.</small>
    </fieldset>
    @endif
    <div class="form-group full"><label style="display:flex;gap:8px;align-items:flex-start;font-weight:500"><input type="checkbox" name="locks_calendar" value="1" style="margin-top:3px" @checked($useOld ? old('locks_calendar') : $meeting?->locks_calendar)> <span>Lock the calendars of the staff invited<small class="form-hint" style="display:block">Nobody can put them in another meeting at this time. It shows as locked on their calendar.</small></span></label></div>
    <div class="form-group full"><label for="mt-link">Online link</label><input id="mt-link" type="url" name="meeting_link" value="{{ $v('meeting_link') }}" maxlength="500" placeholder="https://"><small class="form-hint">Add a room, a venue or an online link.</small></div>
    @foreach(['chair_user_id' => 'Chair', 'secretary_user_id' => 'Minute taker'] as $field => $label)
    <div class="form-group"><label for="mt-{{ $field }}">{{ $label }} *</label><select id="mt-{{ $field }}" name="{{ $field }}" required><option value="">Choose...</option>@foreach($people as $s)<option value="{{ $s->id }}" @selected((int) $v($field) === (int) $s->id)>{{ $s->name }}</option>@endforeach</select></div>
    @endforeach
    @if($useOld && $errors->has('on_leave'))
    <div class="form-group full"><label style="display:flex;gap:8px;align-items:center;font-weight:500;color:#93370d"><input type="checkbox" name="invite_on_leave" value="1"> Invite them anyway (they are told, and can read the minutes later)</label></div>
    @endif
    <div class="form-group full"><label>Staff invited *</label><x-people-picker id="meeting-people" name="attendee_ids" :required="true" :source="route('admin.meetings.people')" :groups="['staff' => 'All staff']" :selected="$invited" placeholder="Search staff by name or email..." /></div>
    <div class="form-group full"><label for="mt-agenda">Agenda</label><textarea id="mt-agenda" name="agenda" rows="5" maxlength="10000" placeholder="One item per line">{{ $v('agenda') }}</textarea></div>
</div></div>
<div class="eh-modal-footer"><button type="button" class="btn btn-outline" data-modal-close>Back</button><button class="btn btn-primary">{{ $meeting ? 'Save' : 'Save meeting' }}</button></div>
</form></div></div>
