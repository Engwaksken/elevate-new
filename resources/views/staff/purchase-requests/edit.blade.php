@extends('layouts.admin')
@section('title','Edit '.$purchaseRequest->request_number.' | ElevateHer360')
@section('content')
@php
    $rows = old('items', $purchaseRequest->items->map(fn ($i) => ['item_name' => $i->item_name, 'quantity' => (float) $i->quantity, 'unit' => $i->unit, 'estimated_unit_cost' => $i->estimated_unit_cost, 'specification' => $i->specification, 'is_asset' => (int) $i->is_asset])->all() ?: [['quantity' => 1]]);
    $returned = $purchaseRequest->approvals()->whereIn('decision', ['returned'])->latest('acted_at')->value('comments') ?: $purchaseRequest->approvalActions()->where('action', 'returned')->reorder('id', 'desc')->value('comments');
@endphp
<style>.pre-item{display:grid;grid-template-columns:2.2fr .7fr .8fr 1fr 34px;gap:8px;align-items:end;margin-bottom:10px;padding:10px;border:1px solid #eef0f3;border-radius:9px}.pre-item .form-group{margin:0;min-width:0}.pre-item .wide{grid-column:1/-1}@media(max-width:700px){.pre-item{grid-template-columns:1fr 1fr}}</style>
<div class="admin-page-header"><div><span class="admin-eyebrow"><a href="{{ route('staff.purchase-requests.index') }}">My Purchase Requests</a></span><h1>Edit {{ $purchaseRequest->request_number }}</h1></div></div>
@if($errors->any())<div class="alert alert-danger" role="alert">@foreach($errors->all() as $e)<div>{{ $e }}</div>@endforeach</div>@endif
@if($returned)<div class="alert alert-info" role="status"><strong>Returned:</strong> {{ $returned }}</div>@endif
<form method="POST" action="{{ route('staff.purchase-requests.update', $purchaseRequest) }}">@csrf @method('PUT')
<section class="admin-panel" style="margin-bottom:16px"><div class="modal-grid">
    <div class="form-group full"><label for="pre-why">Why is this needed?</label><textarea id="pre-why" name="justification" rows="2">{{ old('justification', $purchaseRequest->justification) }}</textarea></div>
    <div class="form-group"><label for="pre-date">Needed by</label><input id="pre-date" type="date" name="required_date" value="{{ old('required_date', $purchaseRequest->required_date?->toDateString()) }}"></div>
    <div class="form-group"><label for="pre-currency">Currency</label><input id="pre-currency" name="currency" value="{{ old('currency', $purchaseRequest->currency ?: 'UGX') }}" maxlength="3"></div>
    <div class="form-group"><label for="pre-dept">Department</label><x-list-select id="pre-dept" name="department" :options="$departmentOptions" :selected="old('department', $purchaseRequest->department)" placeholder="Select department" /></div>
    <div class="form-group"><label for="pre-fund">Funding source</label><x-list-select id="pre-fund" name="funding_source" :options="$fundingSourceOptions" :selected="old('funding_source', $purchaseRequest->funding_source)" placeholder="Select funding source" /></div>
    <div class="form-group"><label for="pre-prog">Programme</label><select id="pre-prog" name="programme_id"><option value="">None</option>@foreach($programmes as $x)<option value="{{ $x->id }}" @selected((int) old('programme_id', $purchaseRequest->programme_id) === $x->id)>{{ $x->name }}</option>@endforeach</select></div>
    <div class="form-group"><label for="pre-proj">Project</label><select id="pre-proj" name="project_id"><option value="">None</option>@foreach($projects as $x)<option value="{{ $x->id }}" @selected((int) old('project_id', $purchaseRequest->project_id) === $x->id)>{{ $x->name }}</option>@endforeach</select></div>
    <div class="form-group"><label for="pre-line">Budget line</label>@include('finance.partials.budget-line-select', ['id' => 'pre-line', 'selected' => old('budget_line_id', $purchaseRequest->budget_line_id)])</div>
</div></section>
<section class="admin-panel" style="margin-bottom:16px">
    <div class="admin-panel-head"><div><h2>Items</h2></div><button type="button" class="btn btn-outline btn-sm" data-pre-add><i class="fas fa-plus" aria-hidden="true"></i> Add item</button></div>
    <div data-pre-items>@foreach($rows as $i => $row)
        <div class="pre-item">
            <div class="form-group"><label>Item or service * <input name="items[{{ $i }}][item_name]" value="{{ $row['item_name'] ?? '' }}" required maxlength="190"></label></div>
            <div class="form-group"><label>Quantity * <input type="number" step=".01" min=".01" name="items[{{ $i }}][quantity]" value="{{ $row['quantity'] ?? 1 }}" required></label></div>
            <div class="form-group"><label>Unit <input name="items[{{ $i }}][unit]" value="{{ $row['unit'] ?? '' }}" maxlength="50"></label></div>
            <div class="form-group"><label>Unit cost <input type="number" step=".01" min="0" name="items[{{ $i }}][estimated_unit_cost]" value="{{ $row['estimated_unit_cost'] ?? '' }}"></label></div>
            <button type="button" class="btn-icon danger" data-pre-remove aria-label="Remove item"><i class="fas fa-xmark" aria-hidden="true"></i></button>
            <div class="form-group wide"><label>Specification <input name="items[{{ $i }}][specification]" value="{{ $row['specification'] ?? '' }}"></label></div>
            <input type="hidden" name="items[{{ $i }}][is_asset]" value="{{ (int) ($row['is_asset'] ?? 0) }}">
        </div>@endforeach</div>
</section>
<div style="display:flex;gap:8px;justify-content:flex-end"><a class="btn btn-outline" href="{{ route('staff.purchase-requests.index') }}">Cancel</a><button class="btn btn-outline" name="submit_now" value="0">Save</button><button class="btn btn-primary" name="submit_now" value="1">Submit for approval</button></div>
</form>
<script>
document.addEventListener('DOMContentLoaded', () => {
    const list = document.querySelector('[data-pre-items]');
    let next = {{ (int) max(array_keys($rows)) + 1 }};
    document.querySelector('[data-pre-add]').addEventListener('click', () => {
        const row = list.firstElementChild.cloneNode(true);
        row.querySelectorAll('input').forEach(el => { el.name = el.name.replace(/items\[\d+\]/, `items[${next}]`); el.value = el.name.endsWith('[quantity]') ? 1 : (el.type === 'hidden' ? 0 : ''); });
        next++; list.appendChild(row); row.querySelector('input').focus();
    });
    list.addEventListener('click', e => { const b = e.target.closest('[data-pre-remove]'); if (b && list.children.length > 1) b.closest('.pre-item').remove(); });
});
</script>
@endsection
