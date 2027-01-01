@extends('layouts.admin')
@section('title','Sourcing '.$purchaseRequest->request_number.' | ElevateHer360 Administration')
@section('content')
@php
    $user = auth()->user();
    $canCreate = $user->hasPermission('procurement.create');
    $canApprove = $user->hasPermission('procurement.approve');
    $status = $evaluation?->status;
    $editable = ! $evaluation || $evaluation->isEditable();
    $awarded = $status === 'awarded' ? $evaluation->awardedQuotation : null;
    $po = $purchaseRequest->purchaseOrders->first();
    // Scoring is optional. Once a committee is scoring, only administrators can award before it is closed.
    $canAward = $canApprove && ! $po && $purchaseRequest->quotations->isNotEmpty() && ($user->isSuperAdmin() || $status !== 'open');
    $supplierEmail = $awarded ? ($awarded->supplier?->email ?: $purchaseRequest->quotationRequests->firstWhere('supplier_id', $awarded->supplier_id)?->sent_to) : null;
    $scored = ($results['submitted'] ?? 0) > 0;
    // Why suppliers cannot be asked now; shown in the window instead of a button that does nothing.
    $requestBlock = match (true) {
        (bool) $po => 'The purchase order has already been raised.',
        ! $editable => 'The evaluation has started, so no more quotations can be requested.',
        $purchaseRequest->usesAuthorization() && ! $purchaseRequest->canBeSourced() => 'The Executive Director has to authorize this request before suppliers are asked to quote.',
        ! $purchaseRequest->canBeSourced() => 'This purchase request is not approved yet. Approve it under Purchase requests, then ask suppliers to quote.',
        default => null,
    };
    $toAsk = $suppliers->whereNotIn('id', $purchaseRequest->quotations->pluck('supplier_id'));
    $reopen = fn ($form) => $errors->any() && old('_form') === $form;
    $awardRows = $results['rows'] ?? $purchaseRequest->quotations->map(fn ($q) => ['quotation' => $q, 'rank' => null]);
    $steps = [
        ['Request quotations', $purchaseRequest->quotationRequests->whereNull('cancelled_at')->isNotEmpty() || $purchaseRequest->quotations->isNotEmpty()],
        ['Quotations received', $purchaseRequest->quotations->isNotEmpty()],
        ['Evaluation form (optional)', (bool) $evaluation?->criteria->isNotEmpty()],
        ['Committee scoring (optional)', $scored],
        ['Award / contract', $status === 'awarded'],
        ['Purchase order', (bool) $po],
    ];
    $criteriaRows = old('criteria', $evaluation?->criteria->map->only(['name', 'description', 'weight'])->all() ?: $defaultCriteria);
    $money = fn ($q) => $q->currency.' '.number_format((float) $q->total_amount, 2);
