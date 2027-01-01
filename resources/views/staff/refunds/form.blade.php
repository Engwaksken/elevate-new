{{-- New or edited refund claim: a dialog over My Refunds (see partials/record-modal-host). --}}
@php
    $rows = old('items', $refund->exists ? $refund->items->map(fn ($i) => ['id' => $i->id, 'description' => $i->description, 'category' => $i->category, 'supplier' => $i->supplier, 'expense_date' => $i->expense_date->toDateString(), 'amount' => $i->amount])->all() : [[]]);
    $partial = $refund->exists && $refund->amount_requested !== $refund->total_spent;
    $back = $refund->exists ? route('staff.refunds.show', $refund) : null;
@endphp
<div class="eh-modal is-open" id="recordModal" data-record-modal data-record-modal-keep role="dialog" aria-modal="true" aria-labelledby="recordModalTitle"><div class="eh-modal-dialog eh-modal-lg" tabindex="-1">
<div class="eh-modal-header"><div><h2 id="recordModalTitle">{{ $refund->exists ? 'Edit '.$refund->reference : 'New refund claim' }}</h2><p>Fill in the three tabs and save. You attach the receipts next.</p></div><button type="button" class="eh-modal-close" data-modal-close aria-label="Close"><i class="fas fa-xmark" aria-hidden="true"></i></button></div>
<form method="POST" action="{{ $refund->exists ? route('staff.refunds.update', $refund) : route('staff.refunds.store') }}">@csrf @if($refund->exists)@method('PUT')@endif
<div class="eh-modal-body">
@include('partials.record-modal-messages')
<x-form-tabs id="refund-form" label="Refund claim" :tabs="[
    'claim' => ['label' => 'What it was for', 'icon' => 'fa-file-lines', 'fields' => ['purpose', 'programme_id', 'project_id', 'activity_id', 'budget_line_id', 'cost_centre']],
    'expenses' => ['label' => 'Expenses', 'icon' => 'fa-receipt', 'fields' => ['currency', 'items', 'items.*', 'amount_requested', 'partial_reason']],
    'payment' => ['label' => 'How to pay you', 'icon' => 'fa-money-bill-wave', 'fields' => ['payment_method', 'payment_details']],
]">
<x-form-tab name="claim"><div class="modal-grid">
    <div class="form-group full"><label for="rf-purpose">What was the money for? *</label><textarea id="rf-purpose" name="purpose" rows="2" required maxlength="2000" placeholder="e.g. Transport and lunch for the Gulu school visit">{{ old('purpose', $refund->purpose) }}</textarea><small class="form-hint">Say what the work was. Finance reads this first.</small></div>
    <div class="form-group"><label for="rf-programme">Programme</label><select id="rf-programme" name="programme_id" data-rf-programme><option value="">None</option>@foreach($programmes as $p)<option value="{{ $p->id }}" @selected((int) old('programme_id', $refund->programme_id) === $p->id)>{{ $p->name }}</option>@endforeach</select></div>
    <div class="form-group"><label for="rf-project">Project</label><select id="rf-project" name="project_id" data-rf-project><option value="">None</option>@foreach($projects as $p)<option value="{{ $p->id }}" data-programme="{{ $p->programme_id }}" @selected((int) old('project_id', $refund->project_id) === $p->id)>{{ $p->name }}</option>@endforeach</select><small class="form-hint">Choose a programme first to see only its projects.</small></div>
    <div class="form-group"><label for="rf-line">Budget line</label>@include('finance.partials.budget-line-select', ['id' => 'rf-line', 'selected' => old('budget_line_id', $refund->budget_line_id)])</div>
    <div class="form-group"><label for="rf-cost">Cost centre</label><input id="rf-cost" name="cost_centre" value="{{ old('cost_centre', $refund->cost_centre) }}" maxlength="100" placeholder="e.g. Operations"><small class="form-hint">Only if you do not know the budget line.</small></div>
    <div class="form-group"><label for="rf-activity">Activity</label><select id="rf-activity" name="activity_id"><option value="">None</option>@foreach($activities as $a)<option value="{{ $a->id }}" @selected((int) old('activity_id', $refund->activity_id) === $a->id)>{{ trim($a->activity_code.' '.$a->title) }}</option>@endforeach</select></div>
