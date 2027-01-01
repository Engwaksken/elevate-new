@extends('layouts.admin')
@section('title',$refund->reference.' | My Refunds')
@section('content')
@php
    $editable = $refund->isEditable();
    // Neutral words for the claimant: a possible duplicate is a question for Finance, not an accusation.
    $receiptLabel = fn ($r) => match ($r->status) { 'matched', 'manually_verified' => 'Checked', 'pending', 'failed' => $editable ? 'Attached' : 'Waiting to be checked', default => 'Finance is checking it' };
    $returned = $refund->status === 'returned' || $refund->status === 'rejected' ? $refund->approvalActions->whereIn('action', ['returned', 'rejected'])->last() : null;
    $missing = $refund->items->filter(fn ($i) => $i->receipts->isEmpty());
@endphp
<div class="admin-page-header">
    <div><span class="admin-eyebrow"><a href="{{ route('staff.refunds.index') }}">My Refunds</a></span><h1>{{ $refund->reference }}</h1><p>{{ $refund->statusLabel() }}. {{ $refund->nextStep() }}</p></div>
    @if($editable)<div class="admin-page-actions">
        <a class="btn btn-outline" href="{{ route('staff.refunds.edit', $refund) }}"><i class="fas fa-pen" aria-hidden="true"></i> Edit</a>
        @if($refund->status === 'draft' && $refund->approvalActions->isEmpty())<form method="POST" action="{{ route('staff.refunds.destroy', $refund) }}" onsubmit="return confirm('Delete this draft and its receipts?')">@csrf @method('DELETE')<button class="btn btn-outline">Delete draft</button></form>@endif
    </div>@endif
</div>
@if($errors->any())<div class="alert alert-danger" role="alert">@foreach($errors->all() as $e)<div>{{ $e }}</div>@endforeach</div>@endif
@if($returned)<div class="alert alert-info" role="status"><strong>{{ $returned->label() }}:</strong> {{ $returned->comments }}</div>@endif

<section class="admin-panel" style="margin-bottom:16px">
    <dl class="modal-grid" style="margin:0">
        <div class="full"><dt><small>Purpose</small></dt><dd style="margin:0">{{ $refund->purpose }}</dd></div>
        <div><dt><small>Spent</small></dt><dd style="margin:0">{{ \App\Support\Money::show($refund->total_spent, $refund->currency) }}</dd></div>
        <div><dt><small>Claimed</small></dt><dd style="margin:0"><strong>{{ \App\Support\Money::show($refund->amount_requested, $refund->currency) }}</strong>@if($refund->partial_reason)<small class="admin-cell-hint">{{ $refund->partial_reason }}</small>@endif</dd></div>
        <div><dt><small>Charged to</small></dt><dd style="margin:0">{{ $refund->budgetLine?->label() ?? $refund->cost_centre ?? 'Not set yet' }}</dd></div>
        <div><dt><small>Activity or project</small></dt><dd style="margin:0">{{ collect([$refund->activity?->title, $refund->project?->name])->filter()->implode(', ') ?: 'None' }}</dd></div>
        <div><dt><small>Payment</small></dt><dd style="margin:0">{{ \App\Models\PaymentVoucher::METHODS[$refund->payment_method] ?? 'Finance decides' }}{{ $refund->payment_details ? ' · '.$refund->payment_details : '' }}</dd></div>
        @if((float) $refund->paid_amount > 0)<div><dt><small>Paid</small></dt><dd style="margin:0">{{ \App\Support\Money::show($refund->paid_amount, $refund->currency) }}</dd></div>@endif
    </dl>
</section>

<section class="admin-panel" style="margin-bottom:16px">
    <div class="admin-panel-head"><div><h2>Expenses</h2></div></div>
    <div class="admin-table-wrap"><table class="admin-table"><thead><tr><th>Expense</th><th>Date</th><th>Amount</th><th>Receipts</th></tr></thead><tbody>
    @foreach($refund->items as $item)
        <tr><td>{{ $item->description }}<small class="admin-cell-hint">{{ collect([$item->category, $item->supplier])->filter()->implode(' · ') }}</small></td><td>{{ $item->expense_date->format('d M Y') }}</td><td>{{ \App\Support\Money::show($item->amount, $refund->currency) }}</td>
            <td>@forelse($item->receipts as $r)<div>{{ $r->name }}</div>@empty<span class="status-chip rejected">Missing</span>@endforelse</td></tr>
    @endforeach
    </tbody></table></div>
</section>

