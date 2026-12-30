@extends('layouts.admin')
@section('title','Monthly reconciliation | ElevateHer360 Administration')
@section('content')
@php
    $fields = [
        'opening_balance' => ['Opening book balance', ''],
        'receipts' => ['Receipts in the month', 'Grants, refunds and other money in'],
        'bank_charges' => ['Bank charges', 'Charges on the statement without a voucher'],
        'statement_balance' => ['Closing balance on the statement', ''],
        'deposits_in_transit' => ['Deposits not yet on the statement', ''],
    ];
@endphp
<div class="admin-page-header">
    <div><span class="admin-eyebrow"><a href="{{ route('admin.finance.reconciliations.index') }}">Monthly reconciliation</a></span><h1>{{ $recon->account_name }}, {{ $recon->periodLabel() }}</h1><p>{{ $recon->currency }} · {{ $recon->isCompleted() ? 'Signed off' : 'Draft' }}</p></div>
    <div class="admin-page-actions">
        <x-export-buttons :formats="[]"><a href="{{ route('admin.finance.reconciliations.show', [$recon, 'format' => 'csv']) }}"><i class="fas fa-file-csv" aria-hidden="true"></i> Export CSV</a>
        <a href="{{ route('admin.finance.reconciliations.show', [$recon, 'format' => 'pdf']) }}"><i class="fas fa-file-pdf" aria-hidden="true"></i> Export PDF</a></x-export-buttons>
        @if($canEdit)<form method="POST" action="{{ route('admin.finance.reconciliations.destroy', $recon) }}" onsubmit="return confirm('Delete this draft reconciliation?')">@csrf @method('DELETE')<button class="btn btn-outline">Delete draft</button></form>@endif
        @if($canComplete)<form method="POST" action="{{ route('admin.finance.reconciliations.complete', $recon) }}">@csrf<button class="btn btn-primary"><i class="fas fa-check" aria-hidden="true"></i> Sign off</button></form>@endif
    </div>
</div>
@include('admin.finance.partials.nav')
@include('admin.finance.partials.reports-nav')
@if($errors->any())<div class="alert alert-danger" role="alert">@foreach($errors->all() as $e)<div>{{ $e }}</div>@endforeach</div>@endif
@if($canEdit)
<form method="POST" action="{{ route('admin.finance.reconciliations.update', $recon) }}" class="admin-panel" style="margin-bottom:18px">@csrf @method('PUT')
    <div class="admin-panel-head"><div><h2>Statement and payments</h2><p>Enter the balances, then mark which payments left this account and which are on the statement.</p></div></div>
    <div class="modal-grid">
        @foreach($fields as $field => [$label, $hint])
        <div class="form-group"><label for="{{ $field }}">{{ $label }} *</label><input id="{{ $field }}" type="number" step=".01" name="{{ $field }}" value="{{ old($field, $recon->{$field} ?? 0) }}" required>@if($hint)<small class="form-hint">{{ $hint }}</small>@endif</div>
        @endforeach
        <div class="form-group full"><label for="rec-notes">Notes</label><textarea id="rec-notes" name="notes" rows="2" maxlength="2000">{{ old('notes', $recon->notes) }}</textarea></div>
    </div>
    <div class="admin-table-wrap"><table class="admin-table">
        <thead><tr><th>Paid on</th><th>Voucher</th><th>Payee</th><th>Amount</th><th>Paid from this account?</th></tr></thead>
        <tbody>
        @forelse($payments as $v)
            <tr>
                <td>{{ $v->paid_at->format('d M Y') }}</td>
                <td>{{ $v->voucher_number }}<small class="admin-cell-hint">{{ $v->payment_reference }}</small></td>
                <td>{{ $v->payee_name }}</td>
                <td>{{ number_format((float) $v->amount, 2) }}</td>
                <td>
                    @if($v->bank_locked)
                        <small>Yes, on a later statement</small>
                    @else
                        <select name="payments[{{ $v->id }}]" aria-label="Bank status of {{ $v->voucher_number }}">
                            <option value="">No</option>
                            <option value="outstanding" @selected($v->bank_state === 'outstanding')>Yes, not on the statement yet</option>
                            <option value="cleared" @selected($v->bank_state === 'cleared')>Yes, on the statement</option>
                        </select>
                    @endif
                </td>
            </tr>
        @empty
            <tr><td colspan="5"><div class="admin-empty">No {{ $recon->currency }} payments to match this month.</div></td></tr>
        @endforelse
        </tbody>
    </table></div>
    <div style="margin-top:14px"><button class="btn btn-primary">Save</button></div>
</form>
@endif
@include('admin.finance.partials.report-tables')
@endsection
