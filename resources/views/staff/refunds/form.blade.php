@extends('layouts.admin')
@section('title',($refund->exists ? 'Edit '.$refund->reference : 'New refund claim').' | ElevateHer360')
@section('content')
@php
    $rows = old('items', $refund->exists ? $refund->items->map(fn ($i) => ['id' => $i->id, 'description' => $i->description, 'category' => $i->category, 'supplier' => $i->supplier, 'expense_date' => $i->expense_date->toDateString(), 'amount' => $i->amount])->all() : [[]]);
    $partial = $refund->exists && $refund->amount_requested !== $refund->total_spent;
@endphp
<style>
.rf-item{display:grid;grid-template-columns:2.2fr 1.2fr 1.4fr 1fr 1fr 34px;gap:8px;align-items:end;margin-bottom:10px;padding:10px;border:1px solid #eef0f3;border-radius:9px;background:#fcfcfd}
.rf-item .form-group{margin:0;min-width:0}
@media(max-width:900px){.rf-item{grid-template-columns:1fr 1fr}.rf-item .form-group:first-of-type{grid-column:1/-1}}
</style>
<div class="admin-page-header"><div><span class="admin-eyebrow"><a href="{{ route('staff.refunds.index') }}">My Refunds</a></span><h1>{{ $refund->exists ? 'Edit '.$refund->reference : 'New refund claim' }}</h1><p>List each expense. You attach the receipts on the next page.</p></div></div>
@if($errors->any())<div class="alert alert-danger" role="alert">@foreach($errors->all() as $e)<div>{{ $e }}</div>@endforeach</div>@endif
<form method="POST" action="{{ $refund->exists ? route('staff.refunds.update', $refund) : route('staff.refunds.store') }}">@csrf @if($refund->exists)@method('PUT')@endif
<section class="admin-panel" style="margin-bottom:16px"><div class="modal-grid">
    <div class="form-group full"><label for="rf-purpose">What was the money for? *</label><textarea id="rf-purpose" name="purpose" rows="2" required maxlength="2000">{{ old('purpose', $refund->purpose) }}</textarea></div>
    <div class="form-group"><label for="rf-currency">Currency *</label><input id="rf-currency" name="currency" value="{{ old('currency', $refund->currency) }}" maxlength="3" required><small class="form-hint">One currency per claim. Make a separate claim for another currency.</small></div>
    <div class="form-group"><label for="rf-line">Budget line</label>@include('finance.partials.budget-line-select', ['id' => 'rf-line', 'selected' => old('budget_line_id', $refund->budget_line_id)])</div>
    <div class="form-group"><label for="rf-cost">Cost centre</label><input id="rf-cost" name="cost_centre" value="{{ old('cost_centre', $refund->cost_centre) }}" maxlength="100"><small class="form-hint">Only if you do not know the budget line.</small></div>
    <div class="form-group"><label for="rf-activity">Activity</label><select id="rf-activity" name="activity_id"><option value="">None</option>@foreach($activities as $a)<option value="{{ $a->id }}" @selected((int) old('activity_id', $refund->activity_id) === $a->id)>{{ trim($a->activity_code.' '.$a->title) }}</option>@endforeach</select></div>
    <div class="form-group"><label for="rf-project">Project</label><select id="rf-project" name="project_id"><option value="">None</option>@foreach($projects as $p)<option value="{{ $p->id }}" @selected((int) old('project_id', $refund->project_id) === $p->id)>{{ $p->name }}</option>@endforeach</select></div>
</div></section>
<section class="admin-panel" style="margin-bottom:16px">
    <div class="admin-panel-head"><div><h2>Expenses</h2></div><button type="button" class="btn btn-outline btn-sm" data-rf-add><i class="fas fa-plus" aria-hidden="true"></i> Add expense</button></div>
    <div data-rf-items>
    @foreach($rows as $i => $row)
        <div class="rf-item">
            <input type="hidden" name="items[{{ $i }}][id]" value="{{ $row['id'] ?? '' }}">
            <div class="form-group"><label>Description * <input name="items[{{ $i }}][description]" value="{{ $row['description'] ?? '' }}" required maxlength="255"></label></div>
            <div class="form-group"><label>Category <select name="items[{{ $i }}][category]"><option value="">Choose</option>@foreach(\App\Models\StaffRefund::CATEGORIES as $c)<option @selected(($row['category'] ?? '') === $c)>{{ $c }}</option>@endforeach</select></label></div>
            <div class="form-group"><label>Paid to <input name="items[{{ $i }}][supplier]" value="{{ $row['supplier'] ?? '' }}" maxlength="190"></label></div>
            <div class="form-group"><label>Date * <input type="date" name="items[{{ $i }}][expense_date]" value="{{ $row['expense_date'] ?? '' }}" max="{{ today()->toDateString() }}" required></label></div>
            <div class="form-group"><label>Amount * <input type="number" step="0.01" min="0.01" name="items[{{ $i }}][amount]" value="{{ $row['amount'] ?? '' }}" required data-rf-amount></label></div>
            <button type="button" class="btn-icon danger" data-rf-remove aria-label="Remove expense"><i class="fas fa-xmark" aria-hidden="true"></i></button>
        </div>
    @endforeach
    </div>
    <p style="text-align:right"><strong>Total spent: <span data-rf-total>0.00</span></strong></p>
    <div class="modal-grid">
        <div class="form-group"><label for="rf-requested">Amount to claim</label><input id="rf-requested" type="number" step="0.01" min="0.01" name="amount_requested" value="{{ old('amount_requested', $partial ? $refund->amount_requested : '') }}"><small class="form-hint">Leave blank to claim everything.</small></div>
        <div class="form-group"><label for="rf-partial">Why are you claiming less?</label><input id="rf-partial" name="partial_reason" value="{{ old('partial_reason', $refund->partial_reason) }}" maxlength="1000"><small class="form-hint">Only if you claim part of the total.</small></div>
    </div>
</section>
<section class="admin-panel" style="margin-bottom:16px">
    <div class="admin-panel-head"><div><h2>How to pay you</h2><p>Only you, Finance and the Executive Director see this.</p></div></div>
    <div class="modal-grid">
        <div class="form-group"><label for="rf-method">Method</label><select id="rf-method" name="payment_method"><option value="">Finance decides</option>@foreach(\App\Models\PaymentVoucher::METHODS as $k => $label)<option value="{{ $k }}" @selected(old('payment_method', $refund->payment_method) === $k)>{{ $label }}</option>@endforeach</select></div>
        <div class="form-group"><label for="rf-details">Account or phone number</label><input id="rf-details" name="payment_details" value="{{ old('payment_details', $refund->payment_details) }}" maxlength="300" autocomplete="off"></div>
    </div>
</section>
<div class="auth-actions" style="display:flex;gap:8px;justify-content:flex-end"><a class="btn btn-outline" href="{{ $refund->exists ? route('staff.refunds.show', $refund) : route('staff.refunds.index') }}">Cancel</a><button class="btn btn-primary">Save and attach receipts</button></div>
</form>
<script>
document.addEventListener('DOMContentLoaded', () => {
    const list = document.querySelector('[data-rf-items]');
    let next = {{ (int) (count($rows) ? max(array_keys($rows)) + 1 : 1) }};
    const refresh = () => {
        const cents = [...list.querySelectorAll('[data-rf-amount]')].reduce((sum, el) => sum + Math.round((parseFloat(el.value) || 0) * 100), 0);
        document.querySelector('[data-rf-total]').textContent = (cents / 100).toLocaleString('en', { minimumFractionDigits: 2 });
        list.querySelectorAll('[data-rf-remove]').forEach(b => { b.hidden = list.children.length === 1; });
    };
    document.querySelector('[data-rf-add]').addEventListener('click', () => {
        const row = list.firstElementChild.cloneNode(true);
        row.querySelectorAll('input,select').forEach(el => { el.name = el.name.replace(/items\[\d+\]/, `items[${next}]`); el.value = ''; });
        next++;
        list.appendChild(row);
        refresh();
        row.querySelector('input:not([type=hidden])').focus();
    });
    list.addEventListener('click', e => { const b = e.target.closest('[data-rf-remove]'); if (b && list.children.length > 1) { b.closest('.rf-item').remove(); refresh(); } });
    list.addEventListener('input', refresh);
    refresh();
});
</script>
@endsection
