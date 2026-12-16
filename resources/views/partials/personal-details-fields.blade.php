{{--
    Gender, PWD status and type of impairment. Expects $profile (or null) and $id (unique prefix).
    $leaveHint: false where the person is not staff. $useOld: show what was typed after a validation error. $optionalType: people editing their own profile may leave the type out.
    Behaviour: resources/js/personal-details.js.
--}}
@php
    $pd = \App\Support\PersonalDetails::class;
    $useOld = $useOld ?? false;
    $optionalType = $optionalType ?? false;
    $pdGender = $useOld ? old('gender', $profile?->gender) : $profile?->gender;
    $pdIsPwd = (bool) ($useOld ? old('is_pwd', $profile?->is_pwd) : $profile?->is_pwd);
    $pdTypes = array_filter((array) ($useOld ? old('disability_types', $profile?->disability_types) : $profile?->disability_types));
    $pdOther = $useOld ? old('disability_other', $profile?->disability_other) : $profile?->disability_other;
    $pdOptions = $pd::IMPAIRMENTS + collect((array) $profile?->disability_types)->filter()->mapWithKeys(fn ($t) => [$t => $t])->all();
    $pdRequired = ! $optionalType && ! ($profile?->is_pwd && ! array_filter((array) $profile?->disability_types));
@endphp
<div class="form-group"><label for="{{ $id }}-gender">Gender</label>
    <select id="{{ $id }}-gender" name="gender"><option value="">Not recorded</option>@foreach($pd::GENDERS as $value => $label)<option value="{{ $value }}" @selected($pdGender === $value)>{{ $label }}</option>@endforeach</select>
    @if($leaveHint ?? true)<small class="form-hint">Staff see maternity or paternity leave according to their gender.</small>@endif
</div>
<div class="form-group"><label for="{{ $id }}-pwd">Person with disability (PWD)</label>
    <select id="{{ $id }}-pwd" name="is_pwd" data-pwd-select><option value="0" @selected(! $pdIsPwd)>No</option><option value="1" @selected($pdIsPwd)>Yes</option></select>
</div>
<div class="form-group full pwd-details" data-pwd-details @unless($pdIsPwd) hidden @endunless>
    <fieldset @if($pdRequired) data-pwd-required @endif @disabled(! $pdIsPwd)>
        <legend>Type of impairment{{ $optionalType ? ' (optional)' : ' *' }}</legend>
        <input type="hidden" name="disability_types[]" value="">
        <div class="pwd-options">
            @foreach($pdOptions as $value => $label)
                <label><input type="checkbox" name="disability_types[]" value="{{ $value }}" @checked(in_array((string) $value, $pdTypes, true))> <span>{{ $label }}</span></label>
            @endforeach
        </div>
        <div data-pwd-other @unless(in_array('other', $pdTypes, true)) hidden @endunless>
            <label for="{{ $id }}-pwd-other">Describe the other impairment</label>
            <input id="{{ $id }}-pwd-other" name="disability_other" value="{{ $pdOther }}" maxlength="255">
        </div>
        <small class="form-hint">Tick all that apply. This is sensitive information, used for accessibility support and inclusion reports.</small>
    </fieldset>
</div>
