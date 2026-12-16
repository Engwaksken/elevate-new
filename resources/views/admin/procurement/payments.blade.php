@extends('layouts.admin')
@section('title','Supplier payments | ElevateHer360 Administration')
@section('content')
@php
    $canFollowUp = auth()->user()->hasPermission('procurement.create');
    $files = fn ($voucher, $kind) => collect($kind === 'proof' ? $voucher->proof_documents : $voucher->receipt_documents)->map(fn ($f, $i) => ['name' => $f['name'], 'url' => route('admin.procurement.payments.file', [$voucher, $kind, $i])]);
@endphp
<div class="admin-page-header"><div><span class="admin-eyebrow">Procurement</span><h1>Supplier payments</h1><p>Payments finance has made to suppliers. Open the proof of payment, then follow up each supplier's receipt.</p></div></div>
@include('admin.procurement.partials.nav')
@if($errors->any())<div class="alert alert-danger" role="alert">@foreach($errors->all() as $e)<div>{{ $e }}</div>@endforeach</div>@endif

<div class="admin-stats-grid compact">
    @foreach([['paid', 'Payments made', 'fa-money-check-dollar', null], ['awaiting', 'Receipts awaited', 'fa-hourglass-half', 'awaiting'], ['received', 'Receipts received', 'fa-receipt', 'received']] as [$key, $label, $icon, $filter])
        <a class="admin-stat" href="{{ route('admin.procurement.payments.index', array_filter(['receipt' => $filter])) }}" style="text-decoration:none;color:inherit"><span class="admin-stat-icon"><i class="fas {{ $icon }}" aria-hidden="true"></i></span><div><small>{{ $label }}</small><strong>{{ number_format($stats[$key]) }}</strong></div></a>
    @endforeach
</div>

<div class="admin-panel">
<form method="GET" class="admin-toolbar">
    <input type="search" name="search" value="{{ request('search') }}" placeholder="Search supplier, voucher, order or reference..." aria-label="Search">
    <select name="receipt" aria-label="Receipt"><option value="">All receipts</option><option value="awaiting" @selected($receipt === 'awaiting')>Receipt awaited</option><option value="received" @selected($receipt === 'received')>Receipt received</option></select>
    <button class="btn btn-primary btn-sm">Apply</button><a class="btn btn-outline btn-sm" href="{{ route('admin.procurement.payments.index') }}">Reset</a>
</form>
<div class="admin-table-wrap"><table class="admin-table">
<thead><tr><th>Supplier</th><th>Amount</th><th>Paid</th><th>Proof of payment</th><th>Receipt</th>@if($canFollowUp)<th class="table-actions">Actions</th>@endif</tr></thead>
<tbody>
@forelse($payments as $voucher)
    <tr>
        <td><strong>{{ $voucher->payee_name }}</strong><small class="admin-cell-hint">{{ $voucher->purchaseOrder?->po_number ?? 'Direct payment' }} · {{ $voucher->voucher_number }}</small></td>
        <td>{{ $voucher->currency }} {{ number_format((float) $voucher->amount, 2) }}</td>
        <td>{{ $voucher->paid_at?->format('d M Y') }}<small class="admin-cell-hint">{{ $voucher->payment_reference }}</small></td>
        <td>
            @forelse($files($voucher, 'proof') as $file)<a href="{{ $file['url'] }}" style="display:block"><i class="fas fa-paperclip" aria-hidden="true"></i> {{ \Illuminate\Support\Str::limit($file['name'], 34) }}</a>@empty Not attached by finance @endforelse
            <small class="admin-cell-hint">{{ $voucher->proof_sent_at ? 'Sent to '.$voucher->proof_sent_to.' on '.$voucher->proof_sent_at->format('d M Y') : 'Not sent to the supplier' }}</small>
        </td>
        <td>
            @if($voucher->receipt_recorded_at)
                <span class="status-chip approved">Received</span>
                @foreach($files($voucher, 'receipt') as $file)<a href="{{ $file['url'] }}" style="display:block"><i class="fas fa-paperclip" aria-hidden="true"></i> {{ \Illuminate\Support\Str::limit($file['name'], 34) }}</a>@endforeach
                <small class="admin-cell-hint">{{ collect([$voucher->receipt_number, $voucher->receipt_date?->format('d M Y')])->filter()->implode(' · ') }}</small>
            @else
                <span class="status-chip pending">Awaited</span>
                <small class="admin-cell-hint">{{ $voucher->receipt_reminded_at ? 'Reminded '.$voucher->receipt_reminders.' time(s), last '.$voucher->receipt_reminded_at->format('d M Y') : 'No reminder sent' }}</small>
            @endif
        </td>
        @if($canFollowUp)
        <td class="table-actions"><div class="action-group">
            @if(! $voucher->receipt_recorded_at && $voucher->proof_documents)<button type="button" class="btn btn-outline btn-sm" data-modal-open="remind{{ $voucher->id }}"><i class="fas fa-paper-plane" aria-hidden="true"></i> Send reminder</button>@endif
            <button type="button" class="btn {{ $voucher->receipt_recorded_at ? 'btn-outline' : 'btn-primary' }} btn-sm" data-modal-open="receipt{{ $voucher->id }}">{{ $voucher->receipt_recorded_at ? 'Replace receipt' : 'Add receipt' }}</button>
        </div></td>
        @endif
    </tr>
