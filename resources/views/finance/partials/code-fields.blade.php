{{--
    Project / donor / GL code fields for requisitions. Expects $prefix (id prefix).
    Project codes come from programmes and projects, donor codes from Funding Sources,
    GL codes from the GL Codes list.
    "Automatic" (blank) uses the budget line's activity and funding source.
--}}
@php
    $codeProjects = \App\Support\FinanceCodes::projectOptions();
    $codeDonors = \App\Support\FinanceCodes::donorOptions();
    $codeOther = \App\Support\FinanceCodes::OTHER;
    $codeField = function (string $field) use ($codeOther) {
        $value = (string) old($field, '');
        $typed = old($field) === $codeOther ? (string) old($field.'_other', '') : '';

        return [$value, $typed];
    };
    [$projectValue, $projectTyped] = $codeField('project_code');
    [$donorValue, $donorTyped] = $codeField('donor_code');
    [$glValue, $glTyped] = $codeField('gl_code');
    $codeGl = \App\Support\FinanceCodes::glOptions();
    $glKnown = $glValue === '' || $glValue === $codeOther || $codeGl->contains(fn ($group) => $group->has($glValue));
    $projectKnown = $projectValue === '' || $projectValue === $codeOther || $codeProjects['programmes']->has($projectValue) || $codeProjects['projects']->has($projectValue);
    $donorKnown = $donorValue === '' || $donorValue === $codeOther || $codeDonors->has($donorValue);
@endphp
<div class="form-group" data-code-field><label for="{{ $prefix }}-project">Project / programme code</label>
    <select id="{{ $prefix }}-project" name="project_code" data-code-select>
        <option value="">Automatic (from the activity)</option>
        @if($codeProjects['programmes']->isNotEmpty())<optgroup label="Programmes">@foreach($codeProjects['programmes'] as $code => $label)<option value="{{ $code }}" @selected($projectValue === (string) $code)>{{ $label }}</option>@endforeach</optgroup>@endif
        @if($codeProjects['projects']->isNotEmpty())<optgroup label="Projects">@foreach($codeProjects['projects'] as $code => $label)<option value="{{ $code }}" @selected($projectValue === (string) $code)>{{ $label }}</option>@endforeach</optgroup>@endif
        @unless($projectKnown)<option value="{{ $projectValue }}" selected>{{ $projectValue }}</option>@endunless
        <option value="{{ $codeOther }}" @selected($projectValue === $codeOther)>Other code...</option>
    </select>
    <input name="project_code_other" value="{{ $projectTyped }}" maxlength="50" placeholder="Type the code" aria-label="Other project code" data-code-other style="margin-top:6px;{{ $projectValue === $codeOther ? '' : 'display:none' }}">
    <small class="form-hint">Codes set on programmes and projects.</small>
</div>
<div class="form-group" data-code-field><label for="{{ $prefix }}-donor">Donor code</label>
    <select id="{{ $prefix }}-donor" name="donor_code" data-code-select>
        <option value="">Automatic (from the budget line)</option>
        @foreach($codeDonors as $code => $label)<option value="{{ $code }}" @selected($donorValue === (string) $code)>{{ $label }}</option>@endforeach
        @unless($donorKnown)<option value="{{ $donorValue }}" selected>{{ $donorValue }}</option>@endunless
        <option value="{{ $codeOther }}" @selected($donorValue === $codeOther)>Other code(s)...</option>
    </select>
    <input name="donor_code_other" value="{{ $donorTyped }}" maxlength="100" placeholder="e.g. MCF, USAID" aria-label="Other donor code(s)" data-code-other style="margin-top:6px;{{ $donorValue === $codeOther ? '' : 'display:none' }}">
    <small class="form-hint">Donors from Funding Sources.@if(\App\Support\MasterListAccess::canManageFundingSources(auth()->user())) <a href="{{ route('admin.funding-sources.index') }}">Add or edit donor codes</a>@endif</small>
</div>
<div class="form-group" data-code-field><label for="{{ $prefix }}-gl">General ledger (GL) code</label>
    <select id="{{ $prefix }}-gl" name="gl_code" data-code-select>
        <option value="">Automatic (the budget line's GL code)</option>
        @foreach($codeGl as $category => $codes)<optgroup label="{{ $category }}">@foreach($codes as $code => $label)<option value="{{ $code }}" @selected($glValue === (string) $code)>{{ $label }}</option>@endforeach</optgroup>@endforeach
        @unless($glKnown)<option value="{{ $glValue }}" selected>{{ $glValue }}</option>@endunless
        <option value="{{ $codeOther }}" @selected($glValue === $codeOther)>Other code(s)...</option>
    </select>
    <input name="gl_code_other" value="{{ $glTyped }}" maxlength="100" placeholder="e.g. 5010, 5020" aria-label="Other GL code(s)" data-code-other style="margin-top:6px;{{ $glValue === $codeOther ? '' : 'display:none' }}">
    <small class="form-hint">From the GL Codes list.@if(\App\Support\MasterListAccess::canManageGlAccounts(auth()->user())) <a href="{{ route('admin.gl-accounts.index') }}">Manage GL codes</a>@endif</small>
</div>
@once
<script>
document.addEventListener('change', (event) => {
    const select = event.target.closest('[data-code-select]');
    if (!select) return;
    const input = select.closest('[data-code-field]').querySelector('[data-code-other]');
    const show = select.value === @json($codeOther);
    input.style.display = show ? '' : 'none';
    if (show) input.focus();
});
</script>
@endonce
