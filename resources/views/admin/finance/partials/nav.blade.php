<nav class="admin-tab-nav" aria-label="Finance" style="margin-bottom:18px">
    @foreach([['admin.finance.budget-lines.index', 'Budget lines', 'fa-scale-unbalanced'], ['admin.finance.requisitions.index', 'Requisitions', 'fa-file-invoice-dollar'], ['admin.finance.vouchers.index', 'Payment vouchers', 'fa-receipt']] as [$route, $label, $icon])
        @php $on = request()->routeIs(\Illuminate\Support\Str::beforeLast($route, '.').'.*'); @endphp
        <a href="{{ route($route) }}" class="admin-tab-button {{ $on ? 'active' : '' }}" @if($on) aria-current="page" @endif style="text-decoration:none;display:inline-flex;align-items:center;gap:6px"><i class="fas {{ $icon }}" aria-hidden="true"></i> {{ $label }}</a>
    @endforeach
</nav>
