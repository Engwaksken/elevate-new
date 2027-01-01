@extends('layouts.admin')
@section('title','Payroll '.$run->periodLabel().' | ElevateHer360 Administration')
@section('content')
@php
    $m = fn ($n) => number_format((float) $n, 2);
    $seesFinance = \App\Support\FinanceAccess::canView(auth()->user());
    $columns = ['basic_salary' => 'Basic', 'allowances' => 'Allowances', 'paye' => 'PAYE', 'nssf_employee' => 'NSSF', 'other_deductions' => 'Other deductions', 'net_pay' => 'Net pay', 'nssf_employer' => 'Employer NSSF'];
@endphp
<style>.pay .num{text-align:right;white-space:nowrap}.pay tfoot td{font-weight:600;background:#f9fafb}</style>
<div class="admin-page-header">
    <div><span class="admin-eyebrow"><a href="{{ route('admin.payroll.index') }}">Payroll</a></span><h1>{{ $run->periodLabel() }} payroll</h1>
        <p>{{ $run->reference }} · {{ $run->currency }} · {{ \App\Models\PayrollRun::STATUS_LABELS[$run->status] }} · prepared by {{ $run->preparer?->name ?? '-' }}</p></div>
    <div class="admin-page-actions">
        <x-export-buttons />
        @if($canEdit)
            <form method="POST" action="{{ route('admin.payroll.submit', $run) }}" onsubmit="return confirm('Send this payroll to finance? You will not be able to change it unless they return it.')">@csrf<button class="btn btn-primary"><i class="fas fa-paper-plane" aria-hidden="true"></i> Send to finance</button></form>
        @endif
        @if($canProcess)
            <button type="button" class="btn btn-outline" data-modal-open="returnPayroll">Return to HR</button>
            <button type="button" class="btn btn-primary" data-modal-open="acceptPayroll">Accept and prepare voucher</button>
        @endif
    </div>
</div>
@include($seesFinance ? 'admin.finance.partials.nav' : 'admin.hr.partials.nav')
@if($errors->any())<div class="alert alert-danger" role="alert">@foreach($errors->all() as $e)<div>{{ $e }}</div>@endforeach</div>@endif
@if($run->finance_notes)<div class="alert {{ $run->status === 'returned' ? 'alert-warning' : 'alert-info' }}" role="status"><strong>From finance:</strong> {{ $run->finance_notes }}</div>@endif
@if($run->notes)<div class="alert alert-info" role="status"><strong>From HR:</strong> {{ $run->notes }}</div>@endif
@if($voucher)
<div class="alert alert-info" role="status">On payment voucher <strong>{{ $voucher->voucher_number }}</strong> ({{ $voucher->status === 'draft' ? 'awaiting approval' : $voucher->status }}).
    @if($seesFinance)<a href="{{ route('admin.finance.vouchers.index', ['search' => $voucher->voucher_number]) }}">Open voucher</a>@endif</div>
@endif

<div class="admin-stats-grid compact">
    @foreach(['gross' => 'Gross pay', 'paye' => 'PAYE', 'nssf_employee' => 'NSSF from staff', 'nssf_employer' => 'NSSF from employer', 'other_deductions' => 'Other deductions', 'net' => 'Net pay', 'cost' => 'Total cost'] as $k => $label)
        <div class="admin-stat" data-no-link><div><small>{{ $label }}</small><strong title="{{ $m($totals[$k]) }}">{{ \App\Support\FinanceAccess::compact($totals[$k]) }}</strong></div></div>
    @endforeach
</div>

@if($missing->isNotEmpty())
<div class="alert alert-warning" role="status">{{ $missing->count() }} staff are not on this payroll: {{ $missing->take(10)->map(fn ($e) => $e->user?->name ?? $e->employee_number)->implode(', ') }}{{ $missing->count() > 10 ? ' and others' : '' }}. Add a gross salary to their active contract, or add them here.</div>
@endif

<div class="admin-panel pay">
    @if($canEdit)
    <div class="admin-toolbar">
        <button type="button" class="btn btn-outline btn-sm" data-modal-open="addPay" @disabled($missing->isEmpty())><i class="fas fa-plus" aria-hidden="true"></i> Add staff</button>
        <form method="POST" action="{{ route('admin.payroll.refresh', $run) }}">@csrf<button class="btn btn-outline btn-sm">Add missing staff from contracts</button></form>
        <form method="POST" action="{{ route('admin.payroll.destroy', $run) }}" onsubmit="return confirm('Delete this payroll?')">@csrf @method('DELETE')<button class="btn btn-outline btn-sm">Delete payroll</button></form>
    </div>
    @endif
    <div class="admin-table-wrap"><table class="admin-table">
        <thead><tr><th>No.</th><th>Staff member</th>@foreach($columns as $label)<th class="num">{{ $label }}</th>@endforeach @if($canEdit)<th class="table-actions">Actions</th>@endif</tr></thead>
        <tbody>
        @forelse($run->items as $item)
            <tr>
                <td>{{ $loop->iteration }}</td>
                <td><strong>{{ $item->employee_name }}</strong><small class="admin-cell-hint">{{ implode(' · ', array_filter([$item->employee_number, $item->job_title, $item->statutory_auto ? null : 'PAYE/NSSF entered by hand'])) }}</small>@if($item->notes)<small class="admin-cell-hint">{{ $item->notes }}</small>@endif</td>
                @foreach($columns as $column => $label)<td class="num">{{ $m($item->{$column}) }}</td>@endforeach
                @if($canEdit)
                <td class="table-actions"><div class="action-group">
                    <button type="button" class="btn-icon" data-modal-open="pay{{ $item->id }}" aria-label="Edit {{ $item->employee_name }}" title="Edit"><i class="fas fa-pen" aria-hidden="true"></i></button>
                    <form method="POST" action="{{ route('admin.payroll.items.destroy', [$run, $item]) }}" onsubmit="return confirm('Remove this person from the payroll?')">@csrf @method('DELETE')<button class="btn-icon danger" aria-label="Remove {{ $item->employee_name }}" title="Remove"><i class="fas fa-trash" aria-hidden="true"></i></button></form>
                </div></td>
                @endif
            </tr>
        @empty
            <tr><td colspan="{{ count($columns) + 3 }}"><div class="admin-empty">No staff on this payroll. Add a gross salary to their active contracts, or use “Add staff” to choose several at once.</div></td></tr>
        @endforelse
        </tbody>
        @if($run->items->isNotEmpty())
        <tfoot><tr><td></td><td>Total ({{ $run->items->count() }})</td>@foreach($columns as $column => $label)<td class="num">{{ $m($run->items->sum($column)) }}</td>@endforeach @if($canEdit)<td></td>@endif</tr></tfoot>
        @endif
    </table></div>
    <p class="form-hint">Total cost = gross pay + employer NSSF. Automatic PAYE and NSSF apply to employment contracts paid in UGX; for consultants and USD pay, enter any tax by hand.</p>
</div>

@if($canEdit)
@foreach($run->items as $item)
<div class="eh-modal" id="pay{{ $item->id }}" aria-hidden="true"><div class="eh-modal-dialog">
<div class="eh-modal-header"><div><h2>{{ $item->employee_name }}</h2><p>{{ $run->periodLabel() }} · {{ $run->currency }}</p></div><button type="button" class="eh-modal-close" data-modal-close aria-label="Close"><i class="fas fa-xmark" aria-hidden="true"></i></button></div>
<form method="POST" action="{{ route('admin.payroll.items.update', [$run, $item]) }}" data-pay-form>@csrf @method('PUT')<div class="eh-modal-body"><div class="modal-grid">
    @foreach(['basic_salary' => 'Basic pay *', 'allowances' => 'Allowances', 'other_deductions' => 'Other deductions'] as $f => $label)
    <div class="form-group"><label for="{{ $f }}{{ $item->id }}">{{ $label }}</label><input id="{{ $f }}{{ $item->id }}" type="number" step=".01" min="0" name="{{ $f }}" value="{{ $item->{$f} }}" @required($f === 'basic_salary')></div>
    @endforeach
    <div class="form-group"><label for="auto{{ $item->id }}">PAYE and NSSF</label><select id="auto{{ $item->id }}" name="statutory_auto"><option value="1" @selected($item->statutory_auto)>Work out automatically</option><option value="0" @selected(! $item->statutory_auto)>Enter by hand</option></select></div>
    @foreach(['paye' => 'PAYE / tax', 'nssf_employee' => 'NSSF from staff', 'nssf_employer' => 'NSSF from employer'] as $f => $label)
    <div class="form-group" data-by-hand><label for="{{ $f }}{{ $item->id }}">{{ $label }}</label><input id="{{ $f }}{{ $item->id }}" type="number" step=".01" min="0" name="{{ $f }}" value="{{ $item->{$f} }}"></div>
    @endforeach
    <div class="form-group full"><label for="note{{ $item->id }}">Notes</label><input id="note{{ $item->id }}" name="notes" value="{{ $item->notes }}" maxlength="500" placeholder="e.g. salary advance recovered, joined on the 10th"></div>
</div></div><div class="eh-modal-footer"><button type="button" class="btn btn-outline" data-modal-close>Cancel</button><button class="btn btn-primary">Save</button></div></form>
</div></div>
@endforeach
@php $chosen = array_map('intval', (array) old('employee_ids', [])); @endphp
<div class="eh-modal" id="addPay" aria-hidden="true" role="dialog" aria-modal="true" aria-labelledby="addPayTitle" @if($chosen) data-modal-autoopen @endif><div class="eh-modal-dialog">
<div class="eh-modal-header"><div><h2 id="addPayTitle">Add staff</h2><p>Tick everyone to add and check their basic pay in {{ $run->currency }}.</p></div><button type="button" class="eh-modal-close" data-modal-close aria-label="Close"><i class="fas fa-xmark" aria-hidden="true"></i></button></div>
<form method="POST" action="{{ route('admin.payroll.items.store', $run) }}" data-add-pay>@csrf<div class="eh-modal-body">
    @if($chosen && $errors->any())<div class="alert alert-danger" role="alert">{{ $errors->first() }}</div>@endif
    <div style="display:flex;gap:8px;margin-bottom:8px;flex-wrap:wrap">
        <input type="search" placeholder="Find staff..." aria-label="Find staff" data-add-filter style="flex:1;min-width:160px;width:auto">
        <button type="button" class="btn btn-outline btn-sm" data-add-all>Select shown</button>
        <button type="button" class="btn btn-outline btn-sm" data-add-none>Clear</button>
    </div>
    @foreach($missing as $e)
    @php
        $name = $e->user?->name ?? $e->employee_number;
        $salary = $e->contracts->first(fn ($c) => (float) $c->gross_salary > 0 && $c->currency === $run->currency)?->gross_salary;
    @endphp
    <div data-add-row data-text="{{ \Illuminate\Support\Str::lower($name.' '.$e->employee_number.' '.$e->position?->title) }}" style="display:flex;gap:10px;align-items:center;padding:6px 0;border-bottom:1px solid #f2f4f7">
        <label style="flex:1;min-width:0;display:flex;gap:8px;align-items:center;font-weight:500;margin:0"><input type="checkbox" name="employee_ids[]" value="{{ $e->id }}" @checked(in_array((int) $e->id, $chosen, true)) style="width:auto"> <span>{{ $name }}<small class="admin-cell-hint">{{ implode(' · ', array_filter([$e->employee_number, $e->position?->title])) }}</small></span></label>
        <input type="number" step=".01" min="0.01" name="basic_salary[{{ $e->id }}]" value="{{ old('basic_salary.'.$e->id, $salary) }}" placeholder="Basic pay" aria-label="Basic pay for {{ $name }}" style="width:150px!important;min-width:0!important;flex:none">
    </div>
    @endforeach
</div><div class="eh-modal-footer"><span data-add-count role="status" style="margin-right:auto;font-size:.8rem;color:#667085"></span><button type="button" class="btn btn-outline" data-modal-close>Cancel</button><button class="btn btn-primary" data-add-submit>Add to payroll</button></div></form>
</div></div>
<script>
document.querySelectorAll('[data-pay-form]').forEach(function (form) {
    const mode = form.querySelector('[name=statutory_auto]');
    const sync = () => form.querySelectorAll('[data-by-hand]').forEach(el => { el.style.display = mode.value === '1' ? 'none' : ''; });
    mode.addEventListener('change', sync);
    sync();
});
(function () {
    const form = document.querySelector('[data-add-pay]');
    const rows = [...form.querySelectorAll('[data-add-row]')].map(el => ({ el, box: el.querySelector('[type=checkbox]'), pay: el.querySelector('[type=number]') }));
    const sync = () => {
        const count = rows.filter(r => r.box.checked).length;
        // Pay is needed only for the people ticked.
        rows.forEach(r => { r.pay.required = r.box.checked; });
        form.querySelector('[data-add-count]').textContent = count + ' selected';
        form.querySelector('[data-add-submit]').disabled = count === 0;
    };
    // Ticked people always stay in view, so nobody is added unseen.
    const filter = () => {
        const q = form.querySelector('[data-add-filter]').value.trim().toLowerCase();
        rows.forEach(r => { r.el.style.display = !q || r.box.checked || r.el.dataset.text.includes(q) ? 'flex' : 'none'; });
    };
    form.querySelector('[data-add-filter]').addEventListener('input', filter);
    form.querySelector('[data-add-filter]').addEventListener('keydown', e => { if (e.key === 'Enter') e.preventDefault(); });
    form.querySelector('[data-add-all]').addEventListener('click', () => { rows.forEach(r => { if (r.el.style.display !== 'none') r.box.checked = true; }); sync(); });
    form.querySelector('[data-add-none]').addEventListener('click', () => { rows.forEach(r => { r.box.checked = false; }); sync(); filter(); });
    rows.forEach(r => {
        r.box.addEventListener('change', sync);
        r.pay.addEventListener('input', () => { if (r.pay.value) { r.box.checked = true; sync(); } });
    });
    sync();
})();
</script>
@endif

@if($canProcess)
<div class="eh-modal" id="acceptPayroll" aria-hidden="true"><div class="eh-modal-dialog">
<div class="eh-modal-header"><div><h2>Accept payroll</h2><p>Prepares a voucher for {{ $run->currency }} {{ $m($totals['cost']) }} (net pay, PAYE, NSSF and other deductions). Someone else must approve it.</p></div><button type="button" class="eh-modal-close" data-modal-close aria-label="Close"><i class="fas fa-xmark" aria-hidden="true"></i></button></div>
<form method="POST" action="{{ route('admin.payroll.accept', $run) }}">@csrf<div class="eh-modal-body"><div class="modal-grid">
    <div class="form-group full"><label for="acc-line">Budget line *</label>@include('finance.partials.budget-line-select', ['id' => 'acc-line', 'required' => true, 'selected' => old('budget_line_id')])</div>
    <div class="form-group"><label for="acc-method">Payment method *</label><select id="acc-method" name="payment_method" required>@foreach(\App\Models\PaymentVoucher::METHODS as $k => $label)<option value="{{ $k }}">{{ $label }}</option>@endforeach</select></div>
    <div class="form-group full"><label for="acc-notes">Notes</label><textarea id="acc-notes" name="notes" rows="2" maxlength="2000"></textarea></div>
</div></div><div class="eh-modal-footer"><button type="button" class="btn btn-outline" data-modal-close>Cancel</button><button class="btn btn-primary">Prepare voucher</button></div></form>
</div></div>
<div class="eh-modal" id="returnPayroll" aria-hidden="true"><div class="eh-modal-dialog eh-modal-sm">
<div class="eh-modal-header"><div><h2>Return to HR</h2></div><button type="button" class="eh-modal-close" data-modal-close aria-label="Close"><i class="fas fa-xmark" aria-hidden="true"></i></button></div>
<form method="POST" action="{{ route('admin.payroll.return', $run) }}">@csrf<div class="eh-modal-body"><div class="form-group"><label for="ret-why">What needs to change? *</label><textarea id="ret-why" name="reason" rows="3" maxlength="2000" required></textarea></div></div>
<div class="eh-modal-footer"><button type="button" class="btn btn-outline" data-modal-close>Cancel</button><button class="btn btn-primary">Return</button></div></form>
</div></div>
@endif
@endsection
