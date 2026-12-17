{{-- Dashboard tabs, then the pages of the section this register belongs to. Optional $key: the register shown, or $section. --}}
@php
    $key ??= null;
    $adminMenu = \App\Support\AdministrationAccess::menu(auth()->user());
    $holds = fn ($s) => collect($s['items'])->contains('register', $key);
    $area = isset($section, $adminMenu[$section]) ? $section : (isset($adminMenu[request('area')]) ? request('area') : ($key ? collect($adminMenu)->search($holds) : null));
@endphp
@include('admin.dashboard._tabs')
@if($area)
<nav class="admin-tab-nav" aria-label="{{ $adminMenu[$area]['label'] }}">
    @foreach($adminMenu[$area]['items'] as $item)
        @continue(! $item['register'])
        @php $current = $item['register'] === $key && (! isset($item['query']['category']) || request('category') === $item['query']['category']) && (! isset($item['query']['status']) || request('status') === $item['query']['status']); @endphp
        <a href="{{ $item['url'] }}" class="admin-tab-button {{ $current ? 'active' : '' }}" @if($current) aria-current="page" @endif style="text-decoration:none;display:inline-flex;align-items:center;gap:6px;white-space:nowrap"><i class="fas {{ $item['icon'] }}" aria-hidden="true"></i> {{ $item['label'] }}</a>
    @endforeach
</nav>
@endif
