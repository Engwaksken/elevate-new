@extends('layouts.admin')
@section('title','Payment vouchers | ElevateHer360 Administration')
@section('content')
@php
    $user = auth()->user();
    $canManage = \App\Support\FinanceAccess::canManage($user);
    $canApprove = \App\Support\FinanceAccess::canApprove($user);
    $chips = ['draft' => 'pending', 'approved' => 'approved', 'paid' => 'active', 'cancelled' => 'inactive'];
    $fromRequisition = (int) request('from_requisition');
@endphp
<div class="admin-page-header">
    <div><span class="admin-eyebrow">Finance</span><h1>Payment vouchers</h1><p>Prepare a voucher from an approved requisition or a purchase order. Someone other than the preparer approves it, then it is marked paid with the payment reference. Suppliers are sent the proof of payment.</p></div>
    <div class="admin-page-actions">@if($canManage)<button type="button" class="btn btn-primary" data-modal-open="newVoucher"><i class="fas fa-plus" aria-hidden="true"></i> Prepare voucher</button>@endif</div>
</div>
@include('admin.finance.partials.nav')
@if($errors->any())<div class="alert alert-danger" role="alert">@foreach($errors->all() as $e)<div>{{ $e }}</div>@endforeach</div>@endif

<div class="admin-stats-grid compact">
    @foreach(['draft' => 'Awaiting approval', 'approved' => 'Approved, to pay', 'paid' => 'Paid', 'cancelled' => 'Cancelled'] as $k => $label)
        <a class="admin-stat" href="{{ route('admin.finance.vouchers.index', ['status' => $k]) }}" style="text-decoration:none;color:inherit"><span class="admin-stat-icon"><i class="fas fa-receipt" aria-hidden="true"></i></span><div><small>{{ $label }}</small><strong>{{ number_format($stats[$k] ?? 0) }}</strong></div></a>
    @endforeach
    <div class="admin-stat" data-no-link><span class="admin-stat-icon"><i class="fas fa-coins" aria-hidden="true"></i></span><div><small>Total paid</small><strong title="{{ number_format((float) $stats['paid_total'], 0) }}">{{ \App\Support\FinanceAccess::compact($stats['paid_total']) }}</strong></div></div>
</div>

@if($canManage && ($readyRequisitions->isNotEmpty() || $readyOrders->isNotEmpty()))
<div class="alert alert-info" role="status">{{ $readyRequisitions->count() }} approved requisition(s) and {{ $readyOrders->count() }} purchase order(s) are waiting for a voucher.</div>
@endif

<div class="admin-panel">
<form method="GET" class="admin-toolbar" data-auto-filter>
    <div class="search-box"><i class="fas fa-magnifying-glass" aria-hidden="true"></i><input name="search" value="{{ request('search') }}" placeholder="Search voucher, payee, description or reference..." aria-label="Search"></div>
    <select name="status" aria-label="Status"><option value="">All statuses</option>@foreach(\App\Models\PaymentVoucher::STATUSES as $s)<option value="{{ $s }}" @selected(request('status') === $s)>{{ ucfirst($s) }}</option>@endforeach</select>
    <button class="btn btn-primary btn-sm">Apply</button><a href="{{ route('admin.finance.vouchers.index') }}" class="btn btn-outline btn-sm">Reset</a>
