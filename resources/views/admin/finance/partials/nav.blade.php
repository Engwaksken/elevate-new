<nav class="admin-tab-nav" aria-label="Finance">
    @foreach([['admin.finance.budget-lines.index', 'Budget lines', 'fa-scale-unbalanced'], ['admin.finance.requisitions.index', 'Requisitions', 'fa-file-invoice-dollar'], ['admin.authorizations.index', 'Authorizations', 'fa-stamp'], ['admin.finance.refunds.index', 'Staff refunds', 'fa-hand-holding-dollar'], ['admin.finance.vouchers.index', 'Payment vouchers', 'fa-receipt'], ['admin.finance.acknowledgements.index', 'Acknowledgements', 'fa-file-signature'], ['admin.finance.concept-notes.index', 'Concept notes', 'fa-file-lines'], ['admin.payroll.index', 'Payroll', 'fa-money-check-dollar'], ['admin.finance.reconciliations.index', 'Reconciliation', 'fa-building-columns'], ['admin.finance.reports.budget-vs-actual', 'Reports', 'fa-chart-column']] as [$route, $label, $icon])
        @php $on = request()->routeIs(\Illuminate\Support\Str::beforeLast($route, '.').'.*'); @endphp
        @continue($route === 'admin.finance.concept-notes.index' ? ! auth()->user()->hasAnyPermission(['concept_notes.approve', 'finance.view', 'finance.manage', 'finance.approve']) : ! \App\Support\FinanceAccess::canView(auth()->user()))
        @continue(in_array($route, ['admin.authorizations.index', 'admin.finance.refunds.index'], true) && ! \App\Support\FinanceRoles::isTeam(auth()->user()) && ! auth()->user()->isSuperAdmin())
        @continue($route === 'admin.payroll.index' && ! \App\Support\PayrollAccess::canView(auth()->user()))
        <a href="{{ route($route) }}" class="admin-tab-button {{ $on ? 'active' : '' }}" @if($on) aria-current="page" @endif style="text-decoration:none;display:inline-flex;align-items:center;gap:6px"><i class="fas {{ $icon }}" aria-hidden="true"></i> {{ $label }}</a>
    @endforeach
</nav>
