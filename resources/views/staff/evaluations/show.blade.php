@extends('layouts.admin')
@section('title',$evaluation->title.' | My Evaluations')
@section('content')
<style>
.ev-sheet th,.ev-sheet td{vertical-align:top}
.ev-sheet input[type=number]{width:90px}
.ev-sheet textarea{width:100%;min-height:38px;font-size:.85rem}
.ev-total{font-weight:700}
</style>
<div class="admin-page-header">
    <div><span class="admin-eyebrow"><a href="{{ route('staff.evaluations.index') }}">My Evaluations</a></span><h1>{{ $evaluation->title }}</h1>
        <p>{{ $pr->request_number }}@if($evaluation->due_date) · due {{ $evaluation->due_date->format('d M Y') }}@endif · {{ $locked ? ($evaluator->hasSubmitted() ? 'Submitted '.$evaluator->submitted_at->format('d M Y H:i') : 'Closed') : 'Open for scoring' }}</p></div>
</div>

@if($errors->any())<div class="alert alert-danger" role="alert">@foreach($errors->all() as $e)<div>{{ $e }}</div>@endforeach</div>@endif

<div class="admin-panel" style="margin-bottom:16px">
    <h2 style="margin-top:0;font-size:1.05rem">What is being bought</h2>
    @if($pr->justification)<p style="white-space:pre-line">{{ $pr->justification }}</p>@endif
    <div class="admin-table-wrap"><table class="admin-table"><thead><tr><th>Item</th><th>Specification</th><th>Qty</th></tr></thead><tbody>
        @foreach($pr->items as $item)<tr><td>{{ $item->item_name }}</td><td>{{ $item->specification ?: '-' }}</td><td>{{ (float) $item->quantity }} {{ $item->unit }}</td></tr>@endforeach
    </tbody></table></div>
    @if($evaluation->instructions)<div class="alert alert-info" role="note" style="margin-top:10px;white-space:pre-line"><strong>Instructions:</strong> {{ $evaluation->instructions }}</div>@endif
</div>

<form method="POST" action="{{ route('staff.evaluations.save', $evaluator) }}" data-score-sheet>@csrf
<div class="admin-panel" style="margin-bottom:16px">
    <h2 style="margin-top:0;font-size:1.05rem">Score sheet</h2>
    <p class="form-hint">Score each quotation from 0 (does not meet) to 100 (fully meets) on every criterion. The weighted total is worked out for you.</p>
    <div class="admin-table-wrap"><table class="admin-table ev-sheet">
        <thead><tr><th>Criterion (weight)</th>
            @foreach($pr->quotations as $q)
                <th>{{ $q->supplier?->name }}<small class="admin-cell-hint">{{ $q->currency }} {{ number_format((float) $q->total_amount, 2) }}@foreach($q->files() as $n => $file) · <a href="{{ route('admin.procurement.quotations.document', [$q, $n]) }}">{{ $file['name'] }}</a>@endforeach</small></th>
            @endforeach
        </tr></thead>
        <tbody>
        @foreach($evaluation->criteria as $c)
            <tr>
                <td><strong>{{ $c->name }}</strong> ({{ (float) $c->weight }}%)@if($c->description)<small class="admin-cell-hint">{{ $c->description }}</small>@endif</td>
                @foreach($pr->quotations as $q)
                    @php $existing = $scores[$q->id.'-'.$c->id] ?? null; @endphp
                    <td>
                        <input type="number" min="0" max="100" step="0.5" name="scores[{{ $q->id }}][{{ $c->id }}]" value="{{ old('scores.'.$q->id.'.'.$c->id, $existing?->score !== null ? (float) $existing->score : '') }}" data-weight="{{ (float) $c->weight }}" data-quotation="{{ $q->id }}" @disabled($locked) aria-label="{{ $c->name }} score for {{ $q->supplier?->name }}">
                        <textarea name="notes[{{ $q->id }}][{{ $c->id }}]" placeholder="Note (optional)" @disabled($locked) aria-label="Note">{{ old('notes.'.$q->id.'.'.$c->id, $existing?->comment) }}</textarea>
                    </td>
                @endforeach
            </tr>
        @endforeach
        <tr><td class="ev-total">Weighted total</td>@foreach($pr->quotations as $q)<td class="ev-total" data-total-for="{{ $q->id }}">0</td>@endforeach</tr>
        </tbody>
    </table></div>