@endphp
<style>
.src-steps{display:flex;gap:8px;flex-wrap:wrap;margin:0 0 16px;padding:0;list-style:none}
.src-steps li{flex:1 1 150px;border:1px solid var(--ad-border,#e4e7ec);border-radius:10px;padding:8px 12px;font-weight:600;background:#fff}
.src-steps li.done{border-color:#12b76a;background:#ecfdf3}
.src-steps small{display:block;font-weight:400;color:#667085}
.src-section{margin-bottom:16px}
.src-section h2{margin:0 0 4px;font-size:1.05rem}
.crit-row{display:grid;grid-template-columns:2fr 3fr 90px 40px;gap:8px;align-items:start;margin-bottom:8px}
@media(max-width:800px){.crit-row{grid-template-columns:1fr}}
.score-matrix th,.score-matrix td{text-align:center}
.score-matrix td:first-child,.score-matrix th:first-child{text-align:left}
.rank-1{background:#ecfdf3}
.src-order{display:flex;flex-wrap:wrap;gap:12px;align-items:flex-end}
.src-order label:not(.modal-check){display:grid;gap:4px;font-weight:600}
.src-order .modal-check{margin-bottom:8px}
#requestQuotationsModal .admin-table{min-width:0;width:100%}
#requestQuotationsModal td input[type=email]{width:100%;min-width:0;box-sizing:border-box}
</style>

<div class="admin-page-header">
    <div><span class="admin-eyebrow">Procurement · Sourcing &amp; evaluation</span><h1>{{ $purchaseRequest->request_number }}</h1>
        <p>{{ \Illuminate\Support\Str::limit($purchaseRequest->justification ?: 'No justification given.', 160) }} · Estimate {{ $purchaseRequest->currency }} {{ number_format((float) $purchaseRequest->estimated_total, 2) }} · <span class="status-chip {{ $purchaseRequest->status }}">{{ $purchaseRequest->statusLabel() }}</span>@if($purchaseRequest->usesAuthorization()) · <a href="{{ route('admin.authorizations.purchase', $purchaseRequest) }}">Approvals</a>@endif</p></div>
    <div class="admin-page-actions">
        <a href="{{ route('admin.procurement.report', $purchaseRequest) }}" class="btn btn-outline"><i class="fas fa-file-lines" aria-hidden="true"></i> Process report</a>
        <x-export-buttons :formats="[]"><a href="{{ route('admin.procurement.report', [$purchaseRequest, 'format' => 'pdf']) }}"><i class="fas fa-file-pdf" aria-hidden="true"></i> Export report (PDF)</a></x-export-buttons>
    </div>
</div>
@include('admin.procurement.partials.nav')

<ol class="src-steps">
    @foreach($steps as $i => [$label, $done])
        <li class="{{ $done ? 'done' : '' }}"><small>Step {{ $i + 1 }}</small>@if($done)<i class="fas fa-circle-check" aria-hidden="true"></i> @endif{{ $label }}</li>
    @endforeach
</ol>

{{-- 1. Request quotations --}}
<section class="admin-panel src-section">
    <div class="admin-panel-head"><div><h2>1. Request quotations</h2><p>Email the items and quantities to pre-qualified suppliers and ask for their prices.</p></div>
        @if($canCreate)<button type="button" class="btn btn-primary btn-sm" data-modal-open="requestQuotationsModal"><i class="fas fa-paper-plane" aria-hidden="true"></i> Request quotations</button>@endif</div>
    @if($purchaseRequest->quotationRequests->isNotEmpty())
    <div class="admin-table-wrap"><table class="admin-table">
        <thead><tr><th>Asked to quote</th><th>Sent</th><th>Quote by</th><th>Reply</th>@if($canCreate)<th class="table-actions"></th>@endif</tr></thead>
        <tbody>
        @foreach($purchaseRequest->quotationRequests as $rfq)
            @php $replied = $purchaseRequest->quotations->contains('supplier_id', $rfq->supplier_id); $late = ! $replied && $rfq->due_date->lt(today()); @endphp
            <tr><td><strong>{{ $rfq->supplier?->name }}</strong><small class="admin-cell-hint">{{ $rfq->sent_to }}</small>@foreach($rfq->documents ?? [] as $n => $file)<a href="{{ route('admin.procurement.quotations.request.document', [$rfq, $n]) }}" style="display:block"><i class="fas fa-paperclip" aria-hidden="true"></i> {{ $file['name'] }}</a>@endforeach</td><td>{{ $rfq->sent_at->format('d M Y H:i') }}</td><td>{{ $rfq->due_date->format('d M Y') }}</td>
                <td><span class="status-chip {{ $replied ? 'approved' : ($rfq->isCancelled() ? 'cancelled' : ($late ? 'inactive' : 'pending')) }}">{{ $replied ? 'Quotation recorded' : ($rfq->isCancelled() ? 'Cancelled' : ($late ? 'No reply by the deadline' : 'Waiting')) }}</span>
                    @if($rfq->isCancelled())<small class="admin-cell-hint">{{ $rfq->cancelled_at->format('d M Y') }}{{ $rfq->canceller ? ' by '.$rfq->canceller->name : '' }}{{ $rfq->cancel_reason ? ': '.$rfq->cancel_reason : '' }}</small>@endif</td>
                @if($canCreate)<td class="table-actions"><div class="action-group">
                    @if(! $replied && ! $rfq->isCancelled())<button type="button" class="btn btn-outline btn-sm" data-modal-open="cancelRfq{{ $rfq->id }}">Cancel</button>@endif
                    @if(! $replied && ! $awarded && ! $po)<form method="POST" action="{{ route('admin.procurement.quotations.request.destroy', $rfq) }}" onsubmit="return confirm('Delete this quotation request? The supplier is not told. To tell them, cancel it instead.')">@csrf @method('DELETE')<button class="btn-icon danger" aria-label="Delete the request to {{ $rfq->supplier?->name }}" title="Delete"><i class="fas fa-trash" aria-hidden="true"></i></button></form>@endif
                </div></td>@endif</tr>
        @endforeach
        </tbody>
    </table></div>
    @else
        <div class="admin-empty">No supplier has been asked to quote yet.</div>
    @endif
</section>

{{-- 2. Quotations received --}}
<section class="admin-panel src-section">
    <div class="admin-panel-head"><div><h2>2. Quotations received</h2><p>{{ $purchaseRequest->quotations->count() }} received. Record each reply and attach the supplier's quotation so evaluators can read it.</p></div>
        @if($canCreate && $editable)<button type="button" class="btn btn-primary btn-sm" data-modal-open="addQuotationModal"><i class="fas fa-plus" aria-hidden="true"></i> Add quotation</button>@endif</div>
    <div class="admin-table-wrap"><table class="admin-table">
        <thead><tr><th>Supplier</th><th>Quotation no.</th><th>Date / valid until</th><th>Total</th><th>Documents</th><th>Status</th>@if($canCreate && $editable)<th class="table-actions"></th>@endif</tr></thead>
        <tbody>
        @forelse($purchaseRequest->quotations as $quotation)
            <tr>
                <td><strong>{{ data_get($quotation, 'supplier.name', '-') }}</strong></td>
                <td>{{ $quotation->quotation_number ?: '-' }}</td>
                <td>{{ optional($quotation->quotation_date)->format('d M Y') ?: '-' }}<small class="admin-cell-hint">valid until {{ optional($quotation->valid_until)->format('d M Y') ?: '-' }}</small></td>
                <td>{{ $money($quotation) }}<small class="admin-cell-hint">tax {{ number_format((float) $quotation->tax_amount, 2) }}</small></td>
                <td>@forelse($quotation->files() as $n => $file)<a href="{{ route('admin.procurement.quotations.document', [$quotation, $n]) }}" style="display:block"><i class="fas fa-paperclip" aria-hidden="true"></i> {{ $file['name'] }}</a>@empty<span class="admin-cell-hint">None</span>@endforelse</td>
                <td><span class="status-chip {{ $quotation->status }}">{{ ucfirst(str_replace('_', ' ', $quotation->status)) }}</span></td>
                @if($canCreate && $editable)<td class="table-actions"><form method="POST" action="{{ route('admin.procurement.quotations.destroy', $quotation) }}" onsubmit="return confirm('Remove this quotation?')">@csrf @method('DELETE')<button class="btn-icon danger" aria-label="Remove quotation" title="Remove"><i class="fas fa-trash" aria-hidden="true"></i></button></form></td>@endif
            </tr>
        @empty
            <tr><td colspan="7"><div class="admin-empty">No quotations recorded yet.</div></td></tr>
        @endforelse
        </tbody>
    </table></div>
</section>

{{-- 3. Evaluation form --}}
<section class="admin-panel src-section">
    <div class="admin-panel-head"><div><h2>3. Evaluation form (optional)</h2><p>Only needed if a committee will score the quotations. Evaluators score every quotation from 0 to 100 on each criterion. Weights decide how much each criterion counts and must add up to 100.</p></div>
        @if($evaluation)<span class="status-chip {{ $status === 'open' ? 'submitted' : ($status === 'awarded' ? 'approved' : $status) }}">{{ ucfirst($status) }}</span>@endif</div>
    @if($canCreate && $editable)
        <form method="POST" action="{{ route('admin.procurement.evaluations.save', $purchaseRequest) }}" data-criteria-form>@csrf
            <div class="modal-grid">
                <div class="form-group"><label for="ev-title">Title *</label><input id="ev-title" name="title" value="{{ old('title', $evaluation?->title ?? 'Evaluation of quotations for '.$purchaseRequest->request_number) }}" required maxlength="190"></div>
                <div class="form-group"><label for="ev-due">Scores due by</label><input id="ev-due" type="date" name="due_date" value="{{ old('due_date', optional($evaluation?->due_date)->format('Y-m-d')) }}"></div>
                <div class="form-group full"><label for="ev-instructions">Instructions for evaluators</label><textarea id="ev-instructions" name="instructions" rows="2" placeholder="e.g. Read each quotation against the specifications. Score independently; do not discuss scores before submitting.">{{ old('instructions', $evaluation?->instructions) }}</textarea></div>
            </div>
            <div class="crit-row" style="font-weight:600"><span>Criterion</span><span>What evaluators should look for</span><span>Weight %</span><span></span></div>
            <div data-criteria-rows>
                @foreach($criteriaRows as $i => $criterion)
                    <div class="crit-row" data-criterion-row>
                        <input name="criteria[{{ $i }}][name]" value="{{ $criterion['name'] ?? '' }}" required maxlength="190" aria-label="Criterion name">
                        <input name="criteria[{{ $i }}][description]" value="{{ $criterion['description'] ?? '' }}" maxlength="500" aria-label="Criterion description">
                        <input type="number" name="criteria[{{ $i }}][weight]" value="{{ (float) ($criterion['weight'] ?? 0) }}" min="1" max="100" step="0.5" required aria-label="Weight" data-weight>
                        <button type="button" class="btn-icon danger" data-remove-criterion aria-label="Remove criterion"><i class="fas fa-xmark" aria-hidden="true"></i></button>
                    </div>
                @endforeach
            </div>
            <p style="display:flex;gap:12px;align-items:center;flex-wrap:wrap">
                <button type="button" class="btn btn-outline btn-sm" data-add-criterion><i class="fas fa-plus" aria-hidden="true"></i> Add criterion</button>
                <strong>Total weight: <span data-weight-total>0</span>%</strong>
                <button class="btn btn-primary btn-sm">Save evaluation form</button>
            </p>
        </form>
    @elseif($evaluation)
        <p><strong>{{ $evaluation->title }}</strong>@if($evaluation->due_date) · due {{ $evaluation->due_date->format('d M Y') }}@endif</p>
        @if($evaluation->instructions)<p class="form-hint" style="white-space:pre-line">{{ $evaluation->instructions }}</p>@endif
        <div class="admin-table-wrap"><table class="admin-table"><thead><tr><th>Criterion</th><th>Guidance</th><th>Weight</th></tr></thead><tbody>
            @foreach($evaluation->criteria as $criterion)<tr><td>{{ $criterion->name }}</td><td>{{ $criterion->description ?: '-' }}</td><td>{{ (float) $criterion->weight }}%</td></tr>@endforeach
        </tbody></table></div>
        <p class="form-hint">The form can no longer be changed.</p>
    @else
        <div class="admin-empty">No evaluation form yet.</div>
    @endif
</section>

{{-- 4. Committee --}}
<section class="admin-panel src-section">
    <div class="admin-panel-head"><div><h2>4. Committee scoring (optional)</h2><p>You can skip this and go to step 5. Invited staff get a notification and score the quotations under <em>My Evaluations</em>.@if($results) {{ $results['submitted'] }} of {{ $results['invited'] }} have submitted, {{ $evaluation->evaluators->filter->hasSigned()->count() }} signed.@endif</p></div>
        @if($canCreate && $status === 'open')<form method="POST" action="{{ route('admin.procurement.evaluations.close', $purchaseRequest) }}" onsubmit="return confirm('Close the evaluation? Evaluators who have not submitted can no longer score.')">@csrf<button class="btn btn-outline btn-sm"><i class="fas fa-lock" aria-hidden="true"></i> Close evaluation</button></form>@endif</div>
    @if($evaluation && $evaluation->evaluators->isNotEmpty())
        <div class="admin-table-wrap"><table class="admin-table"><thead><tr><th>Evaluator</th><th>Invited</th><th>Status</th><th>Recommends</th>@if($canCreate && in_array($status, ['draft', 'open'], true))<th></th>@endif</tr></thead><tbody>
        @foreach($evaluation->evaluators as $evaluator)
            <tr>
                <td>{{ $evaluator->user?->name }}<small class="admin-cell-hint">{{ $evaluator->user?->email }}</small></td>
                <td>{{ optional($evaluator->invited_at)->format('d M Y') }}</td>
                <td>@if($evaluator->hasSubmitted())<span class="status-chip {{ $evaluator->hasSigned() ? 'active' : 'pending' }}">{{ $evaluator->hasSigned() ? 'Signed' : 'Submitted, not signed' }} {{ $evaluator->submitted_at->format('d M') }}</span>@else<span class="status-chip draft">Pending</span>@endif</td>
                <td>{{ $evaluator->hasSubmitted() ? ($purchaseRequest->quotations->firstWhere('id', $evaluator->recommended_quotation_id)?->supplier?->name ?? '-') : '-' }}</td>
                @if($canCreate && in_array($status, ['draft', 'open'], true))<td>@unless($evaluator->hasSubmitted())<form method="POST" action="{{ route('admin.procurement.evaluations.evaluators.destroy', $evaluator) }}">@csrf @method('DELETE')<button class="btn-icon danger" aria-label="Remove {{ $evaluator->user?->name }}" title="Remove"><i class="fas fa-user-minus" aria-hidden="true"></i></button></form>@endunless</td>@endif
            </tr>
        @endforeach
        </tbody></table></div>
    @endif
    @if($canCreate && in_array($status, ['draft', 'open'], true))
        @php $invitedIds = $evaluation->evaluators->pluck("user_id")->all(); @endphp
        <form method="POST" action="{{ route('admin.procurement.evaluations.invite', $purchaseRequest) }}" style="margin-top:12px">@csrf
            <label for="staff-filter"><strong>Invite staff</strong></label>
            <input id="staff-filter" type="search" placeholder="Filter staff by name..." data-staff-filter style="max-width:320px;display:block;margin:6px 0">
            <div class="permission-check-grid" style="max-height:220px;overflow:auto">
                @foreach($staff as $member)
                    @continue(in_array($member->id, $invitedIds))
                    <label class="permission-check" data-staff-option="{{ strtolower($member->name.' '.$member->email) }}"><input type="checkbox" name="user_ids[]" value="{{ $member->id }}"><span>{{ $member->name }}<small class="admin-cell-hint">{{ $member->email }}</small></span></label>
                @endforeach
            </div>
            <button class="btn btn-primary btn-sm" style="margin-top:8px"><i class="fas fa-paper-plane" aria-hidden="true"></i> {{ $status === 'draft' ? 'Invite and open the evaluation' : 'Invite' }}</button>
            @if($status === 'draft')<small class="form-hint">Inviting locks the form and the quotation list.</small>@endif
        </form>
    @elseif(! $evaluation)
        <div class="admin-empty">To use a committee, save the evaluation form first.</div>
    @endif
</section>

{{-- 5. Award / contract --}}
@if($purchaseRequest->quotations->isNotEmpty())
<section class="admin-panel src-section">
    <div class="admin-panel-head"><div><h2>5. Award / contract</h2><p>{{ $scored ? 'Averages of the '.$results['submitted'].' submitted score sheet(s), weighted by the form. Highest total ranks first.' : 'No committee scores. Compare the quotations above and give the reason for your choice.' }}</p></div>
        <a href="{{ route('admin.procurement.evaluations.report', $purchaseRequest) }}" class="btn {{ $evaluation?->report_ready_at ? 'btn-primary' : 'btn-outline' }} btn-sm"><i class="fas fa-file-pdf" aria-hidden="true"></i> {{ $evaluation?->report_ready_at ? 'Signed evaluation report' : 'Evaluation report' }}</a></div>
    @if($scored)
    <div class="admin-table-wrap"><table class="admin-table score-matrix">
        <thead><tr><th>Supplier</th>@foreach($evaluation->criteria as $c)<th title="{{ $c->name }}">{{ \Illuminate\Support\Str::limit($c->name, 22) }}<small class="admin-cell-hint">{{ (float) $c->weight }}%</small></th>@endforeach<th>Weighted total</th><th>Recommended by</th><th>Price</th><th>Rank</th></tr></thead>
        <tbody>
        @foreach($results['rows'] as $row)
            <tr class="{{ $row['rank'] === 1 ? 'rank-1' : '' }}">
                <td><strong>{{ $row['quotation']->supplier?->name }}</strong>@if($row['quotation']->status === 'selected') <span class="status-chip approved">Awarded</span>@endif</td>
                @foreach($evaluation->criteria as $c)<td>{{ $row['criteria'][$c->id] ?? '-' }}</td>@endforeach
                <td><strong>{{ $row['total'] ?? '-' }}</strong></td>
                <td>{{ $row['recommendations'] }}</td>
                <td>{{ $money($row['quotation']) }}</td>
                <td>{{ $row['rank'] ?? '-' }}</td>
            </tr>
        @endforeach
        </tbody>
    </table></div>
    <details style="margin-top:8px"><summary>Totals by evaluator</summary>
        <div class="admin-table-wrap"><table class="admin-table score-matrix"><thead><tr><th>Evaluator</th>@foreach($purchaseRequest->quotations as $q)<th>{{ $q->supplier?->name }}</th>@endforeach<th>Comments</th></tr></thead><tbody>
            @foreach($results['by_evaluator'] as $line)<tr><td>{{ $line['evaluator']->user?->name }}</td>@foreach($purchaseRequest->quotations as $q)<td>{{ $line['totals'][$q->id] }}</td>@endforeach<td style="text-align:left">{{ $line['evaluator']->comments ?: '-' }}</td></tr>@endforeach
        </tbody></table></div>
    </details>
    @endif

    @if($awarded)<p style="margin-top:12px"><span class="status-chip approved">Awarded</span> <strong>{{ $awarded->supplier?->name }}</strong> for {{ $money($awarded) }}. {{ $evaluation->award_justification }}</p>@endif
    @if($status === 'open')
        <p class="form-hint">{{ $canAward ? 'The committee is still scoring. As an administrator you can award now, which ends the scoring.' : 'The committee is still scoring. Close the evaluation in step 4 to award the contract; you can do that even if nobody has scored.' }}</p>
    @endif
    @if($canAward)
    <form method="POST" action="{{ route('admin.procurement.evaluations.award', $purchaseRequest) }}">@csrf
        <div class="modal-grid">
            <div class="form-group"><label for="award-quotation">Award to *</label><select id="award-quotation" name="quotation_id" required>
                @foreach($awardRows as $row)<option value="{{ $row['quotation']->id }}" @selected($awarded ? $awarded->id === $row['quotation']->id : $row['rank'] === 1)>{{ $row['quotation']->supplier?->name }} - {{ $money($row['quotation']) }}{{ $row['rank'] ? ' (rank '.$row['rank'].')' : '' }}</option>@endforeach
            </select></div>
            <div class="form-group full"><label for="award-why">Justification *</label><textarea id="award-why" name="award_justification" rows="2" required placeholder="Why this supplier, especially if it is not the top-ranked one.">{{ old('award_justification', $evaluation?->award_justification) }}</textarea></div>
        </div>
        <button class="btn btn-primary btn-sm"><i class="fas fa-award" aria-hidden="true"></i> {{ $awarded ? 'Change award' : 'Award contract' }}</button>
    </form>
    @endif
    @php $tooHigh = $purchaseRequest->usesAuthorization() && ! $po && $purchaseRequest->canBeSourced() ? $purchaseRequest->quotations->filter(fn ($q) => $purchaseRequest->commitmentRefusal($q->total_amount, $q->currency) !== null && $q->currency === $purchaseRequest->authorized_currency) : collect(); @endphp
    @if($tooHigh->isNotEmpty() && ($canCreate || $canApprove))
    <form method="POST" action="{{ route('admin.procurement.evaluations.renew', $purchaseRequest) }}" style="margin-top:14px">@csrf
        <h3 style="font-size:.95rem">Above the authorized amount</h3>
        <p class="form-hint">The Executive Director authorized {{ \App\Support\Money::show($purchaseRequest->authorized_amount, $purchaseRequest->authorized_currency) }}. To choose one of these quotations, ask for a new authorization. Sourcing stops until it is given.</p>
        <div class="modal-grid"><div class="form-group"><label for="renew-q">Quotation *</label><select id="renew-q" name="quotation_id" required>@foreach($tooHigh as $q)<option value="{{ $q->id }}">{{ $q->supplier?->name }} - {{ $money($q) }}</option>@endforeach</select></div>
        <div class="form-group full"><label for="renew-why">Why is the higher price needed? *</label><textarea id="renew-why" name="reason" rows="2" required maxlength="2000"></textarea></div></div>
        <button class="btn btn-outline btn-sm">Request new authorization</button>
    </form>
    @endif
    @if($awarded)@include('admin.procurement.partials.contract-panel')@endif
</section>
@endif

{{-- 6. Purchase order --}}
@if($awarded || $po)
<section class="admin-panel src-section">
    <div class="admin-panel-head"><div><h2>6. Purchase order</h2>@if($awarded)<p>Awarded to <strong>{{ $awarded->supplier?->name }}</strong> for {{ $money($awarded) }}@if($evaluation->awarder) by {{ $evaluation->awarder->name }}@endif.</p>@endif</div></div>
    @if($po)
        <p>Purchase order <strong>{{ $po->po_number }}</strong> issued {{ optional($po->order_date)->format('d M Y') }} · <span class="status-chip {{ $po->status }}">{{ ucfirst($po->status) }}</span> · <a href="{{ route('admin.procurement.purchase-orders.index', ['search' => $po->po_number]) }}">Open purchase orders</a> · <a href="{{ route('admin.procurement.purchase-orders.pdf', $po) }}">Download LPO</a></p>
        <p class="form-hint">@if($po->sent_at) LPO sent to {{ $po->sent_to }} on {{ $po->sent_at->format('d M Y H:i') }}. @else The LPO has not been emailed to the supplier yet. @endif</p>
        @if($canApprove && ! in_array($po->status, ['draft', 'cancelled'], true))
        <form method="POST" action="{{ route('admin.procurement.purchase-orders.send', $po) }}" class="src-order">@csrf
            <label>Supplier email <input type="email" name="supplier_email" value="{{ $po->sent_to ?: $po->supplier?->email }}" maxlength="190" required></label>
            <button class="btn btn-primary btn-sm"><i class="fas fa-paper-plane" aria-hidden="true"></i> {{ $po->sent_at ? 'Send LPO again' : 'Send LPO' }}</button>
        </form>
        @endif
    @elseif($canApprove)
        <form method="POST" action="{{ route('admin.procurement.purchase-orders.store') }}" class="src-order">@csrf
            <input type="hidden" name="purchase_request_id" value="{{ $purchaseRequest->id }}">
            <input type="hidden" name="supplier_id" value="{{ $awarded->supplier_id }}">
            <input type="hidden" name="currency" value="{{ $awarded->currency }}">
            <label>Order date <input type="date" name="order_date" value="{{ now()->format('Y-m-d') }}" required></label>
            <label>Expected delivery <input type="date" name="expected_delivery_date"></label>
            <label>Supplier email <input type="email" name="supplier_email" value="{{ $supplierEmail }}" maxlength="190"></label>
            <label class="modal-check"><input type="checkbox" name="send_to_supplier" value="1" checked> <span>Email the LPO to the supplier now</span></label>
            <button class="btn btn-primary btn-sm"><i class="fas fa-file-invoice" aria-hidden="true"></i> Raise purchase order</button>
        </form>
    @endif
</section>
@endif

@if($canCreate)
@foreach($purchaseRequest->quotationRequests as $rfq)
@continue($rfq->isCancelled() || $purchaseRequest->quotations->contains('supplier_id', $rfq->supplier_id))
<div class="eh-modal" id="cancelRfq{{ $rfq->id }}" aria-hidden="true"><div class="eh-modal-dialog">
<div class="eh-modal-header"><div><h2>Cancel quotation request</h2><p>{{ $rfq->supplier?->name }} · {{ $purchaseRequest->request_number }}</p></div><button type="button" class="eh-modal-close" data-modal-close aria-label="Close"><i class="fas fa-xmark" aria-hidden="true"></i></button></div>
<form method="POST" action="{{ route('admin.procurement.quotations.request.cancel', $rfq) }}">@csrf
<div class="eh-modal-body">
<div class="form-group"><label for="rfq-why{{ $rfq->id }}">Reason</label><textarea id="rfq-why{{ $rfq->id }}" name="cancel_reason" rows="3" maxlength="500"></textarea><small class="form-hint">Included in the email to the supplier.</small></div>
<label class="modal-check"><input type="checkbox" name="notify" value="1" checked> <span>Email {{ $rfq->sent_to }} that the request is cancelled</span></label>
</div>
<div class="eh-modal-footer"><button type="button" class="btn btn-outline" data-modal-close>Keep request</button><button class="btn btn-primary">Cancel request</button></div>
</form></div></div>
@endforeach
<div class="eh-modal" id="requestQuotationsModal" aria-hidden="true" @if($reopen('request')) data-modal-autoopen @endif><div class="eh-modal-dialog eh-modal-lg">
<div class="eh-modal-header"><div><h2>Request quotations</h2><p>Each supplier gets their own email with the items and quantities as a PDF, your own RFQ, or both. Your estimate and the other suppliers are not shown.</p></div><button type="button" class="eh-modal-close" data-modal-close aria-label="Close"><i class="fas fa-xmark" aria-hidden="true"></i></button></div>
@if($requestBlock || $toAsk->isEmpty())
<div class="eh-modal-body">
    @if($requestBlock)
        <p>{{ $requestBlock }}</p>
    @elseif($suppliers->isEmpty())
        @include('admin.procurement.partials.no-suppliers')
    @else
        <p>Every pre-qualified supplier has already quoted for this request.</p>
    @endif
</div>
<div class="eh-modal-footer"><button type="button" class="btn btn-outline" data-modal-close>Close</button></div>
@else
<form method="POST" action="{{ route('admin.procurement.quotations.request', $purchaseRequest) }}" enctype="multipart/form-data" data-rfq-form>@csrf<input type="hidden" name="_form" value="request">
<div class="eh-modal-body">
@if($reopen('request'))<div class="alert alert-danger" role="alert">@foreach($errors->all() as $e)<div>{{ $e }}</div>@endforeach</div>@endif
<div class="admin-table-wrap" style="max-height:300px;overflow:auto"><table class="admin-table"><thead><tr><th>Supplier (up to 15)</th><th>Email</th></tr></thead><tbody>
@foreach($toAsk as $supplier)
@php $asked = $purchaseRequest->quotationRequests->firstWhere('supplier_id', $supplier->id); @endphp
<tr><td><label class="modal-check"><input type="checkbox" name="supplier_ids[]" value="{{ $supplier->id }}" @checked(in_array($supplier->id, (array) old('supplier_ids', [])))> <span>{{ $supplier->name }}<small class="admin-cell-hint">{{ $supplier->category ?: 'No category' }}{{ $asked ? ($asked->isCancelled() ? ' · cancelled '.$asked->cancelled_at->format('d M') : ' · asked '.$asked->sent_at->format('d M')) : '' }}</small></span></label></td>
<td><input type="email" name="emails[{{ $supplier->id }}]" value="{{ old('emails.'.$supplier->id, $asked?->sent_to ?: $supplier->email) }}" maxlength="190" placeholder="No email on file" aria-label="Email for {{ $supplier->name }}"></td></tr>
@endforeach
</tbody></table></div>
<div class="modal-grid" style="margin-top:12px">
<div class="form-group"><label for="rfq-due">Quote by *</label><input id="rfq-due" type="date" name="due_date" min="{{ now()->format('Y-m-d') }}" value="{{ old('_form') === 'request' ? old('due_date') : now()->addDays(7)->format('Y-m-d') }}" required></div>
<div class="form-group full"><label for="rfq-msg">Message to suppliers</label><textarea id="rfq-msg" name="message" rows="3" maxlength="2000" placeholder="e.g. Deliver to our Bukoto office. Include a one-year warranty.">{{ old('message') }}</textarea></div>
<div class="form-group full"><label for="rfq-files">Attach RFQ</label><input id="rfq-files" type="file" name="rfq_files[]" multiple data-max-files="{{ \App\Models\QuotationRequest::MAX_FILES }}" accept=".pdf,.doc,.docx,.xls,.xlsx,.jpg,.jpeg,.png"><small class="form-hint">Your own RFQ document, specifications or drawings. Up to {{ \App\Models\QuotationRequest::MAX_FILES }} PDF, Word, Excel or image files, {{ \App\Models\QuotationRequest::MAX_TOTAL_MB }} MB together. Every supplier you tick gets them.</small>
<label class="modal-check" style="margin-top:8px" data-rfq-with-form><input type="hidden" name="with_form" value="0"><input type="checkbox" name="with_form" value="1" @checked(old('with_form', '1') === '1')> <span>Also send the RFQ form made from this purchase request</span></label></div>
</div></div>
<div class="eh-modal-footer"><button type="button" class="btn btn-outline" data-modal-close>Cancel</button><button class="btn btn-primary">Send requests</button></div>
</form>
@endif
</div></div>
@endif

@if($canCreate && $editable)
<div class="eh-modal" id="addQuotationModal" aria-hidden="true" @if($reopen('quotation')) data-modal-autoopen @endif><div class="eh-modal-dialog">
<div class="eh-modal-header"><div><h2>Add quotation</h2><p>{{ $purchaseRequest->request_number }} · pre-qualified suppliers only</p></div><button type="button" class="eh-modal-close" data-modal-close aria-label="Close"><i class="fas fa-xmark" aria-hidden="true"></i></button></div>
@if($suppliers->isEmpty())
<div class="eh-modal-body">@include('admin.procurement.partials.no-suppliers')</div>
<div class="eh-modal-footer"><button type="button" class="btn btn-outline" data-modal-close>Close</button></div>
@else
<form method="POST" action="{{ route('admin.procurement.quotations.store', $purchaseRequest) }}" enctype="multipart/form-data">@csrf<input type="hidden" name="_form" value="quotation">
<div class="eh-modal-body">@if($reopen('quotation'))<div class="alert alert-danger" role="alert">@foreach($errors->all() as $e)<div>{{ $e }}</div>@endforeach</div>@endif<div class="modal-grid">
<div class="form-group full"><label for="q-supplier">Supplier *</label><select id="q-supplier" name="supplier_id" required><option value="">Select pre-qualified supplier</option>@foreach($suppliers as $supplier)@continue($purchaseRequest->quotations->contains('supplier_id', $supplier->id))<option value="{{ $supplier->id }}" @selected((int) old('supplier_id') === $supplier->id)>{{ $supplier->name }}{{ $supplier->category ? ' · '.$supplier->category : '' }}</option>@endforeach</select></div>
<div class="form-group"><label for="q-number">Quotation number</label><input id="q-number" name="quotation_number" value="{{ old('quotation_number') }}"></div>
<div class="form-group"><label for="q-currency">Currency *</label><input id="q-currency" name="currency" value="{{ old('currency', $purchaseRequest->currency ?: 'UGX') }}" maxlength="3" required></div>
<div class="form-group"><label for="q-date">Quotation date</label><input id="q-date" type="date" name="quotation_date" value="{{ old('quotation_date') }}"></div>
<div class="form-group"><label for="q-valid">Valid until</label><input id="q-valid" type="date" name="valid_until" value="{{ old('valid_until') }}"></div>
<div class="form-group"><label for="q-subtotal">Subtotal *</label><input id="q-subtotal" type="number" step=".01" min="0" name="subtotal" value="{{ old('subtotal', 0) }}" required data-q-subtotal></div>
<div class="form-group"><label for="q-tax">Tax</label><input id="q-tax" type="number" step=".01" min="0" name="tax_amount" value="{{ old('tax_amount', 0) }}" data-q-tax></div>
<div class="form-group"><label for="q-total">Total *</label><input id="q-total" type="number" step=".01" min="0" name="total_amount" value="{{ old('total_amount') }}" required data-q-total><small class="form-hint">Filled from subtotal + tax; change it if the quotation differs.</small></div>
<div class="form-group full"><label for="q-doc">Quotation documents</label><input id="q-doc" type="file" name="documents[]" multiple data-max-files="{{ \App\Models\Quotation::MAX_FILES }}" accept=".pdf,.doc,.docx,.xls,.xlsx,.jpg,.jpeg,.png"><small class="form-hint">Up to {{ \App\Models\Quotation::MAX_FILES }} PDF, Word, Excel or image files, 10 MB each. Evaluators can download them.</small></div>
</div></div>
<div class="eh-modal-footer"><button type="button" class="btn btn-outline" data-modal-close>Cancel</button><button class="btn btn-primary">Add quotation</button></div>
</form>
@endif
</div></div>
@endif

<script>
document.addEventListener('DOMContentLoaded', function () {
    const form = document.querySelector('[data-criteria-form]');
    if (form) {
        const rows = form.querySelector('[data-criteria-rows]');
        const total = form.querySelector('[data-weight-total]');
        let next = rows.children.length;
        const sum = () => {
            const value = [...rows.querySelectorAll('[data-weight]')].reduce((t, i) => t + (parseFloat(i.value) || 0), 0);
            total.textContent = Math.round(value * 100) / 100;
            total.style.color = Math.abs(value - 100) < 0.01 ? '#027a48' : '#b42318';
        };
        form.querySelector('[data-add-criterion]').addEventListener('click', () => {
            const row = rows.querySelector('[data-criterion-row]').cloneNode(true);
            row.querySelectorAll('input').forEach(input => { input.name = input.name.replace(/criteria\[\d+\]/, 'criteria[' + next + ']'); input.value = input.dataset.weight !== undefined ? 0 : ''; });
            rows.appendChild(row); next++; sum();
        });
        rows.addEventListener('click', e => { const b = e.target.closest('[data-remove-criterion]'); if (b && rows.children.length > 1) { b.closest('[data-criterion-row]').remove(); sum(); } });
        rows.addEventListener('input', sum);
        sum();
    }
    // Only the ticked suppliers' emails are checked and sent.
    document.querySelectorAll('[data-rfq-form] tbody tr').forEach(row => {
        const box = row.querySelector('[type=checkbox]'), email = row.querySelector('[type=email]');
        const sync = () => { email.disabled = !box.checked; email.required = box.checked; };
        box.addEventListener('change', sync); sync();
    });
    // The form can only be left out when an RFQ is attached.
    const rfqFiles = document.getElementById('rfq-files'), withForm = document.querySelector('[data-rfq-with-form]');
    if (rfqFiles) {
        const show = () => { withForm.hidden = !rfqFiles.files.length; withForm.style.display = rfqFiles.files.length ? '' : 'none'; };
        rfqFiles.addEventListener('change', () => setTimeout(show)); rfqFiles.closest('form').addEventListener('click', () => setTimeout(show)); show();
    }
    const filter = document.querySelector('[data-staff-filter]');
    filter?.addEventListener('input', () => document.querySelectorAll('[data-staff-option]').forEach(o => { o.hidden = !o.dataset.staffOption.includes(filter.value.toLowerCase()); }));
    const sub = document.querySelector('[data-q-subtotal]'), tax = document.querySelector('[data-q-tax]'), tot = document.querySelector('[data-q-total]');
    const fill = () => { tot.value = ((parseFloat(sub.value) || 0) + (parseFloat(tax.value) || 0)).toFixed(2); };
    sub?.addEventListener('input', fill); tax?.addEventListener('input', fill);
});
</script>
@endsection
