{{-- Contract document for the awarded supplier, inside step 4 of the sourcing page. --}}
@php
    $contract = $purchaseRequest->contract;
    $value = fn ($field, $default = null) => old($field, $contract?->{$field} instanceof \Carbon\CarbonInterface ? $contract->{$field}->format('Y-m-d') : ($contract?->{$field} ?? $default));
@endphp
<div style="margin-top:22px;padding-top:16px;border-top:1px solid var(--ad-border,#e4e7ec)">
    <h3 style="margin:0 0 4px;font-size:1rem">Contract document @if($contract)<strong>{{ $contract->contract_number }}</strong> <span class="status-chip {{ $contract->status()[1] }}">{{ $contract->status()[0] }}</span>@endif</h3>
    <p class="form-hint">{{ $contract ? ($contract->sent_at ? 'Sent to '.$contract->sent_to.' on '.$contract->sent_at->format('d M Y H:i').'.' : 'Prepared for '.$awarded->supplier?->name.'.') : 'Prepare the contract for '.$awarded->supplier?->name.' to sign. The items and price come from the request and the awarded quotation.' }}</p>

    @if($contract)
    <p style="display:flex;gap:8px;flex-wrap:wrap">
        <a class="btn btn-outline btn-sm" href="{{ route('admin.procurement.contracts.pdf', $contract) }}"><i class="fas fa-file-pdf" aria-hidden="true"></i> Download contract</a>
        @if($contract->isSigned())<a class="btn btn-outline btn-sm" href="{{ route('admin.procurement.contracts.signed-copy', $contract) }}"><i class="fas fa-file-signature" aria-hidden="true"></i> Signed copy</a>@endif
    </p>
    @endif

    @if($contract && $canApprove && ! $contract->isSigned())
    <form method="POST" action="{{ route('admin.procurement.contracts.send', $contract) }}" class="src-order" style="margin-bottom:14px">@csrf
        <label>Supplier email <input type="email" name="supplier_email" value="{{ $contract->sent_to ?: $supplierEmail }}" maxlength="190" required></label>
        <button class="btn btn-primary btn-sm"><i class="fas fa-paper-plane" aria-hidden="true"></i> {{ $contract->sent_at ? 'Send contract again' : 'Send for signing' }}</button>
    </form>
    <form method="POST" action="{{ route('admin.procurement.contracts.signed', $contract) }}" enctype="multipart/form-data" class="src-order" style="margin-bottom:14px" onsubmit="return confirm('Save the signed copy? The contract and the award cannot be changed after this.')">@csrf
        <label>Signed on <input type="date" name="signed_on" max="{{ now()->format('Y-m-d') }}" value="{{ old('signed_on', now()->format('Y-m-d')) }}" required></label>
        <label>Copy signed by both parties (PDF or image) <input type="file" name="signed_document" accept=".pdf,.jpg,.jpeg,.png" required></label>
        <button class="btn btn-outline btn-sm"><i class="fas fa-upload" aria-hidden="true"></i> Upload signed copy</button>
    </form>
    @endif

    @if($canApprove && ! $contract?->isSigned())
    <details @if($errors->hasAny(['contract_date', 'delivery_date', 'delivery_place', 'payment_terms', 'terms', 'signatory_name', 'signatory_title'])) open @endif>
        <summary><strong>{{ $contract ? 'Edit contract' : 'Prepare contract' }}</strong></summary>
        <form method="POST" action="{{ route('admin.procurement.contracts.save', $purchaseRequest) }}" style="margin-top:12px">@csrf
            <div class="modal-grid">
                <div class="form-group"><label for="con-date">Contract date *</label><input id="con-date" type="date" name="contract_date" value="{{ $value('contract_date', now()->format('Y-m-d')) }}" required></div>
                <div class="form-group"><label for="con-del">Deliver by *</label><input id="con-del" type="date" name="delivery_date" value="{{ $value('delivery_date', ($po?->expected_delivery_date ?? $purchaseRequest->required_date)?->format('Y-m-d')) }}" required></div>
                <div class="form-group full"><label for="con-place">Deliver to *</label><input id="con-place" name="delivery_place" value="{{ $value('delivery_place', rtrim(implode(' ', config('organisation.address_lines')), ', ')) }}" maxlength="255" required></div>
                <div class="form-group"><label for="con-sign">Who signs for {{ config('organisation.short_name') }} *</label><input id="con-sign" name="signatory_name" value="{{ $value('signatory_name') }}" maxlength="190" required></div>
                <div class="form-group"><label for="con-title">Their title</label><input id="con-title" name="signatory_title" value="{{ $value('signatory_title') }}" maxlength="190" placeholder="e.g. Executive Director"></div>
                <div class="form-group full"><label for="con-pay">Payment terms *</label><textarea id="con-pay" name="payment_terms" rows="2" maxlength="2000" required>{{ $value('payment_terms', config('procurement.contract.payment_terms')) }}</textarea></div>
                <div class="form-group full"><label for="con-terms">Terms *</label><textarea id="con-terms" name="terms" rows="10" maxlength="15000" required>{{ $value('terms', config('procurement.contract.terms')) }}</textarea><small class="form-hint">One clause per line; they are numbered in the document.</small></div>
            </div>
            <button class="btn btn-primary btn-sm">Save contract</button>
        </form>
    </details>
    @endif
</div>
