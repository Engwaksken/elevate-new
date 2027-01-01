{{-- One refund claim for Finance and the Executive Director: a dialog over the list (see partials/record-modal-host). --}}
@php
    $user = auth()->user();
    $team = \App\Support\FinanceRoles::isTeam($user);
    $money = fn (int $minor) => \App\Support\Money::show(\App\Support\Money::decimal($minor), $record->currency);
    $chips = ['matched' => 'approved', 'manually_verified' => 'approved', 'pending' => 'pending'];
    $formReceipt = (int) old('_receipt');
    $discuss = $record->discussableBy($user);
    $tabs = array_filter([
        'decision' => ['label' => 'Approval', 'icon' => 'fa-stamp', 'fields' => ['decision', 'comments', 'version']],
        'claim' => ['label' => 'Claim', 'icon' => 'fa-file-lines'],
        'receipts' => ['label' => 'Receipts ('.$record->receipts->count().')', 'icon' => 'fa-paperclip', 'fields' => ['merchant', 'receipt_number', 'receipt_date', 'currency', 'total', 'tax', 'discrepancy_note']],
        'payment' => $canPay || $record->vouchers->isNotEmpty() ? ['label' => 'Payment', 'icon' => 'fa-money-bill-wave', 'fields' => ['amount', 'payment_method', 'payment_reference', 'paid_on', 'paid_from_account', 'proof', 'proof.*']] : null,
        'talk' => $discuss ? ['label' => 'Discussion', 'icon' => 'fa-comments', 'fields' => ['body', 'parent_id', 'files', 'files.*', 'mentions', 'mentions.*']] : null,
        'history' => ['label' => 'History', 'icon' => 'fa-clock-rotate-left'],
    ]);
