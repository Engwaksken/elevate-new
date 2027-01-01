{{-- Fields of a purchase request, for the new and the edit form. Expects $prefix, $purchaseRequest (or null) and $useOld. --}}
@php
    $pr = $purchaseRequest;
    $v = fn (string $field, $saved = null) => $useOld ? old($field, $saved) : $saved;
    $rows = $v('items', $pr?->items->map(fn ($i) => ['item_name' => $i->item_name, 'quantity' => (float) $i->quantity, 'unit' => $i->unit, 'estimated_unit_cost' => $i->estimated_unit_cost, 'specification' => $i->specification, 'is_asset' => (int) $i->is_asset])->all()) ?: [['quantity' => 1]];
    $f = fn (string ...$names) => $useOld ? $names : [];
@endphp
<x-form-tabs :id="$prefix.'-tabs'" label="Purchase request details" :tabs="[
    'request' => ['label' => 'Request', 'icon' => 'fa-file-circle-plus', 'fields' => $f('required_date', 'department', 'currency', 'justification')],
    'funding' => ['label' => 'Funding & Links', 'icon' => 'fa-diagram-project', 'fields' => $f('programme_id', 'project_id', 'budget_line_id', 'funding_source')],
    'items' => ['label' => 'Items', 'icon' => 'fa-list-check', 'fields' => $f('items', 'items.*', 'items.*.item_name', 'items.*.quantity', 'items.*.unit', 'items.*.estimated_unit_cost', 'items.*.specification')],
]">
<x-form-tab name="request"><div class="modal-grid">
    <div class="form-group full"><label for="{{ $prefix }}-justification">Why is this needed?</label><textarea id="{{ $prefix }}-justification" name="justification" rows="3" placeholder="e.g. Training materials for 40 learners in the August digital skills class">{{ $v('justification', $pr?->justification) }}</textarea><small class="form-hint">Say what it is for and who will use it. Approvers read this first.</small></div>
    <div class="form-group"><label for="{{ $prefix }}-required">Needed by</label><input id="{{ $prefix }}-required" type="date" name="required_date" value="{{ $v('required_date', $pr?->required_date?->toDateString()) }}" @unless($pr) min="{{ today()->toDateString() }}" @endunless><small class="form-hint">Leave time for approval and for suppliers to quote.</small></div>
    <div class="form-group"><label for="{{ $prefix }}-department">Department</label><x-list-select :id="$prefix.'-department'" name="department" :options="$departmentOptions" :selected="$v('department', $pr ? $pr->department : ($defaultDepartment ?? null))" placeholder="Select department" :manage-url="\App\Support\MasterListAccess::departmentsUrl(auth()->user())" manage-label="Manage departments" empty-hint="No departments have been set up yet." /><small class="form-hint">The department that will use the items.</small></div>
    <div class="form-group"><label for="{{ $prefix }}-currency">Currency</label><input id="{{ $prefix }}-currency" name="currency" value="{{ $v('currency', $pr?->currency ?: 'UGX') }}" maxlength="3" placeholder="e.g. UGX"><small class="form-hint">Three letters, such as UGX or USD.</small></div>
</div></x-form-tab>
<x-form-tab name="funding"><div class="modal-grid">
    <div class="form-group"><label for="{{ $prefix }}-programme">Programme</label><select id="{{ $prefix }}-programme" name="programme_id"><option value="">None</option>@foreach($programmes as $x)<option value="{{ $x->id }}" @selected((int) $v('programme_id', $pr?->programme_id) === $x->id)>{{ $x->name }}</option>@endforeach</select><small class="form-hint">The programme this purchase supports.</small></div>
    <div class="form-group"><label for="{{ $prefix }}-project">Project</label><select id="{{ $prefix }}-project" name="project_id"><option value="">None</option>@foreach($projects as $x)<option value="{{ $x->id }}" @selected((int) $v('project_id', $pr?->project_id) === $x->id)>{{ $x->name }}</option>@endforeach</select><small class="form-hint">Choose None if it is not for one project.</small></div>
    <div class="form-group"><label for="{{ $prefix }}-budget-line">Budget line</label>@include('finance.partials.budget-line-select', ['id' => $prefix.'-budget-line', 'selected' => $v('budget_line_id', $pr?->budget_line_id)])<small class="form-hint">Ask Finance if you do not know it.</small></div>
    <div class="form-group"><label for="{{ $prefix }}-funding">Funding source</label><x-list-select :id="$prefix.'-funding'" name="funding_source" :options="$fundingSourceOptions" :selected="$v('funding_source', $pr?->funding_source)" placeholder="Select funding source" :manage-url="\App\Support\MasterListAccess::fundingSourcesUrl(auth()->user())" manage-label="Manage funding sources" empty-hint="No funding sources have been set up yet." /><small class="form-hint">The donor or fund that pays.</small></div>
</div></x-form-tab>
<x-form-tab name="items">
    <p class="form-hint" style="margin:0 0 10px">One line for each item. Estimates are fine: suppliers quote the real price later.</p>
    <div data-spr-items data-next="{{ (int) max(array_keys($rows)) + 1 }}">
    @foreach($rows as $i => $item)
        <div class="spr-item-row">
            <div class="form-group"><label>Item or service * <input name="items[{{ $i }}][item_name]" value="{{ $item['item_name'] ?? '' }}" required maxlength="190" placeholder="e.g. A4 printing paper"></label></div>
            <div class="form-group"><label>Quantity * <input type="number" step=".01" min=".01" name="items[{{ $i }}][quantity]" value="{{ $item['quantity'] ?? 1 }}" required placeholder="e.g. 10"></label></div>
            <div class="form-group"><label>Unit <input name="items[{{ $i }}][unit]" value="{{ $item['unit'] ?? '' }}" maxlength="50" placeholder="e.g. reams"></label></div>
            <div class="form-group"><label>Cost of one <input type="number" step=".01" min="0" name="items[{{ $i }}][estimated_unit_cost]" value="{{ $item['estimated_unit_cost'] ?? '' }}" placeholder="e.g. 25000"></label></div>
            <button type="button" class="st-icon-btn spr-remove" data-spr-remove aria-label="Remove item" @if(count($rows) === 1) hidden @endif><i class="fas fa-xmark"></i></button>
            <div class="form-group spr-spec"><label>Specification <input name="items[{{ $i }}][specification]" value="{{ $item['specification'] ?? '' }}" placeholder="Size, model, colour or quality, e.g. 80 gsm, white"></label></div>
            <input type="hidden" name="items[{{ $i }}][is_asset]" value="{{ (int) ($item['is_asset'] ?? 0) }}">
        </div>
    @endforeach
    </div>
    <div style="display:flex;justify-content:space-between;align-items:center;gap:10px"><button type="button" class="btn btn-outline btn-sm" data-spr-add><i class="fas fa-plus" aria-hidden="true"></i> Add item</button><strong>Estimated total: <span data-spr-total>0.00</span></strong></div>
</x-form-tab>
</x-form-tabs>
