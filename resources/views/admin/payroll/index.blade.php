@extends('layouts.admin')
@section('title','Payroll | ElevateHer360 Administration')
@section('content')
@php $chips = ['draft' => 'pending', 'returned' => 'inactive', 'submitted' => 'submitted', 'accepted' => 'approved', 'paid' => 'active']; @endphp
<div class="admin-page-header">
    <div><span class="admin-eyebrow">{{ $canPrepare ? 'Human Resources' : 'Finance' }}</span><h1>Payroll</h1><p>HR prepares the month's payroll and sends it to finance. Finance checks it and prepares the payment voucher, or returns it to HR.</p></div>
    <div class="admin-page-actions">@if($canPrepare)<button type="button" class="btn btn-primary" data-modal-open="newPayroll"><i class="fas fa-plus" aria-hidden="true"></i> Prepare payroll</button>@endif</div>
</div>
@include(\App\Support\FinanceAccess::canView(auth()->user()) ? 'admin.finance.partials.nav' : 'admin.hr.partials.nav')
@if($errors->any())<div class="alert alert-danger" role="alert">@foreach($errors->all() as $e)<div>{{ $e }}</div>@endforeach</div>@endif
<div class="admin-panel"><div class="admin-table-wrap"><table class="admin-table">
    <thead><tr><th>Month</th><th>Staff</th><th>Net pay</th><th>Total cost</th><th>Status</th><th class="table-actions">Actions</th></tr></thead>
    <tbody>
    @forelse($runs as $run)
        @php $t = $run->totals(); @endphp
        <tr>
            <td><strong>{{ $run->periodLabel() }}</strong><small class="admin-cell-hint">{{ $run->reference }} · prepared by {{ $run->preparer?->name ?? '-' }}</small></td>
            <td>{{ $run->items->count() }}</td>
            <td>{{ $run->currency }} {{ number_format($t['net'], 2) }}</td>
            <td>{{ $run->currency }} {{ number_format($t['cost'], 2) }}</td>
            <td><span class="status-chip {{ $chips[$run->status] }}">{{ \App\Models\PayrollRun::STATUS_LABELS[$run->status] }}</span></td>
            <td class="table-actions"><a class="btn btn-outline btn-sm" href="{{ route('admin.payroll.show', $run) }}">Open</a></td>
        </tr>
    @empty
        <tr><td colspan="6"><div class="admin-empty">{{ $canPrepare ? 'No payrolls yet. Prepare one for this month.' : 'HR has not sent a payroll yet.' }}</div></td></tr>
    @endforelse
    </tbody>
</table></div><div class="admin-pagination">{{ $runs->links() }}</div></div>
@if($canPrepare)
<div class="eh-modal" id="newPayroll" aria-hidden="true"><div class="eh-modal-dialog">
<div class="eh-modal-header"><div><h2>Prepare payroll</h2><p>Staff with an active contract and a gross salary in this currency are added for you.</p></div><button type="button" class="eh-modal-close" data-modal-close aria-label="Close"><i class="fas fa-xmark" aria-hidden="true"></i></button></div>
<form method="POST" action="{{ route('admin.payroll.store') }}">@csrf<div class="eh-modal-body"><div class="modal-grid">
    <div class="form-group"><label for="pay-month">Month *</label><input id="pay-month" type="month" name="period" value="{{ old('period', now()->format('Y-m')) }}" required></div>
    <div class="form-group"><label for="pay-cur">Currency *</label><select id="pay-cur" name="currency">@foreach(\App\Support\HrOptions::CURRENCIES as $c)<option @selected(old('currency') === $c)>{{ $c }}</option>@endforeach</select></div>
    <div class="form-group full"><label for="pay-notes">Notes for finance</label><textarea id="pay-notes" name="notes" rows="2" maxlength="2000">{{ old('notes') }}</textarea></div>
</div></div><div class="eh-modal-footer"><button type="button" class="btn btn-outline" data-modal-close>Cancel</button><button class="btn btn-primary">Prepare</button></div></form>
</div></div>
@endif
@endsection