@endphp
<div class="eh-modal is-open" id="recordModal" data-record-modal role="dialog" aria-modal="true" aria-labelledby="recordModalTitle"><div class="eh-modal-dialog eh-modal-lg" tabindex="-1">
<style>
.rc-card{display:grid;grid-template-columns:minmax(220px,340px) minmax(0,1fr);gap:16px;padding:14px 0;border-top:1px solid #eaecf0}
.rc-view{border:1px solid #e4e7ec;border-radius:8px;overflow:hidden;background:#f9fafb;min-height:180px;text-align:center}
.rc-view img{width:100%;height:auto;display:block}.rc-view iframe{width:100%;height:340px;border:0;display:block}
@media(max-width:800px){.rc-card{grid-template-columns:1fr}}
</style>
<div class="eh-modal-header"><div><h2 id="recordModalTitle">{{ $record->reference }}</h2><p>{{ $record->staff_name }}{{ $record->staff_number ? ' ('.$record->staff_number.')' : '' }}{{ $record->department ? ' · '.$record->department : '' }} · {{ $record->statusLabel() }}</p></div><button type="button" class="eh-modal-close" data-modal-close aria-label="Close"><i class="fas fa-xmark" aria-hidden="true"></i></button></div>
<div class="eh-modal-body">
@include('partials.record-modal-messages')
<x-form-tabs id="refund-check" label="Refund claim" :tabs="$tabs" :active="old('_tab', session('record_tab', $canPay && ! $errors->any() ? 'payment' : null))">
<x-form-tab name="decision">@include('admin.authorizations.partials.decision')</x-form-tab>
<x-form-tab name="claim">
    <dl class="modal-grid" style="margin:0 0 14px">
        <div class="full"><dt><small>Purpose</small></dt><dd style="margin:0">{{ $record->purpose }}</dd></div>
        <div><dt><small>Charged to</small></dt><dd style="margin:0">{{ $record->budgetLine?->label() ?? $record->cost_centre ?? 'Not set' }}</dd></div>
        <div><dt><small>Programme, project or activity</small></dt><dd style="margin:0">{{ $record->workLabel() ?? 'None' }}</dd></div>
        <div><dt><small>Pay by</small></dt><dd style="margin:0">{{ \App\Models\PaymentVoucher::METHODS[$record->payment_method] ?? 'Not given' }}@if($team && $record->payment_details)<small class="admin-cell-hint">{{ $record->payment_details }}</small>@endif</dd></div>
        @if($record->partial_reason)<div><dt><small>Claims part of {{ \App\Support\Money::show($record->total_spent, $record->currency) }}</small></dt><dd style="margin:0">{{ $record->partial_reason }}</dd></div>@endif
    </dl>
    <div class="admin-table-wrap"><table class="admin-table"><thead><tr><th>Expense</th><th>Date</th><th>Amount</th><th>Receipts</th></tr></thead><tbody>
        @foreach($record->items as $item)<tr><td>{{ $item->description }}<small class="admin-cell-hint">{{ collect([$item->category, $item->supplier])->filter()->implode(' · ') }}</small></td><td>{{ $item->expense_date->format('d M Y') }}</td><td>{{ \App\Support\Money::show($item->amount, $record->currency) }}</td><td>{{ $item->receipts->pluck('name')->implode(', ') ?: 'None' }}</td></tr>@endforeach
    </tbody></table></div>
</x-form-tab>
<x-form-tab name="receipts">
    <div class="admin-stats-grid compact">
        @foreach(['Claimed' => $money($summary['requested']), 'Verified receipts' => $money($summary['verified']), 'Difference' => ($summary['difference'] < 0 ? '-' : '').$money(abs($summary['difference'])), 'Still to check' => $summary['unresolved']->count()] as $label => $value)
            <div class="admin-stat"><div><small>{{ $label }}</small><strong>{{ $value }}</strong></div></div>
        @endforeach
    </div>
    @if($record->discrepancy_note)<p><strong>Difference explained:</strong> {{ $record->discrepancy_note }}</p>
    @elseif($summary['needs_note'] && $canCheck && $summary['unresolved']->isEmpty())
        <form method="POST" action="{{ route('admin.finance.refunds.justify', $record) }}">@csrf<div class="form-group"><label for="rc-note">The receipts and the claim do not agree. Explain why it can still go ahead, or return the claim.</label><textarea id="rc-note" name="discrepancy_note" rows="2" required maxlength="2000">{{ old('discrepancy_note') }}</textarea></div><div class="auth-actions"><button class="btn btn-outline">Save explanation</button></div></form>
    @endif
    @foreach($record->receipts as $receipt)
        @php $image = str_starts_with($receipt->mime, 'image/'); $url = route('staff.refunds.receipts.file', $receipt); $use = $formReceipt === $receipt->id; $twin = $duplicates[$receipt->id] ?? null; @endphp
        <div class="rc-card" id="receipt-{{ $receipt->id }}">
            <div>@if($team)<div class="rc-view">@if($image)<img src="{{ $url }}?preview=raw" alt="Receipt {{ $receipt->name }}" loading="lazy">@else<iframe src="{{ $url }}?preview=raw" title="Receipt {{ $receipt->name }}" loading="lazy"></iframe>@endif</div>
                <a href="{{ $url }}?preview=1" data-file-preview data-file-preview-title="{{ $receipt->name }}" target="_blank" rel="noopener">Open {{ $receipt->name }}</a>@else{{ $receipt->name }}@endif</div>
            <div>
                <p style="margin-top:0"><span class="status-chip {{ $chips[$receipt->status] ?? 'rejected' }}">{{ \App\Models\StaffRefundReceipt::STATUS_LABELS[$receipt->status] }}</span> for {{ $receipt->items->pluck('description')->implode(', ') }}
                    @if($receipt->verifier)<small class="admin-cell-hint">Checked by {{ $receipt->verifier->name }}, {{ $receipt->verified_at?->format('d M Y H:i') }}</small>@elseif($receipt->read_at)<small class="admin-cell-hint">Read by AI, {{ $receipt->confidence }}% confident</small>@endif</p>
                @if($receipt->note)<p>{{ $receipt->note }}</p>@endif
                @if($twin && $team)<p>Compare with <a href="{{ route('staff.refunds.receipts.file', [$twin, 'preview' => 1]) }}" data-file-preview data-file-preview-title="{{ $twin->name }}" target="_blank" rel="noopener">{{ $twin->name }}</a> on {{ $twin->refund?->reference }}.</p>@endif
                @if($canCheck)
                <form method="POST" action="{{ route('admin.finance.refunds.receipts.verify', $receipt) }}">@csrf<input type="hidden" name="_receipt" value="{{ $receipt->id }}"><input type="hidden" name="_tab" value="receipts"><div class="modal-grid">
                    @foreach([['merchant', 'Paid to', 'text', true], ['receipt_number', 'Receipt number', 'text', false], ['receipt_date', 'Receipt date', 'date', true], ['currency', 'Currency', 'text', true], ['total', 'Total paid', 'number', true], ['tax', 'Tax', 'number', false]] as [$field, $label, $type, $required])
                        @php $value = $field === 'receipt_date' ? $receipt->receipt_date?->toDateString() : ($receipt->{$field} ?? ($field === 'currency' ? $record->currency : null)); @endphp
                        <div class="form-group"><label for="rc-{{ $receipt->id }}-{{ $field }}">{{ $label }}{{ $required ? ' *' : '' }}</label><input id="rc-{{ $receipt->id }}-{{ $field }}" type="{{ $type }}" name="{{ $field }}" value="{{ $use ? old($field) : $value }}" @if($type === 'number') step="0.01" min="0" @endif @required($required)></div>
                    @endforeach
                    <div class="form-group full"><label for="rc-{{ $receipt->id }}-reason">What did you check? *</label><input id="rc-{{ $receipt->id }}-reason" name="reason" value="{{ $use ? old('reason') : '' }}" required maxlength="1000"></div>
                </div><div class="auth-actions"><button class="btn btn-outline">Confirm receipt</button></div></form>
                @else
                <p>{{ collect([$receipt->merchant, $receipt->receipt_number ? 'no. '.$receipt->receipt_number : null, $receipt->receipt_date?->format('d M Y'), $receipt->total !== null ? \App\Support\Money::show($receipt->total, $receipt->currency) : null])->filter()->implode(' · ') ?: 'No details recorded.' }}</p>
                @endif
                @if($receipt->checks->isNotEmpty())<details><summary>Checks ({{ $receipt->checks->count() }})</summary><ul>@foreach($receipt->checks as $check)<li>{{ $check->created_at?->format('d M Y H:i') }}, {{ $check->user?->name ?? 'AI' }}: {{ $check->reason ?? 'read automatically' }}. Total {{ $check->old_values['total'] ?? 'none' }} to {{ $check->new_values['total'] ?? 'none' }}.</li>@endforeach</ul></details>@endif
            </div>
        </div>
    @endforeach
</x-form-tab>
@isset($tabs['payment'])
<x-form-tab name="payment">
@if($canPay)
<section class="admin-panel" style="margin-bottom:16px">
    <div class="admin-panel-head"><div><h2>Record payment</h2><p>{{ $money($record->outstandingMinor()) }} to pay{{ (float) $record->paid_amount > 0 ? ', '.\App\Support\Money::show($record->paid_amount, $record->currency).' already paid' : '' }}.</p></div></div>
    <form method="POST" action="{{ route('admin.finance.refunds.pay', $record) }}" enctype="multipart/form-data">@csrf<div class="modal-grid">
        <div class="form-group"><label for="pay-amount">Amount *</label><input id="pay-amount" type="number" step="0.01" min="0.01" name="amount" value="{{ old('amount', \App\Support\Money::decimal($record->outstandingMinor())) }}" required></div>
        <div class="form-group"><label for="pay-method">Method *</label><select id="pay-method" name="payment_method" required>@foreach(\App\Models\PaymentVoucher::METHODS as $k => $label)<option value="{{ $k }}" @selected(old('payment_method', $record->payment_method) === $k)>{{ $label }}</option>@endforeach</select></div>
        <div class="form-group"><label for="pay-ref">Payment reference *</label><input id="pay-ref" name="payment_reference" value="{{ old('payment_reference') }}" required maxlength="150"></div>
        <div class="form-group"><label for="pay-on">Paid on *</label><input id="pay-on" type="date" name="paid_on" value="{{ old('paid_on', today()->toDateString()) }}" max="{{ today()->toDateString() }}" required></div>
        <div class="form-group"><label for="pay-from">Paid from</label><input id="pay-from" name="paid_from_account" value="{{ old('paid_from_account') }}" list="pay-accounts" maxlength="120"><datalist id="pay-accounts">@foreach($accounts as $account)<option value="{{ $account }}">@endforeach</datalist></div>
        <div class="form-group"><label for="pay-proof">Proof of payment</label><input id="pay-proof" type="file" name="proof[]" multiple accept=".pdf,.jpg,.jpeg,.png"></div>
    </div><div class="auth-actions"><button class="btn btn-primary">Record payment</button></div></form>
</section>
@endif
@if($record->vouchers->isNotEmpty())
<section class="admin-panel" style="margin-bottom:16px">
    <div class="admin-panel-head"><div><h2>Payments</h2></div></div>
    <div class="admin-table-wrap"><table class="admin-table"><thead><tr><th>Voucher</th><th>Paid on</th><th>Amount</th><th>Reference</th><th>Proof</th></tr></thead><tbody>
    @foreach($record->vouchers as $v)
        <tr><td>{{ $v->voucher_number }}<small class="admin-cell-hint">by {{ $v->payer?->name }}</small></td><td>{{ $v->paid_at?->format('d M Y') }}</td><td>{{ \App\Support\Money::show($v->amount, $v->currency) }}@if($v->status === 'cancelled') <span class="status-chip rejected">Reversed</span>@endif</td><td>{{ \App\Models\PaymentVoucher::METHODS[$v->payment_method] ?? $v->payment_method }} · {{ $v->payment_reference }}</td>
            <td>@if($team)@foreach($v->proof_documents ?? [] as $n => $file)<a href="{{ route('staff.refunds.proof', [$v, $n, 'preview' => 1]) }}" data-file-preview data-file-preview-title="{{ $file['name'] }}" target="_blank" rel="noopener">{{ $file['name'] }}</a> @endforeach @endif</td></tr>
    @endforeach
    </tbody></table></div>
</section>
@foreach($record->vouchers as $v)
@continue(! ($v->status === 'paid' && \App\Support\FinanceRoles::approves($user) && (int) $v->paid_by !== (int) $user->id && (int) $record->user_id !== (int) $user->id))
<details style="margin:0 0 12px" @if((int) old('_voucher') === $v->id) open @endif><summary style="cursor:pointer">Reverse {{ $v->voucher_number }}</summary>
    <form method="POST" action="{{ route('admin.finance.refunds.reverse', $v) }}" style="margin-top:10px">@csrf<input type="hidden" name="_tab" value="payment"><input type="hidden" name="_voucher" value="{{ $v->id }}">
        <p class="form-hint" style="margin:0 0 8px">Use this if the payment bounced or was recorded by mistake. It does not move money.</p>
        <div class="form-group"><label for="rev-{{ $v->id }}">Reason *</label><textarea id="rev-{{ $v->id }}" name="reason" rows="2" required maxlength="500">{{ (int) old('_voucher') === $v->id ? old('reason') : '' }}</textarea></div>
        <div class="auth-actions"><button class="btn btn-outline">Reverse payment</button></div>
    </form>
</details>
@endforeach
@endif
</x-form-tab>
@endisset
@if($discuss)<x-form-tab name="talk">@include('admin.authorizations.partials.discussion')</x-form-tab>@endif
<x-form-tab name="history">@include('admin.authorizations.partials.history')</x-form-tab>
</x-form-tabs>
</div>
<div class="eh-modal-footer"><button type="button" class="btn btn-outline" data-modal-close>Close</button></div>
</div></div>