@empty
    <tr><td colspan="{{ $canFollowUp ? 6 : 5 }}"><div class="admin-empty">No supplier payments to show.</div></td></tr>
@endforelse
</tbody></table></div>
<div class="admin-pagination">{{ $payments->links() }}</div>
</div>

@if($canFollowUp)
@foreach($payments as $voucher)
    @if(! $voucher->receipt_recorded_at && $voucher->proof_documents)
    <div class="eh-modal" id="remind{{ $voucher->id }}" aria-hidden="true"><div class="eh-modal-dialog">
    <div class="eh-modal-header"><div><h2>Remind {{ $voucher->payee_name }}</h2><p>Asks for the receipt and attaches the proof of payment again. Replies come to you.</p></div><button type="button" class="eh-modal-close" data-modal-close aria-label="Close"><i class="fas fa-xmark" aria-hidden="true"></i></button></div>
    <form method="POST" action="{{ route('admin.procurement.payments.remind', $voucher) }}">@csrf<div class="eh-modal-body"><div class="form-group"><label for="email{{ $voucher->id }}">Supplier email *</label><input id="email{{ $voucher->id }}" type="email" name="email" required maxlength="190" value="{{ $voucher->proof_sent_to ?: $voucher->supplier?->email }}"></div></div>
    <div class="eh-modal-footer"><button type="button" class="btn btn-outline" data-modal-close>Cancel</button><button class="btn btn-primary">Send reminder</button></div></form>
    </div></div>
    @endif
    <div class="eh-modal" id="receipt{{ $voucher->id }}" aria-hidden="true"><div class="eh-modal-dialog">
    <div class="eh-modal-header"><div><h2>Receipt from {{ $voucher->payee_name }}</h2><p>{{ $voucher->currency }} {{ number_format((float) $voucher->amount, 2) }} · {{ $voucher->voucher_number }}</p></div><button type="button" class="eh-modal-close" data-modal-close aria-label="Close"><i class="fas fa-xmark" aria-hidden="true"></i></button></div>
    <form method="POST" action="{{ route('admin.procurement.payments.receipt', $voucher) }}" enctype="multipart/form-data">@csrf<div class="eh-modal-body"><div class="modal-grid">
        <div class="form-group full"><label for="rfile{{ $voucher->id }}">Receipt *</label><input id="rfile{{ $voucher->id }}" type="file" name="receipt[]" multiple data-max-files="{{ \App\Models\PaymentVoucher::MAX_FILES }}" accept=".pdf,.jpg,.jpeg,.png"><small class="form-hint">PDF or image, up to 5 MB each.</small></div>
        <div class="form-group"><label for="rno{{ $voucher->id }}">Receipt number</label><input id="rno{{ $voucher->id }}" name="receipt_number" maxlength="100" value="{{ $voucher->receipt_number }}"></div>
        <div class="form-group"><label for="rdate{{ $voucher->id }}">Receipt date</label><input id="rdate{{ $voucher->id }}" type="date" name="receipt_date" max="{{ now()->format('Y-m-d') }}" value="{{ $voucher->receipt_date?->format('Y-m-d') }}"></div>
    </div></div><div class="eh-modal-footer"><button type="button" class="btn btn-outline" data-modal-close>Cancel</button><button class="btn btn-primary">Save receipt</button></div></form>
    </div></div>
@endforeach
@endif
@endsection