<section class="admin-panel" style="margin-bottom:16px">
    <div class="admin-panel-head"><div><h2>Receipts</h2><p>PDF, JPG or PNG, up to 10 MB each. Take clear photos that show the total and the date.</p></div></div>
    @if($refund->receipts->isNotEmpty())
    <div class="admin-table-wrap"><table class="admin-table"><thead><tr><th>File</th><th>For</th><th>Status</th>@if($editable)<th class="table-actions">Action</th>@endif</tr></thead><tbody>
    @foreach($refund->receipts as $receipt)
        <tr><td><a href="{{ route('staff.refunds.receipts.file', [$receipt, 'preview' => 1]) }}" data-file-preview data-file-preview-title="{{ $receipt->name }}" target="_blank" rel="noopener"><i class="fas fa-paperclip" aria-hidden="true"></i> {{ $receipt->name }}</a></td>
            <td>{{ $receipt->items->pluck('description')->implode(', ') }}</td><td><span class="status-chip {{ in_array($receipt->status, \App\Models\StaffRefundReceipt::VERIFIED, true) ? 'approved' : 'pending' }}">{{ $receiptLabel($receipt) }}</span></td>
            @if($editable)<td class="table-actions"><form method="POST" action="{{ route('staff.refunds.receipts.destroy', $receipt) }}" onsubmit="return confirm('Remove this receipt?')">@csrf @method('DELETE')<button class="btn-icon danger" aria-label="Remove {{ $receipt->name }}" title="Remove"><i class="fas fa-trash" aria-hidden="true"></i></button></form></td>@endif</tr>
    @endforeach
    </tbody></table></div>
    @endif
    @if($editable)
    <form method="POST" action="{{ route('staff.refunds.receipts.store', $refund) }}" enctype="multipart/form-data" style="margin-top:12px">@csrf
        <div class="form-group"><label for="rf-files">Add receipts</label><input id="rf-files" type="file" name="receipts[]" multiple required accept=".pdf,.jpg,.jpeg,.png"></div>
        <fieldset style="border:0;padding:0;margin:0 0 10px"><legend>They are for</legend>@foreach($refund->items as $item)<label class="modal-check"><input type="checkbox" name="item_ids[]" value="{{ $item->id }}" @checked($refund->items->count() === 1 || $missing->count() === 1 && $missing->first()->id === $item->id)> <span>{{ $item->description }} ({{ \App\Support\Money::show($item->amount, $refund->currency) }})</span></label>@endforeach</fieldset>
        <button class="btn btn-outline"><i class="fas fa-upload" aria-hidden="true"></i> Upload</button>
    </form>
    @endif
</section>

@if($editable)
<section class="admin-panel" style="margin-bottom:16px">
    <div class="admin-panel-head"><div><h2>Submit</h2></div></div>
    @if($missing->isNotEmpty())<p>Attach a receipt for: {{ $missing->pluck('description')->implode(', ') }}.</p>
    @else
    <form method="POST" action="{{ route('staff.refunds.submit', $refund) }}">@csrf
        <label class="modal-check"><input type="checkbox" name="declaration" value="1" required> <span>I spent this money on official work, the receipts are genuine, and I have not claimed it anywhere else.</span></label>
        @if($aiReads)<small class="form-hint">Your receipts are read by an AI service the organisation approved. A person in Finance checks the result.</small>@endif
        <p><button class="btn btn-primary"><i class="fas fa-paper-plane" aria-hidden="true"></i> Submit {{ \App\Support\Money::show($refund->amount_requested, $refund->currency) }}</button></p>
    </form>
    @endif
</section>
@endif

@if($refund->vouchers->isNotEmpty())
<section class="admin-panel" style="margin-bottom:16px">
    <div class="admin-panel-head"><div><h2>Payments</h2></div></div>
    <div class="admin-table-wrap"><table class="admin-table"><thead><tr><th>Date</th><th>Amount</th><th>Reference</th><th>Proof</th></tr></thead><tbody>
    @foreach($refund->vouchers as $v)<tr><td>{{ $v->paid_at?->format('d M Y') }}</td><td>{{ \App\Support\Money::show($v->amount, $v->currency) }}@if($v->status === 'cancelled') <span class="status-chip rejected">Reversed</span>@endif</td><td>{{ \App\Models\PaymentVoucher::METHODS[$v->payment_method] ?? $v->payment_method }} · {{ $v->payment_reference }}</td>
        <td>@forelse($v->proof_documents ?? [] as $n => $file)<a href="{{ route('staff.refunds.proof', [$v, $n, 'preview' => 1]) }}" data-file-preview data-file-preview-title="{{ $file['name'] }}" target="_blank" rel="noopener">{{ $file['name'] }}</a>@empty - @endforelse</td></tr>@endforeach
    </tbody></table></div>
</section>
@endif
@if($refund->approvalActions->isNotEmpty())@include('admin.authorizations.partials.history', ['record' => $refund, 'requester' => true])@endif
@endsection