</div>

<div class="admin-panel">
    <h2 style="margin-top:0;font-size:1.05rem">Recommendation{{ $locked ? '' : ' and signature' }}</h2>
    <div class="modal-grid">
        <div class="form-group"><label for="rec">Quotation you recommend *</label><select id="rec" name="recommended_quotation_id" @disabled($locked)><option value="">Choose...</option>@foreach($pr->quotations as $q)<option value="{{ $q->id }}" @selected((int) old('recommended_quotation_id', $evaluator->recommended_quotation_id) === $q->id)>{{ $q->supplier?->name }}</option>@endforeach</select></div>
        <div class="form-group full"><label for="comments">Overall comments</label><textarea id="comments" name="comments" rows="3" @disabled($locked)>{{ old('comments', $evaluator->comments) }}</textarea></div>
        <div class="form-group full"><label class="modal-check"><input type="checkbox" name="no_conflict_declared" value="1" @checked(old('no_conflict_declared', $evaluator->no_conflict_declared)) @disabled($locked)><span>I declare that I have no conflict of interest with any of these suppliers, and I scored independently.</span></label></div>
        @unless($locked)@include('staff.evaluations._sign')@endunless
    </div>
    @unless($locked)
        <div style="display:flex;gap:8px;justify-content:flex-end">
            <button class="btn btn-outline" name="action" value="draft">Save draft</button>
            <button class="btn btn-primary" name="action" value="submit"><i class="fas fa-file-signature" aria-hidden="true"></i> Sign and submit</button>
        </div>
        <p class="form-hint" style="text-align:right">You cannot change your scores after you sign and submit.</p>
    @endunless
</div>
</form>

@if($evaluator->hasSigned())
<div class="admin-panel" style="margin-top:16px">
    <h2 style="margin-top:0;font-size:1.05rem">Signed</h2>
    <div class="eh-sig-current"><img src="{{ $evaluator->signatureImage() }}" alt="Your signature"><span>{{ $evaluator->user?->name }}, {{ $evaluator->signed_at->format('d M Y H:i') }}</span></div>
    @if($evaluation->report_ready_at)<a class="btn btn-primary btn-sm" href="{{ route('staff.evaluations.report', $evaluator) }}"><i class="fas fa-file-pdf" aria-hidden="true"></i> Evaluation report</a>
    @else<p class="form-hint">The evaluation report will be ready here once every evaluator has signed.</p>@endif
</div>
@elseif($evaluator->hasSubmitted())
<form method="POST" action="{{ route('staff.evaluations.sign', $evaluator) }}" class="admin-panel" style="margin-top:16px">@csrf
    <h2 style="margin-top:0;font-size:1.05rem">Sign your score sheet</h2>
    <p class="form-hint">You submitted your scores without a signature. Sign so that the evaluation report can be completed.</p>
    @include('staff.evaluations._sign')
    <div style="display:flex;justify-content:flex-end"><button class="btn btn-primary" name="action" value="submit"><i class="fas fa-file-signature" aria-hidden="true"></i> Sign</button></div>
</form>
@endif
<script>
document.addEventListener('DOMContentLoaded', function () {
    const sheet = document.querySelector('[data-score-sheet]');
    const totals = () => document.querySelectorAll('[data-total-for]').forEach(cell => {
        const sum = [...sheet.querySelectorAll('input[data-quotation="' + cell.dataset.totalFor + '"]')].reduce((t, i) => t + (parseFloat(i.value) || 0) * parseFloat(i.dataset.weight) / 100, 0);
        cell.textContent = sum.toFixed(2);
    });
    sheet.addEventListener('input', totals);
    totals();
});
</script>
@endsection
