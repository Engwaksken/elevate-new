{{-- Acknowledgement forms of one approved/paid requisition. Expects $requisition (with acknowledgements). Used on My Requisitions and in finance. --}}
@php
    $forms = $requisition->acknowledgements;
    $accounted = (float) $forms->where('status', 'verified')->sum('amount');
    $recorded = (float) $forms->sum('amount');
    $chip = ['pending' => 'pending', 'received' => 'submitted', 'verified' => 'active', 'queried' => 'rejected'];
    $pid = 'ack'.$requisition->id;
@endphp
<p style="margin:0 0 8px">
    <strong>Accounted:</strong> {{ $requisition->currency }} {{ number_format($accounted, 0) }} of {{ number_format((float) $requisition->amount, 0) }} checked
    · {{ number_format($recorded, 0) }} on {{ $forms->count() }} form(s)
    @if($forms->isNotEmpty()) · <a href="{{ route('admin.finance.acknowledgements.batch', $requisition) }}"><i class="fas fa-print" aria-hidden="true"></i> Print all forms</a>@endif
</p>
@if($forms->isNotEmpty())
<div class="admin-table-wrap"><table class="admin-table">
    <thead><tr><th>Payee</th><th>Amount</th><th>Status</th><th>Signed form</th><th class="table-actions"></th></tr></thead>
    <tbody>
    @foreach($forms as $form)
        <tr>
            <td>{{ $form->payee_name }}<small class="admin-cell-hint">{{ $form->reference_number }}{{ $form->payee_phone ? ' · '.$form->payee_phone : '' }}</small></td>
            <td>{{ number_format((float) $form->amount, 0) }}</td>
            <td><span class="status-chip {{ $chip[$form->status] ?? $form->status }}">{{ \App\Models\PaymentAcknowledgement::STATUS_LABELS[$form->status] ?? $form->status }}</span>@if($form->check_notes)<small class="admin-cell-hint">{{ $form->check_notes }}</small>@endif</td>
            <td>
                @if($form->signed_document_path)<a href="{{ route('admin.finance.acknowledgements.document', $form) }}">View</a>@endif
                @if($form->status !== 'verified')
                    <form method="POST" action="{{ route('admin.finance.acknowledgements.upload', $form) }}" enctype="multipart/form-data" style="display:flex;gap:4px;align-items:center;margin-top:4px">@csrf
                        <input type="file" name="signed_document" accept=".pdf,.jpg,.jpeg,.png" required aria-label="Signed form for {{ $form->payee_name }}" style="max-width:190px;font-size:.8rem">
                        <button class="btn btn-outline btn-sm">{{ $form->signed_document_path ? 'Replace' : 'Upload' }}</button>
                    </form>
                @endif
            </td>
            <td class="table-actions"><div class="action-group">
                <a class="btn-icon" href="{{ route('admin.finance.acknowledgements.pdf', $form) }}" title="Print form" aria-label="Print form for {{ $form->payee_name }}"><i class="fas fa-file-pdf" aria-hidden="true"></i></a>
                @if($form->status !== 'verified')
                <form method="POST" action="{{ route('admin.finance.acknowledgements.destroy', $form) }}" onsubmit="return confirm('Delete this form?')">@csrf @method('DELETE')<button class="btn-icon danger" title="Delete" aria-label="Delete form for {{ $form->payee_name }}"><i class="fas fa-trash" aria-hidden="true"></i></button></form>
                @endif
            </div></td>
        </tr>
    @endforeach
    </tbody>
</table></div>
@endif
<details style="margin-top:10px" @if($forms->isEmpty()) open @endif>
    <summary><strong>Add acknowledgement forms</strong> (one per payee)</summary>
    <form method="POST" action="{{ route('admin.finance.acknowledgements.store') }}" style="margin-top:8px" data-payees-form>@csrf
        <input type="hidden" name="finance_requisition_id" value="{{ $requisition->id }}">
        <div class="modal-grid">
            <div class="form-group"><label for="{{ $pid }}-event">Activity / event *</label><input id="{{ $pid }}-event" name="event_name" required value="{{ $requisition->conceptNote?->title ?? $requisition->activity?->title ?? \Illuminate\Support\Str::limit($requisition->purpose, 120, '') }}"></div>
            <div class="form-group"><label for="{{ $pid }}-loc">Location</label><input id="{{ $pid }}-loc" name="location" value="{{ $requisition->conceptNote?->location }}"></div>
            <div class="form-group"><label for="{{ $pid }}-date">Date of activity</label><input id="{{ $pid }}-date" type="date" name="event_date" value="{{ $requisition->conceptNote?->start_date?->format('Y-m-d') }}"></div>
            <div class="form-group"><label for="{{ $pid }}-paid">Paid on</label><input id="{{ $pid }}-paid" type="date" name="paid_on"></div>
            <div class="form-group"><label for="{{ $pid }}-desc">Being paid for *</label><input id="{{ $pid }}-desc" name="description" required placeholder="e.g. Transport refund"></div>
            <div class="form-group"><label for="{{ $pid }}-payer">Name of payer</label><input id="{{ $pid }}-payer" name="payer_name" value="{{ $requisition->requester?->name }}"></div>
        </div>
        <div style="display:grid;grid-template-columns:2fr 2fr 1.2fr 80px 120px;gap:6px;font-weight:600;font-size:.85rem"><span>Full name *</span><span>Address</span><span>Phone</span><span>Qty</span><span>Unit price</span></div>
        <div data-payee-rows>
            @for($r = 0; $r < 3; $r++)
            <div data-payee-row style="display:grid;grid-template-columns:2fr 2fr 1.2fr 80px 120px;gap:6px;margin-top:4px">
                <input name="payees[{{ $r }}][name]" aria-label="Payee name">
                <input name="payees[{{ $r }}][address]" aria-label="Payee address">
                <input name="payees[{{ $r }}][phone]" aria-label="Payee phone">
                <input type="number" step="any" min="0.01" name="payees[{{ $r }}][quantity]" value="1" aria-label="Quantity">
                <input type="number" step="any" min="0" name="payees[{{ $r }}][unit_price]" aria-label="Unit price">
            </div>
            @endfor
        </div>
        <p style="display:flex;gap:8px;margin-top:8px"><button type="button" class="btn btn-outline btn-sm" data-add-payee><i class="fas fa-plus" aria-hidden="true"></i> More payees</button><button class="btn btn-primary btn-sm">Create forms</button></p>
    </form>
</details>
@once
<script>
document.addEventListener('click', function (e) {
    const add = e.target.closest('[data-add-payee]');
    if (!add) return;
    const rows = add.closest('form').querySelector('[data-payee-rows]');
    const next = rows.children.length;
    const row = rows.lastElementChild.cloneNode(true);
    row.querySelectorAll('input').forEach(i => { i.name = i.name.replace(/payees\[\d+\]/, 'payees[' + next + ']'); i.value = i.name.endsWith('[quantity]') ? 1 : ''; });
    rows.appendChild(row);
});
</script>
@endonce
