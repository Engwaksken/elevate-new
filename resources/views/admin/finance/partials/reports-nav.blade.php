<nav class="admin-tab-nav" aria-label="Finance reports" style="margin-bottom:18px">
    <a href="{{ route('admin.finance.reports.budget-vs-actual') }}" class="admin-tab-button {{ request()->routeIs('admin.finance.reports.budget-vs-actual') ? 'active' : '' }}" style="text-decoration:none">Budget vs actual</a>
    @foreach(\App\Services\Finance\MonthlyReports::REPORTS as $reportKey => [$reportName])
        @php $on = request()->routeIs('admin.finance.reports.monthly') && request()->route('report') === $reportKey; @endphp
        <a href="{{ route('admin.finance.reports.monthly', $reportKey) }}" class="admin-tab-button {{ $on ? 'active' : '' }}" @if($on) aria-current="page" @endif style="text-decoration:none">{{ str_replace(' report', '', $reportName) }}</a>
    @endforeach
    <a href="{{ route('admin.finance.reconciliations.index') }}" class="admin-tab-button {{ request()->routeIs('admin.finance.reconciliations.*') ? 'active' : '' }}" style="text-decoration:none">Monthly reconciliation</a>
</nav>