</form>
<div class="admin-table-wrap"><table class="admin-table">
<thead><tr><th>Voucher</th><th>Payee</th><th>Charged to</th><th>Amount</th><th>Status</th><th class="table-actions">Actions</th></tr></thead>
<tbody>
@forelse($vouchers as $voucher)
    <tr>
        <td><strong>{{ $voucher->voucher_number }}</strong><small class="admin-cell-hint">{{ optional($voucher->voucher_date)->format('d M Y') }} · {{ $voucher->requisition?->requisition_number ?? $voucher->purchaseOrder?->po_number ?? $voucher->payrollRun?->reference ?? 'Direct' }}</small></td>
        <td>{{ $voucher->payee_name }}<small class="admin-cell-hint">{{ \Illuminate\Support\Str::limit($voucher->description, 60) }}</small></td>
        <td>{{ $voucher->budgetLine?->activity?->title ?? '-' }}<small class="admin-cell-hint">{{ $voucher->budgetLine?->label() }}{{ $voucher->gl_code ? ' · GL '.$voucher->gl_code : '' }}</small></td>
        <td>{{ $voucher->currency }} {{ number_format((float) $voucher->amount, 2) }}<small class="admin-cell-hint">{{ \App\Models\PaymentVoucher::METHODS[$voucher->payment_method] ?? '' }}{{ $voucher->payment_reference ? ' · '.$voucher->payment_reference : '' }}</small></td>
        <td><span class="status-chip {{ $chips[$voucher->status] ?? $voucher->status }}">{{ ucfirst($voucher->status) }}</span><small class="admin-cell-hint">Prepared by {{ $voucher->preparer?->name }}@if($voucher->approver) · approved by {{ $voucher->approver->name }}@endif</small></td>
        <td class="table-actions"><div class="action-group">
            <a class="btn-icon" href="{{ route('admin.finance.vouchers.pdf', $voucher) }}" aria-label="Download {{ $voucher->voucher_number }} PDF" title="Printable voucher"><i class="fas fa-file-pdf" aria-hidden="true"></i></a>
            @if($voucher->status === 'draft' && $canApprove && \App\Support\FinanceAccess::isIndependent($user, $voucher->prepared_by))
                <form method="POST" action="{{ route('admin.finance.vouchers.approve', $voucher) }}">@csrf<button class="btn btn-primary btn-sm">Approve</button></form>
            @endif
            @if($voucher->status === 'approved' && $canManage)
                <button type="button" class="btn btn-primary btn-sm" data-modal-open="pay{{ $voucher->id }}">Mark paid</button>
            @endif
            @foreach($voucher->proof_documents ?? [] as $i => $file)<a class="btn-icon" href="{{ route('admin.procurement.payments.file', [$voucher, 'proof', $i]) }}" aria-label="Proof of payment: {{ $file['name'] }}" title="Proof of payment: {{ $file['name'] }}"><i class="fas fa-paperclip" aria-hidden="true"></i></a>@endforeach
            @foreach($voucher->receipt_documents ?? [] as $i => $file)<a class="btn-icon" href="{{ route('admin.procurement.payments.file', [$voucher, 'receipt', $i]) }}" aria-label="Supplier receipt: {{ $file['name'] }}" title="Supplier receipt: {{ $file['name'] }}"><i class="fas fa-receipt" aria-hidden="true"></i></a>@endforeach
            @if($voucher->status === 'paid' && $canManage && $voucher->isSupplierPayment() && ! $voucher->receipt_recorded_at)
                <button type="button" class="btn btn-outline btn-sm" data-modal-open="sendProof{{ $voucher->id }}">{{ $voucher->proof_sent_at ? 'Send proof again' : 'Send proof' }}</button>
            @endif
            @if(in_array($voucher->status, ['draft', 'approved'], true) && ($canManage || $canApprove))
                <button type="button" class="btn-icon danger" data-modal-open="cancel{{ $voucher->id }}" aria-label="Cancel {{ $voucher->voucher_number }}" title="Cancel"><i class="fas fa-ban" aria-hidden="true"></i></button>
            @endif
        </div></td>
    </tr>
@empty
    <tr><td colspan="6"><div class="admin-empty">No payment vouchers found.</div></td></tr>
@endforelse
</tbody></table></div>
<div class="admin-pagination">{{ $vouchers->links() }}</div>
</div>

