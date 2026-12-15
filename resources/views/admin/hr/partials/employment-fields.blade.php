{{--
    Employment type and job title (position) for employee forms.
    Expects $positions; optional $employee and $id (prefix for element ids).
    Job title offers "New job title..." which adds the title to the list on save.
--}}
@php
    $efId = $id ?? 'employment-'.\Illuminate\Support\Str::random(6);
    // Edit forms (one per employee on the page) show the saved values; the add form keeps what was typed.
    $efType = (string) ($employee ? $employee->employment_type : old('employment_type', ''));
    $efTypes = \App\Support\HrOptions::EMPLOYMENT_TYPES;
    $efPosition = $employee ? $employee->position_id : old('position_id');
    $efNew = (string) $efPosition === 'new';
    // A deactivated title someone still holds stays selectable, so saving keeps it.
    $efInactive = $employee?->position_id && ! $positions->contains('id', $employee->position_id)
        ? \App\Models\Position::find($employee->position_id) : null;
@endphp
<div class="form-group"><label for="{{ $efId }}-type">Employment type</label>
    <select id="{{ $efId }}-type" name="employment_type">
        <option value="">Select type</option>
        @foreach($efTypes as $type)<option value="{{ $type }}" @selected($efType === $type)>{{ $type }}</option>@endforeach
        @if($efType !== '' && ! in_array($efType, $efTypes, true))<option value="{{ $efType }}" selected>{{ $efType }} (current)</option>@endif
    </select>
</div>
<div class="form-group" data-position-field><label for="{{ $efId }}-position">Job title</label>
    <select id="{{ $efId }}-position" name="position_id" data-position-select>
        <option value="">None</option>
        @foreach($positions as $p)<option value="{{ $p->id }}" @selected((string) $efPosition === (string) $p->id)>{{ $p->title }}</option>@endforeach
        @if($efInactive)<option value="{{ $efInactive->id }}" selected>{{ $efInactive->title }} (inactive)</option>@endif
        <option value="new" @selected($efNew)>+ New job title...</option>
    </select>
    <input name="new_position_title" value="{{ $employee ? '' : old('new_position_title') }}" maxlength="150" placeholder="e.g. M&amp;E Officer" aria-label="New job title" data-position-new style="margin-top:8px;{{ $efNew ? '' : 'display:none' }}" @if($efNew) required @endif>
    <small class="form-hint">The person's post, e.g. Programme Officer. Left as None, it is filled from their role (HR gives HR Officer). A new title is added to the list for everyone.@if(auth()->user()?->hasAnyPermission(['hr.manage', 'employees.manage'])) <a href="{{ route('admin.hr.job-titles.index') }}">Manage job titles</a>@endif</small>
</div>
@once
<script>
document.addEventListener('change', (event) => {
    const select = event.target.closest('[data-position-select]');
    if (!select) return;
    const input = select.closest('[data-position-field]').querySelector('[data-position-new]');
    const show = select.value === 'new';
    input.style.display = show ? '' : 'none';
    input.required = show;
    if (show) input.focus();
});
</script>
@endonce
