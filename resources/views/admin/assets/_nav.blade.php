{{-- Dashboard tabs, then assets, stock and verification, each shown only to people who may open it. --}}
@php
    $assetUser = auth()->user();
    $assetTabs = array_filter([
        'admin.assets.index' => $assetUser->hasPermission('assets.view') ? ['Asset register', 'fa-laptop', ['admin.assets.index']] : null,
        'admin.assets.verification.index' => \App\Support\AdministrationAccess::ready() && $assetUser->hasAnyPermission(['assets.view', 'assets.manage']) ? ['Verification', 'fa-clipboard-check', ['admin.assets.verification.*']] : null,
        'admin.stock.index' => \App\Support\AdministrationAccess::ready() && \App\Support\AdministrationAccess::viewsStock($assetUser) ? ['Stock', 'fa-boxes-stacked', ['admin.stock.index', 'admin.stock.show']] : null,
        'admin.stock.movements' => \App\Support\AdministrationAccess::ready() && \App\Support\AdministrationAccess::viewsStock($assetUser) ? ['Stock movements', 'fa-right-left', ['admin.stock.movements']] : null,
    ]);
@endphp
@include('admin.dashboard._tabs')
@if(count($assetTabs) > 1)
<nav class="admin-tab-nav" aria-label="Assets and stock">
    @foreach($assetTabs as $route => [$label, $icon, $active])
        @php $current = request()->routeIs(...$active); @endphp
        <a href="{{ route($route) }}" class="admin-tab-button {{ $current ? 'active' : '' }}" @if($current) aria-current="page" @endif style="text-decoration:none;display:inline-flex;align-items:center;gap:6px;white-space:nowrap"><i class="fas {{ $icon }}" aria-hidden="true"></i> {{ $label }}</a>
    @endforeach
</nav>
@endif