</div></x-form-tab>
<x-form-tab name="expenses">
<div class="modal-grid" style="margin-bottom:12px">
    <div class="form-group"><label for="rf-currency">Currency *</label><input id="rf-currency" name="currency" value="{{ old('currency', $refund->currency) }}" maxlength="3" required placeholder="e.g. UGX"><small class="form-hint">One currency per claim. Make a separate claim for another currency.</small></div>
</div>
    <div data-rf-items data-rf-next="{{ count($rows) ? max(array_keys($rows)) + 1 : 1 }}">
    @foreach($rows as $i => $row)
        <div class="rf-item">
            <input type="hidden" name="items[{{ $i }}][id]" value="{{ $row['id'] ?? '' }}">
            <div class="form-group"><label>Description * <input name="items[{{ $i }}][description]" value="{{ $row['description'] ?? '' }}" required maxlength="255" placeholder="e.g. Taxi to Gulu"></label></div>
            <div class="form-group"><label>Category <select name="items[{{ $i }}][category]"><option value="">Choose</option>@foreach(\App\Models\StaffRefund::CATEGORIES as $c)<option @selected(($row['category'] ?? '') === $c)>{{ $c }}</option>@endforeach</select></label></div>
            <div class="form-group"><label>Paid to <input name="items[{{ $i }}][supplier]" value="{{ $row['supplier'] ?? '' }}" maxlength="190" placeholder="e.g. Name of the shop or driver"></label></div>
            <div class="form-group"><label>Date * <input type="date" name="items[{{ $i }}][expense_date]" value="{{ $row['expense_date'] ?? '' }}" max="{{ today()->toDateString() }}" required></label></div>
            <div class="form-group"><label>Amount * <input type="number" step="0.01" min="0.01" name="items[{{ $i }}][amount]" value="{{ $row['amount'] ?? '' }}" required placeholder="e.g. 35000" data-rf-amount></label></div>
            <button type="button" class="btn-icon danger" data-rf-remove aria-label="Remove expense"><i class="fas fa-xmark" aria-hidden="true"></i></button>
        </div>
    @endforeach
    </div>
    <div style="display:flex;justify-content:space-between;align-items:center;gap:10px;margin:0 0 16px"><button type="button" class="btn btn-outline btn-sm" data-rf-add><i class="fas fa-plus" aria-hidden="true"></i> Add expense</button><strong>Total spent: <span data-rf-total>0.00</span></strong></div>
    <div class="modal-grid">
        <div class="form-group"><label for="rf-requested">Amount to claim</label><input id="rf-requested" type="number" step="0.01" min="0.01" name="amount_requested" value="{{ old('amount_requested', $partial ? $refund->amount_requested : '') }}" placeholder="e.g. 30000"><small class="form-hint">Leave blank to claim everything.</small></div>
        <div class="form-group"><label for="rf-partial">Why are you claiming less?</label><input id="rf-partial" name="partial_reason" value="{{ old('partial_reason', $refund->partial_reason) }}" maxlength="1000" placeholder="e.g. I paid for my own drinks"><small class="form-hint">Only if you claim part of the total.</small></div>
    </div>
</x-form-tab>
<x-form-tab name="payment">
    <p class="form-hint" style="margin:0 0 12px">Only you, Finance and the Executive Director see this.</p>
    <div class="modal-grid">
        <div class="form-group"><label for="rf-method">Method</label><select id="rf-method" name="payment_method"><option value="">Finance decides</option>@foreach(\App\Models\PaymentVoucher::METHODS as $k => $label)<option value="{{ $k }}" @selected(old('payment_method', $refund->payment_method) === $k)>{{ $label }}</option>@endforeach</select></div>
        <div class="form-group"><label for="rf-details">Account or phone number</label><input id="rf-details" name="payment_details" value="{{ old('payment_details', $refund->payment_details) }}" maxlength="300" autocomplete="off" placeholder="e.g. 0700 000 000, or bank and account number"><small class="form-hint">Where Finance should send the money.</small></div>
    </div>
</x-form-tab>
</x-form-tabs>
</div>
<div class="eh-modal-footer">@if($back)<a class="btn btn-outline" href="{{ $back }}" data-record-modal-link>Cancel</a>@else<button type="button" class="btn btn-outline" data-modal-close>Cancel</button>@endif<button class="btn btn-primary">Save and attach receipts</button></div>
</form></div></div>
