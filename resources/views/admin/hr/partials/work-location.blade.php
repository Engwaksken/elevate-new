{{-- Work location: fixed WITU sites plus "Other (specify)". Expects optional $value and $id. --}}
@php
    $value = (string) ($value ?? '');
    $id = $id ?? 'work-location-'.\Illuminate\Support\Str::random(6);
    $isOther = $value !== '' && ! in_array($value, \App\Support\HrOptions::WORK_LOCATIONS, true);
@endphp
<div class="form-group" data-work-location>
    <label for="{{ $id }}">Work Location</label>
    <select id="{{ $id }}" name="work_location" data-work-location-select>
        <option value="">Select location</option>
        @foreach(\App\Support\HrOptions::WORK_LOCATIONS as $location)
            <option value="{{ $location }}" @selected($value === $location)>{{ $location }}</option>
        @endforeach
        <option value="{{ \App\Support\HrOptions::OTHER }}" @selected($isOther)>Other (specify)</option>
    </select>
    <input name="work_location_other" value="{{ $isOther ? $value : '' }}" maxlength="190" placeholder="Specify the work location" aria-label="Other work location" data-work-location-other style="margin-top:8px;{{ $isOther ? '' : 'display:none' }}">
</div>
@once
<script>
document.addEventListener('change', (event) => {
    const select = event.target.closest('[data-work-location-select]');
    if (!select) return;
    const other = select.closest('[data-work-location]').querySelector('[data-work-location-other]');
    const show = select.value === @json(\App\Support\HrOptions::OTHER);
    other.style.display = show ? '' : 'none';
    other.required = show;
    if (show) other.focus();
});
</script>
@endonce
