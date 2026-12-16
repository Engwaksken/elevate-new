{{-- Procurement sub-navigation shared by the procurement admin pages. --}}
@php
    $procurementNav = [
        ['admin.procurement.dashboard', 'Dashboard', 'fa-gauge-high', ['admin.procurement.dashboard']],
        ['admin.procurement.requests.index', 'Purchase requests', 'fa-file-circle-plus', ['admin.procurement.requests.*', 'admin.procurement.quotations.*', 'admin.procurement.report']],
        ['admin.procurement.suppliers.index', 'Suppliers', 'fa-truck-field', ['admin.procurement.suppliers.*']],
        ['admin.procurement.purchase-orders.index', 'Purchase orders', 'fa-file-invoice', ['admin.procurement.purchase-orders.*']],
        ['admin.procurement.payments.index', 'Payments', 'fa-money-check-dollar', ['admin.procurement.payments.*']],
    ];
@endphp
<nav class="admin-tab-nav" aria-label="Procurement" style="margin-bottom:18px">
    @foreach($procurementNav as [$route, $label, $icon, $active])
        <a href="{{ route($route) }}" class="admin-tab-button {{ request()->routeIs(...$active) ? 'active' : '' }}" @if(request()->routeIs(...$active)) aria-current="page" @endif style="text-decoration:none;display:inline-flex;align-items:center;gap:6px;white-space:nowrap"><i class="fas {{ $icon }}" aria-hidden="true"></i> {{ $label }}</a>
    @endforeach
</nav>
