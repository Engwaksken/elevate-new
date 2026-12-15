{{-- New requisition form body, in tabs. Expects $prefix (id prefix). Used in the staff and finance pages. --}}
<x-form-tabs :id="$prefix.'-tabs'" label="Requisition details" :tabs="[
    'details' => ['label' => 'Details', 'icon' => 'fa-file-lines', 'fields' => ['type', 'needed_by', 'budget_line_id', 'purpose', 'payee_name']],
    'items' => ['label' => 'Items', 'icon' => 'fa-list', 'fields' => ['items', 'items.*', 'items.*.description', 'items.*.quantity', 'items.*.unit_cost']],
    'codes' => ['label' => 'Codes', 'icon' => 'fa-hashtag', 'fields' => ['project_code', 'donor_code', 'gl_code']],
]">
<x-form-tab name="details"><div class="modal-grid">
    <div class="form-group"><label for="{{ $prefix }}-type">Type *</label><select id="{{ $prefix }}-type" name="type" required>@foreach(\App\Models\FinanceRequisition::TYPES as $value => $label)<option value="{{ $value }}" @selected(old('type') === $value)>{{ $label }}</option>@endforeach</select></div>
    <div class="form-group"><label for="{{ $prefix }}-needed">Needed by</label><input id="{{ $prefix }}-needed" type="date" name="needed_by" value="{{ old('needed_by') }}"></div>
    <div class="form-group full"><label for="{{ $prefix }}-line">Activity budget line *</label>@include('finance.partials.budget-line-select', ['id' => $prefix.'-line', 'selected' => old('budget_line_id'), 'required' => true])</div>
    <div class="form-group full"><label for="{{ $prefix }}-purpose">Purpose *</label><textarea id="{{ $prefix }}-purpose" name="purpose" rows="2" required placeholder="What the money is for">{{ old('purpose') }}</textarea></div>
    <div class="form-group full"><label for="{{ $prefix }}-payee">Pay to</label><input id="{{ $prefix }}-payee" name="payee_name" value="{{ old('payee_name') }}" maxlength="190"><small class="form-hint">Leave blank to pay the requester.</small></div>
</div></x-form-tab>
<x-form-tab name="codes"><p class="form-hint" style="margin-top:0">Optional. Blank codes are filled in from the activity and budget line.</p><div class="modal-grid">
    <div class="form-group"><label for="{{ $prefix }}-project">Project code</label><input id="{{ $prefix }}-project" name="project_code" value="{{ old('project_code') }}" maxlength="50"><small class="form-hint">Blank = the activity's project code.</small></div>
    <div class="form-group"><label for="{{ $prefix }}-donor">Donor code(s)</label><input id="{{ $prefix }}-donor" name="donor_code" value="{{ old('donor_code') }}" maxlength="100"><small class="form-hint">Blank = the budget line's funding source.</small></div>
    <div class="form-group"><label for="{{ $prefix }}-gl">General ledger code(s)</label><input id="{{ $prefix }}-gl" name="gl_code" value="{{ old('gl_code') }}" maxlength="100"><small class="form-hint">Blank = the budget line code.</small></div>
</div></x-form-tab>
<x-form-tab name="items">
<div data-req-items>
    <div class="crit-row" style="display:grid;grid-template-columns:3fr 90px 130px 110px 36px;gap:8px;font-weight:600;margin-top:8px"><span>Item</span><span>Qty</span><span>Unit cost</span><span>Amount</span><span></span></div>
    @foreach(old('items', [['description' => '', 'quantity' => 1, 'unit_cost' => '']]) as $i => $item)
    <div data-req-item style="display:grid;grid-template-columns:3fr 90px 130px 110px 36px;gap:8px;margin-bottom:6px;align-items:center">
        <input name="items[{{ $i }}][description]" value="{{ $item['description'] ?? '' }}" required maxlength="255" aria-label="Item description">
        <input type="number" step="any" min="0.01" name="items[{{ $i }}][quantity]" value="{{ $item['quantity'] ?? 1 }}" required aria-label="Quantity" data-q>
        <input type="number" step="any" min="0" name="items[{{ $i }}][unit_cost]" value="{{ $item['unit_cost'] ?? '' }}" required aria-label="Unit cost" data-c>
        <span data-a style="text-align:right">0</span>
        <button type="button" class="btn-icon danger" data-req-remove aria-label="Remove item"><i class="fas fa-xmark" aria-hidden="true"></i></button>
    </div>
    @endforeach
</div>
<p style="display:flex;justify-content:space-between;align-items:center"><button type="button" class="btn btn-outline btn-sm" data-req-add><i class="fas fa-plus" aria-hidden="true"></i> Add item</button><strong>Total: <span data-req-total>0</span></strong></p>
</x-form-tab>
</x-form-tabs>
@once
<script>
document.addEventListener('DOMContentLoaded', function () {
    document.querySelectorAll('[data-req-items]').forEach(box => {
        const form = box.closest('form'); let next = box.querySelectorAll('[data-req-item]').length;
        const calc = () => { let t = 0; box.querySelectorAll('[data-req-item]').forEach(r => { const a = (parseFloat(r.querySelector('[data-q]').value) || 0) * (parseFloat(r.querySelector('[data-c]').value) || 0); r.querySelector('[data-a]').textContent = a.toLocaleString(); t += a; }); form.querySelector('[data-req-total]').textContent = t.toLocaleString(undefined, {maximumFractionDigits: 2}); };
        form.querySelector('[data-req-add]').addEventListener('click', () => { const r = box.querySelector('[data-req-item]').cloneNode(true); r.querySelectorAll('input').forEach(i => { i.name = i.name.replace(/items\[\d+\]/, 'items[' + next + ']'); i.value = i.hasAttribute('data-q') ? 1 : ''; }); box.appendChild(r); next++; calc(); });
        box.addEventListener('click', e => { const b = e.target.closest('[data-req-remove]'); if (b && box.querySelectorAll('[data-req-item]').length > 1) { b.closest('[data-req-item]').remove(); calc(); } });
        box.addEventListener('input', calc); calc();
    });
});
</script>
@endonce
