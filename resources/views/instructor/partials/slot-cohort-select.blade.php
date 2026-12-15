{{--
    "For" on timetable sessions and assessments: the whole course, or one of its cohorts.
    Params: $course, $selected (?int), $id, $hint (optional)
--}}
@php
    $scsCohorts = $course->cohorts()->orderBy('name')->get(['cohorts.id', 'cohorts.name', 'cohorts.status']);
    $scsSelected = $selected ?? null;
@endphp
<div>
    <label for="{{ $id }}">For</label>
    <select id="{{ $id }}" name="cohort_id">
        <option value="">Whole course (every group)</option>
        @foreach($scsCohorts as $cohort)
            <option value="{{ $cohort->id }}" @selected((int) $scsSelected === (int) $cohort->id)>Only {{ $cohort->name }}{{ in_array($cohort->status, ['completed', 'cancelled'], true) ? ' ('.$cohort->status.')' : '' }}</option>
        @endforeach
    </select>
    <small class="icm-muted">{{ $hint ?? 'Participants only see what is for the whole course or their own group.' }}</small>
</div>
