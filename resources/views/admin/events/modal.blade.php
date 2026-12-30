<div class="eh-modal" id="{{ $id }}" aria-hidden="true"><div class="eh-modal-dialog eh-modal-lg">
<div class="eh-modal-header"><div><h2>{{ $title }}</h2><p>Complete the event details.</p></div><button type="button" class="eh-modal-close" data-modal-close><i class="fas fa-xmark"></i></button></div>
<form method="POST" action="{{ $action }}">@csrf @if($method==='PUT') @method('PUT') @endif
@php
$eventFormTabs = [
    'details' => ['label' => 'Details', 'icon' => 'fa-circle-info', 'fields' => ['title', 'event_type', 'delivery_mode', 'description']],
    'schedule' => ['label' => 'Schedule & Venue', 'icon' => 'fa-calendar-days', 'fields' => ['starts_at', 'ends_at', 'venue', 'district', 'meeting_url', 'capacity']],
    'audience' => ['label' => 'Audience & Publishing', 'icon' => 'fa-users', 'fields' => ['programme_id', 'project_id', 'cohort_id', 'course_id', 'registration_required', 'is_published']],
];
if ($method === 'POST') {
    $eventFormTabs['invite'] = ['label' => 'Invite People', 'icon' => 'fa-envelope-open-text', 'fields' => ['invitee_ids', 'invitee_ids.*', 'invitation_note']];
}
@endphp
<div class="eh-modal-body">
<x-form-tabs id="{{ $id }}-tabs" label="Event details" :tabs="$eventFormTabs">
<x-form-tab name="details"><div class="modal-grid">
<div class="form-group full"><label>Event Title *</label><input name="title" value="{{ $event->title }}" required placeholder="e.g. Digital Skills Career Fair"><small class="form-hint">Required. Use a clear participant-facing event name.</small></div>
<div class="form-group"><label>Event Type *</label><select name="event_type">@foreach(['training','workshop','webinar','meeting','mentorship','career_fair','community','other'] as $type)<option value="{{ $type }}" @selected(($event->event_type ?: 'training')===$type)>{{ ucwords(str_replace('_',' ',$type)) }}</option>@endforeach</select></div>
<div class="form-group"><label>Delivery Mode *</label><select name="delivery_mode">@foreach(['physical','online','hybrid'] as $mode)<option value="{{ $mode }}" @selected(($event->delivery_mode ?: 'physical')===$mode)>{{ ucfirst($mode) }}</option>@endforeach</select></div>
<div class="form-group full"><label>Description</label><textarea name="description" rows="5" placeholder="Describe the event purpose, target audience and expected outcomes...">{{ $event->description }}</textarea></div>
</div></x-form-tab>
<x-form-tab name="schedule"><div class="modal-grid">
<div class="form-group"><label>Starts At *</label><input type="datetime-local" name="starts_at" value="{{ $event->starts_at?->format('Y-m-d\TH:i') }}" required></div>
<div class="form-group"><label>Ends At</label><input type="datetime-local" name="ends_at" value="{{ $event->ends_at?->format('Y-m-d\TH:i') }}"></div>
<div class="form-group"><label>Venue</label><input name="venue" value="{{ $event->venue }}" placeholder="e.g. WITU Innovation Hub"></div>
<div class="form-group"><label>District</label><input name="district" value="{{ $event->district }}" placeholder="e.g. Kampala"></div>
<div class="form-group"><label>Meeting URL</label><input type="url" name="meeting_url" value="{{ $event->meeting_url }}" placeholder="https://..."></div>
<div class="form-group"><label>Capacity</label><input type="number" min="1" name="capacity" value="{{ $event->capacity }}" placeholder="e.g. 100"></div>
</div></x-form-tab>
<x-form-tab name="audience"><div class="modal-grid">
<div class="form-group"><label>Programme</label><select name="programme_id" data-programme-select><option value="">From the cohort or course</option>@foreach($programmes as $x)<option value="{{ $x->id }}" @selected((string)$event->programme_id===(string)$x->id)>{{ $x->name }}</option>@endforeach</select><small class="form-hint">Decides which certificate design is used.</small></div>
<div class="form-group"><label>Project</label><select name="project_id" data-project-select><option value="">None</option>@foreach($projects as $x)<option value="{{ $x->id }}" data-programme="{{ $x->programme_id }}" @selected((string)$event->project_id===(string)$x->id)>{{ $x->name }}</option>@endforeach</select></div>
<div class="form-group"><label>Cohort</label><select name="cohort_id"><option value="">All / None</option>@foreach($cohorts as $cohort)<option value="{{ $cohort->id }}" @selected((string)$event->cohort_id===(string)$cohort->id)>{{ $cohort->name }}</option>@endforeach</select></div>
<div class="form-group"><label>Course</label><select name="course_id"><option value="">None</option>@foreach($courses as $course)<option value="{{ $course->id }}" @selected((string)$event->course_id===(string)$course->id)>{{ $course->title }}</option>@endforeach</select></div>
<div class="form-group full"><div class="eh-choice-grid"><label class="eh-choice-card"><input type="checkbox" name="registration_required" value="1" @checked($event->exists ? $event->registration_required : true)><span class="eh-choice-card__text">Registration required</span></label><label class="eh-choice-card"><input type="checkbox" name="is_published" value="1" @checked($event->is_published)><span class="eh-choice-card__text">Publish event</span></label></div></div>
</div></x-form-tab>
@if($method === 'POST')
<x-form-tab name="invite"><div class="modal-grid">
<div class="form-group full"><label>Invite staff, participants, mentors or employers</label>
<x-people-picker id="{{ $id }}-invitees" name="invitee_ids" :source="route('admin.events.people')" :groups="\App\Services\EventInvitationService::TYPE_GROUPS" placeholder="Search people by name or email, or add a whole group above…" />
<small class="form-hint">Optional. Each person gets an in-app notification and an email with the event details. You can invite more people later from the event page.</small></div>
<div class="form-group full"><label>Personal note</label><textarea name="invitation_note" rows="3" maxlength="2000" placeholder="e.g. We would love you to share your experience with the cohort.">{{ old('invitation_note') }}</textarea></div>
</div></x-form-tab>
@endif
</x-form-tabs>
</div><div class="eh-modal-footer"><button type="button" class="btn btn-outline" data-modal-close>Cancel</button><button class="btn btn-primary">{{ $method==='POST' ? 'Create Event':'Save Changes' }}</button></div></form></div></div>