<datalist id="bankAccounts">@foreach($accounts as $account)<option value="{{ $account }}">@endforeach</datalist>
@foreach($vouchers as $voucher)
    @if($voucher->status === 'approved' && $canManage)
    <div class="eh-modal" id="pay{{ $voucher->id }}" aria-hidden="true" @if((int) old('_voucher') === $voucher->id) data-modal-autoopen @endif><div class="eh-modal-dialog">
    <div class="eh-modal-header"><div><h2>Mark {{ $voucher->voucher_number }} paid</h2><p>{{ $voucher->payee_name }} · {{ $voucher->currency }} {{ number_format((float) $voucher->amount, 2) }}</p></div><button type="button" class="eh-modal-close" data-modal-close aria-label="Close"><i class="fas fa-xmark" aria-hidden="true"></i></button></div>
    <form method="POST" action="{{ route('admin.finance.vouchers.pay', $voucher) }}" enctype="multipart/form-data">@csrf<input type="hidden" name="_voucher" value="{{ $voucher->id }}"><div class="eh-modal-body"><div class="modal-grid">
        <div class="form-group"><label for="ref{{ $voucher->id }}">Payment reference *</label><input id="ref{{ $voucher->id }}" name="payment_reference" value="{{ (int) old('_voucher') === $voucher->id ? old('payment_reference') : '' }}" required placeholder="Bank ref, cheque or transaction ID"></div>
        <div class="form-group"><label for="paid{{ $voucher->id }}">Paid on</label><input id="paid{{ $voucher->id }}" type="date" name="paid_on" value="{{ now()->format('Y-m-d') }}"></div>
        <div class="form-group full"><label for="acct{{ $voucher->id }}">Paid from account</label><input id="acct{{ $voucher->id }}" name="paid_from_account" list="bankAccounts" maxlength="120" placeholder="e.g. Stanbic UGX operations"><small class="form-hint">Used in the monthly reconciliation. You can also set it there.</small></div>
        <div class="form-group full"><label for="proof{{ $voucher->id }}">Proof of payment{{ $voucher->isSupplierPayment() ? ' *' : '' }}</label><input id="proof{{ $voucher->id }}" type="file" name="proof[]" multiple data-max-files="{{ \App\Models\PaymentVoucher::MAX_FILES }}" accept=".pdf,.jpg,.jpeg,.png"><small class="form-hint">Bank slip or transfer confirmation. PDF or image, up to 5 MB each.</small></div>
        @if($voucher->isSupplierPayment())<div class="form-group full"><label for="mail{{ $voucher->id }}">Supplier email</label><input id="mail{{ $voucher->id }}" type="email" name="supplier_email" maxlength="190" value="{{ $voucher->proof_sent_to ?: $voucher->supplier?->email }}"><small class="form-hint">The proof of payment goes here and to the procurement officer, and asks the supplier for a receipt.</small></div>@endif
    </div></div><div class="eh-modal-footer"><button type="button" class="btn btn-outline" data-modal-close>Cancel</button><button class="btn btn-primary">Mark paid</button></div></form>
    </div></div>
    @endif
    @if($voucher->status === 'paid' && $canManage && $voucher->isSupplierPayment() && ! $voucher->receipt_recorded_at)
    <div class="eh-modal" id="sendProof{{ $voucher->id }}" aria-hidden="true" @if((int) old('_voucher') === $voucher->id) data-modal-autoopen @endif><div class="eh-modal-dialog">
    <div class="eh-modal-header"><div><h2>Send proof of payment</h2><p>{{ $voucher->payee_name }} · {{ $voucher->voucher_number }}</p></div><button type="button" class="eh-modal-close" data-modal-close aria-label="Close"><i class="fas fa-xmark" aria-hidden="true"></i></button></div>
    <form method="POST" action="{{ route('admin.finance.vouchers.proof', $voucher) }}" enctype="multipart/form-data">@csrf<input type="hidden" name="_voucher" value="{{ $voucher->id }}"><div class="eh-modal-body"><div class="modal-grid">
        <div class="form-group full"><label for="proof{{ $voucher->id }}">Proof of payment{{ $voucher->proof_documents ? '' : ' *' }}</label><input id="proof{{ $voucher->id }}" type="file" name="proof[]" multiple data-max-files="{{ \App\Models\PaymentVoucher::MAX_FILES }}" accept=".pdf,.jpg,.jpeg,.png"><small class="form-hint">{{ $voucher->proof_documents ? 'Leave empty to send the file already attached, or choose files to replace it.' : 'Bank slip or transfer confirmation. PDF or image, up to 5 MB each.' }}</small></div>
        <div class="form-group full"><label for="mail{{ $voucher->id }}">Supplier email</label><input id="mail{{ $voucher->id }}" type="email" name="supplier_email" maxlength="190" value="{{ $voucher->proof_sent_to ?: $voucher->supplier?->email }}"><small class="form-hint">The proof of payment goes here and to the procurement officer, and asks the supplier for a receipt.</small></div>
    </div></div><div class="eh-modal-footer"><button type="button" class="btn btn-outline" data-modal-close>Cancel</button><button class="btn btn-primary">Send</button></div></form>
    </div></div>
    @endif
    @if(in_array($voucher->status, ['draft', 'approved'], true) && ($canManage || $canApprove))
    <div class="eh-modal" id="cancel{{ $voucher->id }}" aria-hidden="true"><div class="eh-modal-dialog">
    <div class="eh-modal-header"><div><h2>Cancel {{ $voucher->voucher_number }}</h2></div><button type="button" class="eh-modal-close" data-modal-close aria-label="Close"><i class="fas fa-xmark" aria-hidden="true"></i></button></div>
    <form method="POST" action="{{ route('admin.finance.vouchers.cancel', $voucher) }}">@csrf<div class="eh-modal-body"><div class="form-group"><label for="why{{ $voucher->id }}">Reason *</label><textarea id="why{{ $voucher->id }}" name="reason" rows="2" required></textarea></div></div>
    <div class="eh-modal-footer"><button type="button" class="btn btn-outline" data-modal-close>Keep</button><button class="btn btn-danger">Cancel voucher</button></div></form>
    </div></div>
    @endif
@endforeach

