{{-- GL code picker from the GL Codes list. Expects $name; optional $id, $selected, $label (aria-label). A code no longer active stays selectable when it is the current value. --}}
@php
    $glsSelected = (string) ($selected ?? '');
    $glsGroups = \App\Support\FinanceCodes::glOptions();
    $glsKnown = $glsSelected === '' || $glsGroups->contains(fn ($group) => $group->has($glsSelected));
@endphp
<select @isset($id) id="{{ $id }}" @endisset name="{{ $name }}" @isset($label) aria-label="{{ $label }}" @endisset>
    <option value="">{{ $placeholder ?? 'No GL code' }}</option>
    @foreach($glsGroups as $category => $codes)<optgroup label="{{ $category }}">@foreach($codes as $code => $text)<option value="{{ $code }}" @selected($glsSelected === (string) $code)>{{ $text }}</option>@endforeach</optgroup>@endforeach
    @unless($glsKnown)<option value="{{ $glsSelected }}" selected>{{ $glsSelected }} (inactive)</option>@endunless
</select>
