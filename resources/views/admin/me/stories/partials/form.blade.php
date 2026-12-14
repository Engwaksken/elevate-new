{{-- Success story fields. Expects $story (or null), $programmes, $projects, $cohorts, $courses, $prefix. --}}
@php($v = fn ($field, $default = null) => old($field, $story?->{$field} ?? $default))
<div class="form-group"><label for="{{ $prefix }}-title">Story title *</label><input id="{{ $prefix }}-title" name="title" required maxlength="200" value="{{ $v('title') }}" placeholder="e.g. From unemployed to running a tailoring business"></div>
<div style="display:grid;grid-template-columns:1fr 1fr;gap:10px">
    <div class="form-group"><label for="{{ $prefix }}-name">Participant name</label><input id="{{ $prefix }}-name" name="participant_name" maxlength="150" value="{{ $v('participant_name') }}"></div>
    <div class="form-group"><label for="{{ $prefix }}-date">Date of the story</label><input id="{{ $prefix }}-date" type="date" name="story_date" max="{{ now()->toDateString() }}" value="{{ $story?->story_date?->toDateString() ?? old('story_date', now()->toDateString()) }}"></div>
    <div class="form-group"><label for="{{ $prefix }}-programme">Programme</label><select id="{{ $prefix }}-programme" name="programme_id"><option value="">—</option>@foreach($programmes as $id => $name)<option value="{{ $id }}" @selected((int) $v('programme_id') === $id)>{{ $name }}</option>@endforeach</select></div>
    <div class="form-group"><label for="{{ $prefix }}-project">Project</label><select id="{{ $prefix }}-project" name="project_id"><option value="">—</option>@foreach($projects as $id => $name)<option value="{{ $id }}" @selected((int) $v('project_id') === $id)>{{ $name }}</option>@endforeach</select></div>
    <div class="form-group"><label for="{{ $prefix }}-cohort">Cohort</label><select id="{{ $prefix }}-cohort" name="cohort_id"><option value="">—</option>@foreach($cohorts as $id => $name)<option value="{{ $id }}" @selected((int) $v('cohort_id') === $id)>{{ $name }}</option>@endforeach</select></div>
    <div class="form-group"><label for="{{ $prefix }}-course">Course</label><select id="{{ $prefix }}-course" name="course_id"><option value="">—</option>@foreach($courses as $id => $name)<option value="{{ $id }}" @selected((int) $v('course_id') === $id)>{{ $name }}</option>@endforeach</select></div>
</div>
<div class="form-group"><label for="{{ $prefix }}-location">Location</label><input id="{{ $prefix }}-location" name="location" maxlength="150" value="{{ $v('location') }}"></div>
<div class="form-group"><label for="{{ $prefix }}-summary">One-line summary</label><input id="{{ $prefix }}-summary" name="summary" maxlength="1000" value="{{ $v('summary') }}"></div>
<div class="form-group"><label for="{{ $prefix }}-before">Situation before</label><textarea id="{{ $prefix }}-before" name="before_situation" rows="3">{{ $v('before_situation') }}</textarea></div>
<div class="form-group"><label for="{{ $prefix }}-support">Support received</label><textarea id="{{ $prefix }}-support" name="support_received" rows="3">{{ $v('support_received') }}</textarea></div>
<div class="form-group"><label for="{{ $prefix }}-change">Change achieved *</label><textarea id="{{ $prefix }}-change" name="change_achieved" rows="4" required>{{ $v('change_achieved') }}</textarea></div>
<div class="form-group"><label for="{{ $prefix }}-quote">Quote from the participant</label><textarea id="{{ $prefix }}-quote" name="quote" rows="2">{{ $v('quote') }}</textarea></div>
<fieldset style="border:1px solid #e4e7ec;border-radius:10px;padding:10px 12px">
    <legend style="font-weight:600;padding:0 6px">Consent</legend>
    <label style="display:flex;gap:8px;align-items:flex-start"><input type="hidden" name="consent_obtained" value="0"><input type="checkbox" name="consent_obtained" value="1" @checked($v('consent_obtained'))> The participant agreed, in writing or recorded, that their story may be used.</label>
    <div style="display:grid;grid-template-columns:1fr 1fr;gap:10px;margin-top:8px">
        <div class="form-group"><label for="{{ $prefix }}-cdate">Consent date</label><input id="{{ $prefix }}-cdate" type="date" name="consent_date" max="{{ now()->toDateString() }}" value="{{ $story?->consent_date?->toDateString() ?? old('consent_date') }}"></div>
        <div class="form-group"><label for="{{ $prefix }}-scope">May be used in</label><select id="{{ $prefix }}-scope" name="consent_scope">@foreach(\App\Models\SuccessStory::CONSENT_SCOPES as $key => $label)<option value="{{ $key }}" @selected($v('consent_scope', 'internal') === $key)>{{ $label }}</option>@endforeach</select></div>
    </div>
    <label style="display:flex;gap:8px;align-items:flex-start"><input type="hidden" name="anonymise" value="0"><input type="checkbox" name="anonymise" value="1" @checked($v('anonymise'))> Withhold the participant's name in reports.</label>
    <small style="color:#667085">Only approved stories with consent appear in reports.</small>
</fieldset>
