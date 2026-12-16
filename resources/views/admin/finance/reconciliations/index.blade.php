@extends('layouts.admin')
@section('title','Monthly reconciliation | ElevateHer360 Administration')
@section('content')
<div class="admin-page-header">
    <div><span class="admin-eyebrow">Finance reports</span><h1>Monthly reconciliation</h1><p>Compare each bank account with its statement at month end. One person prepares it; someone else signs it off when the two agree.</p></div>
    <div class="admin-page-actions">@if($canManage)<button type="button" class="btn btn-primary" data-modal-open="newRecon"><i class="fas fa-plus" aria-hidden="true"></i> Start reconciliation</button>@endif</div>
</div>
@include('admin.finance.partials.nav')
@include('admin.finance.partials.reports-nav')
@if($errors->any())<div class="alert alert-danger" role="alert">@foreach($errors->all() as $e)<div>{{ $e }}</div>@endforeach</div>@endif
<div class="admin-panel"><div class="admin-table-wrap"><table class="admin-table">
    <thead><tr><th>Month</th><th>Account</th><th>Difference</th><th>Status</th><th class="table-actions">Actions</th></tr></thead>
    <tbody>
    @forelse($reconciliations as $r)
        <tr>
            <td><strong>{{ $r->periodLabel() }}</strong></td>
            <td>{{ $r->account_name }}<small class="admin-cell-hint">{{ $r->currency }}</small></td>
            <td>{{ number_format($r->difference, 2) }}</td>
            <td><span class="status-chip {{ $r->isCompleted() ? 'approved' : 'pending' }}">{{ $r->isCompleted() ? 'Signed off' : 'Draft' }}</span><small class="admin-cell-hint">Prepared by {{ $r->preparer?->name ?? '-' }}{{ $r->completer ? ' · signed off by '.$r->completer->name : '' }}</small></td>
            <td class="table-actions"><a class="btn btn-outline btn-sm" href="{{ route('admin.finance.reconciliations.show', $r) }}">Open</a></td>
        </tr>
    @empty
        <tr><td colspan="5"><div class="admin-empty">No reconciliations yet.</div></td></tr>
    @endforelse
    </tbody>
</table></div><div class="admin-pagination">{{ $reconciliations->links() }}</div></div>
@if($canManage)
<div class="eh-modal" id="newRecon" aria-hidden="true"><div class="eh-modal-dialog">
<div class="eh-modal-header"><div><h2>Start reconciliation</h2><p>The opening balance carries forward from the last signed-off month.</p></div><button type="button" class="eh-modal-close" data-modal-close aria-label="Close"><i class="fas fa-xmark" aria-hidden="true"></i></button></div>
<form method="POST" action="{{ route('admin.finance.reconciliations.store') }}">@csrf<div class="eh-modal-body"><div class="modal-grid">
    <div class="form-group"><label for="rec-month">Month *</label><input id="rec-month" type="month" name="period" value="{{ old('period', now()->subMonthNoOverflow()->format('Y-m')) }}" max="{{ now()->format('Y-m') }}" required></div>
    <div class="form-group"><label for="rec-cur">Currency *</label><select id="rec-cur" name="currency">@foreach($currencies as $c)<option @selected(old('currency') === $c)>{{ $c }}</option>@endforeach</select></div>
    <div class="form-group full"><label for="rec-acct">Bank account *</label><input id="rec-acct" name="account_name" value="{{ old('account_name') }}" list="reconAccounts" maxlength="120" required placeholder="e.g. Stanbic UGX operations"><datalist id="reconAccounts">@foreach($accounts as $a)<option value="{{ $a }}">@endforeach</datalist><small class="form-hint">Use the same name each month.</small></div>
</div></div><div class="eh-modal-footer"><button type="button" class="btn btn-outline" data-modal-close>Cancel</button><button class="btn btn-primary">Start</button></div></form>
</div></div>
@endif
@endsection
