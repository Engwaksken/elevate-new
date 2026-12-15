{{--
    GL code field with "Automatic" and "Other code(s)..." for requisitions and vouchers.
    Expects $prefix (id prefix); optional $automatic (label of the blank option), $hint.
    Uses the change script in finance.partials.code-fields (data-code-select / data-code-other).
--}}
@php
    $glOther = \App\Support\FinanceCodes::OTHER;
    $glValue = (string) old('gl_code', '');
    $glTyped = $glValue === $glOther ? (string) old('gl_code_other', '') : '';
    $glGroups = \App\Support\FinanceCodes::glOptions();
    $glKnown = $glValue === '' || $glValue === $glOther || $glGroups->contains(fn ($group) => $group->has($glValue));
@endphp
<div class="form-group" data-code-field><label for="{{ $prefix }}-gl">General ledger (GL) code</label>
    <select id="{{ $prefix }}-gl" name="gl_code" data-code-select>
        <option value="">{{ $automatic ?? "Automatic (the budget line's GL code)" }}</option>
        @foreach($glGroups as $category => $codes)<optgroup label="{{ $category }}">@foreach($codes as $code => $label)<option value="{{ $code }}" @selected($glValue === (string) $code)>{{ $label }}</option>@endforeach</optgroup>@endforeach
        @unless($glKnown)<option value="{{ $glValue }}" selected>{{ $glValue }}</option>@endunless
        <option value="{{ $glOther }}" @selected($glValue === $glOther)>Other code(s)...</option>
    </select>
    <input name="gl_code_other" value="{{ $glTyped }}" maxlength="100" placeholder="e.g. 5010, 5020" aria-label="Other GL code(s)" data-code-other style="margin-top:6px;{{ $glValue === $glOther ? '' : 'display:none' }}">
    <small class="form-hint">{{ $hint ?? 'From the GL Codes list.' }}@if(\App\Support\MasterListAccess::canManageGlAccounts(auth()->user())) <a href="{{ route('admin.gl-accounts.index') }}">Manage GL codes</a>@endif</small>
</div>
@once
<script>
document.addEventListener('change', (event) => {
    const select = event.target.closest('[data-code-select]');
    if (!select) return;
    const input = select.closest('[data-code-field]').querySelector('[data-code-other]');
    const show = select.value === @json($glOther);
    input.style.display = show ? '' : 'none';
    if (show) input.focus();
});
</script>
@endonce
