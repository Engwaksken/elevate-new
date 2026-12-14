{{--
    One statistics card in the shared design (resources/css/stat-cards.css).
    Put cards inside <div class="admin-stats-grid">.

    <x-stat-card label="Participants" :value="1250" icon="fa-users" hint="Registered" tone="success" :href="$url" />
    tone: success | warning | danger | info | gold (optional). Numbers are formatted.
--}}
@props(['label', 'value' => null, 'icon' => null, 'hint' => null, 'tone' => null, 'href' => null, 'active' => false])
@php
    $display = is_int($value) || is_float($value) ? number_format($value, is_float($value) && floor($value) != $value ? 1 : 0) : ($value ?? '—');
    $classes = trim('admin-stat'.($tone ? ' admin-stat--'.$tone : '').($active ? ' is-active' : ''));
    $tag = $href ? 'a' : 'div';
@endphp
<{{ $tag }} {{ $attributes->merge(['class' => $classes]) }} @if($href) href="{{ $href }}" @endif>
    @if($icon)<span class="admin-stat-icon"><i class="fas {{ $icon }}" aria-hidden="true"></i></span>@endif
    <div>
        <small>{{ $label }}</small>
        <strong>{{ $display }}</strong>
        @if($hint !== null && $hint !== '')<span class="admin-stat-hint">{{ $hint }}</span>@endif
        {{ $slot }}
    </div>
</{{ $tag }}>