@if($canManage)
<div class="eh-modal" id="newVoucher" aria-hidden="true"><div class="eh-modal-dialog eh-modal-lg">
<div class="eh-modal-header"><div><h2>Prepare payment voucher</h2><p>Payee, amount and budget line come from the requisition or purchase order.</p></div><button type="button" class="eh-modal-close" data-modal-close aria-label="Close"><i class="fas fa-xmark" aria-hidden="true"></i></button></div>
<form method="POST" action="{{ route('admin.finance.vouchers.store') }}" data-voucher-form>@csrf
<div class="eh-modal-body"><div class="modal-grid">
    <fieldset class="form-group full" style="border:0;padding:0;margin:0"><legend><strong>Pay for</strong></legend>
        <label class="modal-check"><input type="radio" name="source" value="requisition" @checked(old('source', $readyRequisitions->isNotEmpty() || $fromRequisition ? 'requisition' : ($readyOrders->isNotEmpty() ? 'purchase_order' : 'direct')) === 'requisition')> <span>An approved requisition ({{ $readyRequisitions->count() }})</span></label>
        <label class="modal-check"><input type="radio" name="source" value="purchase_order" @checked(old('source', $readyRequisitions->isEmpty() && ! $fromRequisition && $readyOrders->isNotEmpty() ? 'purchase_order' : '') === 'purchase_order')> <span>A purchase order ({{ $readyOrders->count() }})</span></label>
        <label class="modal-check"><input type="radio" name="source" value="direct" @checked(old('source', $readyRequisitions->isEmpty() && ! $fromRequisition && $readyOrders->isEmpty() ? 'direct' : '') === 'direct')> <span>A direct payment against a budget line</span></label>
    </fieldset>
    <div class="form-group full" data-source="requisition"><label for="v-req">Requisition</label><select id="v-req" name="finance_requisition_id"><option value="">Choose...</option>@foreach($readyRequisitions as $r)<option value="{{ $r->id }}" @selected((int) old('finance_requisition_id', $fromRequisition) === $r->id)>{{ $r->requisition_number }} · {{ $r->payee_name ?: $r->requester?->name }} · {{ $r->currency }} {{ number_format((float) $r->amount, 2) }}</option>@endforeach</select></div>
    <div class="form-group full" data-source="purchase_order"><label for="v-po">Purchase order</label><select id="v-po" name="purchase_order_id"><option value="">Choose...</option>@foreach($readyOrders as $po)<option value="{{ $po->id }}" @selected((int) old('purchase_order_id') === $po->id)>{{ $po->po_number }} · {{ $po->supplier?->name }} · {{ $po->currency }} {{ number_format((float) $po->total_amount, 2) }}{{ $po->purchaseRequest?->budget_line_id ? '' : ' (no budget line)' }}</option>@endforeach</select></div>
    <div class="form-group full" data-source="direct"><label for="v-line">Budget line</label>@include('finance.partials.budget-line-select', ['id' => 'v-line', 'selected' => old('budget_line_id')])</div>
    <div class="form-group" data-source="direct"><label for="v-payee">Payee</label><input id="v-payee" name="payee_name" value="{{ old('payee_name') }}" maxlength="190"></div>
    <div class="form-group" data-source="direct"><label for="v-amount">Amount</label><input id="v-amount" type="number" step=".01" min="0.01" name="amount" value="{{ old('amount') }}"></div>
    @include('finance.partials.gl-code-field', ['prefix' => 'v', 'automatic' => 'Automatic (from the requisition or budget line)'])
    <div class="form-group"><label for="v-method">Payment method *</label><select id="v-method" name="payment_method" required>@foreach(\App\Models\PaymentVoucher::METHODS as $k => $label)<option value="{{ $k }}" @selected(old('payment_method') === $k)>{{ $label }}</option>@endforeach</select></div>
    <div class="form-group"><label for="v-date">Voucher date *</label><input id="v-date" type="date" name="voucher_date" value="{{ old('voucher_date', now()->format('Y-m-d')) }}" required></div>
    <div class="form-group full"><label for="v-desc">Description</label><input id="v-desc" name="description" value="{{ old('description') }}" maxlength="2000" placeholder="Filled from the requisition or order if left blank"></div>
    <div class="form-group full"><label for="v-notes">Notes</label><textarea id="v-notes" name="notes" rows="2">{{ old('notes') }}</textarea></div>
</div></div>
<div class="eh-modal-footer"><button type="button" class="btn btn-outline" data-modal-close>Cancel</button><button class="btn btn-primary">Prepare voucher</button></div>
</form></div></div>
<script>
document.addEventListener('DOMContentLoaded', function () {
    const form = document.querySelector('[data-voucher-form]');
    const sync = () => { const v = form.querySelector('[name=source]:checked')?.value; form.querySelectorAll('[data-source]').forEach(el => { el.hidden = el.dataset.source !== v; }); };
    form.addEventListener('change', sync); sync();
    @if($fromRequisition || old('source')) document.querySelector('[data-modal-open="newVoucher"]')?.click(); @endif
});
</script>
@endif
@endsection
