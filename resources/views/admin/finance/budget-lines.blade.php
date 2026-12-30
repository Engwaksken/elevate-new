@extends('layouts.admin')
@section('title','Budget lines | ElevateHer360 Administration')
@section('content')
@php
    $canManage = \App\Support\FinanceAccess::canManage(auth()->user());
    $fmt = fn ($n) => number_format((float) $n, 0);
@endphp
<style>
.bl-activity{border:1px solid var(--ad-border,#e4e7ec);border-radius:12px;margin-bottom:14px;overflow:hidden;background:#fff}
.bl-activity > header{display:flex;justify-content:space-between;gap:12px;align-items:center;padding:10px 14px;background:#f9fafb;flex-wrap:wrap}
.bl-activity > header h3{margin:0;font-size:1rem}
.bl-bar{height:6px;background:#eaecf0;border-radius:4px;overflow:hidden;display:flex;min-width:120px}
.bl-bar span{display:block;height:100%}
.bl-num{text-align:right;white-space:nowrap}
.eh-modal-dialog.eh-modal-xl{width:min(1150px,calc(100vw - 32px)) !important;max-width:1150px !important}
.ml-table td{padding:4px}
.ml-table input,.ml-table select{width:100%;min-width:0}
</style>
<div class="admin-page-header">
    <div><span class="admin-eyebrow">Finance</span><h1>Budget lines</h1><p>Cost every activity line by line. Requisitions, purchase requests and vouchers are charged to a budget line, so you always see what is committed, spent and still available.</p></div>
    <div class="admin-page-actions"><x-export-buttons>@if($canManage)<button type="button" data-modal-open="importBudgetLinesModal"><i class="fas fa-file-arrow-up" aria-hidden="true"></i> Bulk upload</button>@endif</x-export-buttons>@if($canManage)<button type="button" class="btn btn-primary" data-modal-open="addLinesModal"><i class="fas fa-plus" aria-hidden="true"></i> Add budget lines</button>@endif</div>
</div>
@include('admin.finance.partials.nav')
@include('partials.import-errors')

<div class="admin-stats-grid compact">
    @foreach([['activities', 'Activities', 'fa-list-check'], ['without', 'Activities without a budget', 'fa-triangle-exclamation'], ['lines', 'Budget lines', 'fa-bars'], ['budget', 'Total budgeted', 'fa-coins']] as [$k, $label, $icon])
        <div class="admin-stat"><span class="admin-stat-icon"><i class="fas {{ $icon }}" aria-hidden="true"></i></span><div><small>{{ $label }}</small><strong @if($k === 'budget') title="{{ $fmt($stats[$k]) }}" @endif>{{ $k === 'budget' ? \App\Support\FinanceAccess::compact($stats[$k]) : number_format($stats[$k]) }}</strong></div></div>
    @endforeach
</div>

<div class="admin-panel">
<form method="GET" class="admin-toolbar" data-auto-filter>
    <div class="search-box"><i class="fas fa-magnifying-glass" aria-hidden="true"></i><input name="search" value="{{ request('search') }}" placeholder="Search activity or budget line..." aria-label="Search"></div>
    <select name="workplan_id" aria-label="Workplan"><option value="">All workplans</option>@foreach($workplans as $w)<option value="{{ $w->id }}" @selected((int) request('workplan_id') === $w->id)>{{ $w->title }}</option>@endforeach</select>
    <select name="coverage" aria-label="Coverage"><option value="">All activities</option><option value="missing" @selected(request('coverage') === 'missing')>Without budget lines</option></select>
    <button class="btn btn-primary btn-sm">Apply</button><a href="{{ route('admin.finance.budget-lines.index') }}" class="btn btn-outline btn-sm">Reset</a>
</form>

@forelse($activities as $activity)
    @php
        $lines = $activity->budgetLines;
        $sum = fn ($key) => $lines->sum(fn ($l) => $positions[$l->id][$key] ?? 0);
        $budget = $lines->sum('amount'); $spent = $sum('spent'); $committed = $sum('committed');
        $currency = $lines->first()?->currency ?? ($activity->currency ?: 'UGX');
    @endphp
    <section class="bl-activity" aria-labelledby="act-{{ $activity->id }}">
        <header>
            <div><h3 id="act-{{ $activity->id }}">{{ $activity->activity_code ? $activity->activity_code.' · ' : '' }}{{ $activity->title }}</h3><small class="admin-cell-hint">{{ $activity->workplan?->title ?? 'No workplan' }}</small></div>
            <div style="display:flex;gap:14px;align-items:center;flex-wrap:wrap">
                @if($budget > 0)
                    <div title="Spent {{ $fmt($spent) }} · committed {{ $fmt($committed) }} of {{ $fmt($budget) }}">
                        <div class="bl-bar"><span style="width:{{ min(100, $spent / $budget * 100) }}%;background:#d92d20"></span><span style="width:{{ max(0, min(100 - $spent / $budget * 100, $committed / $budget * 100)) }}%;background:#f79009"></span></div>
                        <small class="admin-cell-hint">{{ $currency }} {{ $fmt($budget - $spent - $committed) }} available of {{ $fmt($budget) }}</small>
                    </div>
                @else
                    <span class="status-chip pending">No budget yet</span>
                @endif
                @if($canManage)<button type="button" class="btn btn-outline btn-sm" data-modal-open="addLine{{ $activity->id }}"><i class="fas fa-plus" aria-hidden="true"></i> Add lines</button>@endif
            </div>
        </header>
        @if($lines->isNotEmpty())
        <div class="admin-table-wrap"><table class="admin-table">
            <thead><tr><th>Code</th><th>Budget line</th><th>Category</th><th class="bl-num">Qty × unit cost × freq.</th><th class="bl-num">Budget</th><th class="bl-num">Committed</th><th class="bl-num">Spent</th><th class="bl-num">Available</th>@if($canManage)<th class="table-actions"></th>@endif</tr></thead>
            <tbody>
            @foreach($lines as $line)
                @php $p = $positions[$line->id] ?? ['committed' => 0, 'spent' => 0, 'available' => (float) $line->amount]; @endphp
                <tr>
                    <td>{{ $line->code ?: '-' }}@if($line->gl_code)<small class="admin-cell-hint" title="GL code">GL {{ $line->gl_code }}</small>@endif</td>
                    <td>{{ $line->description }}@if($line->funding_source)<small class="admin-cell-hint">{{ $line->funding_source }}</small>@endif</td>
                    <td>{{ $line->category ?: '-' }}</td>
                    <td class="bl-num">{{ (float) $line->quantity }} {{ $line->unit }} × {{ $fmt($line->unit_cost) }} × {{ (float) $line->frequency }}</td>
                    <td class="bl-num"><strong>{{ $line->currency }} {{ $fmt($line->amount) }}</strong></td>
                    <td class="bl-num">{{ $fmt($p['committed']) }}</td>
                    <td class="bl-num">{{ $fmt($p['spent']) }}</td>
                    <td class="bl-num" style="color:{{ $p['available'] < 0 ? '#b42318' : 'inherit' }}">{{ $fmt($p['available']) }}</td>
                    @if($canManage)<td class="table-actions"><div class="action-group">
                        <button type="button" class="btn-icon" data-modal-open="editLine{{ $line->id }}" aria-label="Edit {{ $line->description }}" title="Edit"><i class="fas fa-pen" aria-hidden="true"></i></button>
                        <form method="POST" action="{{ route('admin.finance.budget-lines.destroy', $line) }}" onsubmit="return confirm('Delete this budget line?')">@csrf @method('DELETE')<button class="btn-icon danger" aria-label="Delete {{ $line->description }}" title="Delete"><i class="fas fa-trash" aria-hidden="true"></i></button></form>
                    </div></td>@endif
                </tr>
            @endforeach
            </tbody>
        </table></div>
        @endif
    </section>
@empty
    <div class="admin-empty">No activities found. Activities come from workplans.</div>
@endforelse
<div class="admin-pagination">{{ $activities->links() }}</div>
</div>

@if($canManage)
@foreach($activities as $activity)
    @include('admin.finance.partials.multi-line-form', ['mid' => 'addLine'.$activity->id, 'activity' => $activity])
    @foreach($activity->budgetLines as $line)
        @php $mid = 'editLine'.$line->id; @endphp
        <div class="eh-modal" id="{{ $mid }}" aria-hidden="true"><div class="eh-modal-dialog eh-modal-lg">
        <div class="eh-modal-header"><div><h2>{{ $line ? 'Edit budget line' : 'Add budget line' }}</h2><p>{{ $activity->title }}</p></div><button type="button" class="eh-modal-close" data-modal-close aria-label="Close"><i class="fas fa-xmark" aria-hidden="true"></i></button></div>
        <form method="POST" action="{{ $line ? route('admin.finance.budget-lines.update', $line) : route('admin.finance.budget-lines.store') }}" data-line-form>@csrf @if($line) @method('PUT') @else <input type="hidden" name="activity_id" value="{{ $activity->id }}"> @endif
        <div class="eh-modal-body"><div class="modal-grid">
            <div class="form-group"><label for="{{ $mid }}-code">Code</label><input id="{{ $mid }}-code" name="code" value="{{ $line?->code }}" maxlength="50" placeholder="e.g. 1.1.3"></div>
            <div class="form-group"><label for="{{ $mid }}-gl">GL code</label>@include('finance.partials.gl-select', ['id' => $mid.'-gl', 'name' => 'gl_code', 'selected' => $line?->gl_code])</div>
            <div class="form-group"><label for="{{ $mid }}-cat">Category</label><select id="{{ $mid }}-cat" name="category"><option value="">Choose...</option>@foreach(\App\Models\BudgetLine::CATEGORIES as $c)<option @selected($line?->category === $c)>{{ $c }}</option>@endforeach</select></div>
            <div class="form-group full"><label for="{{ $mid }}-desc">Description *</label><input id="{{ $mid }}-desc" name="description" value="{{ $line?->description }}" required maxlength="255" placeholder="e.g. Participant transport refund"></div>
            <div class="form-group"><label for="{{ $mid }}-qty">Quantity *</label><input id="{{ $mid }}-qty" type="number" step="any" min="0" name="quantity" value="{{ $line ? (float) $line->quantity : 1 }}" required data-calc></div>
            <div class="form-group"><label for="{{ $mid }}-unit">Unit</label><input id="{{ $mid }}-unit" name="unit" value="{{ $line?->unit }}" maxlength="50" placeholder="e.g. participants"></div>
            <div class="form-group"><label for="{{ $mid }}-cost">Unit cost *</label><input id="{{ $mid }}-cost" type="number" step="any" min="0" name="unit_cost" value="{{ $line ? (float) $line->unit_cost : '' }}" required data-calc></div>
            <div class="form-group"><label for="{{ $mid }}-freq">Frequency *</label><input id="{{ $mid }}-freq" type="number" step="any" min="0" name="frequency" value="{{ $line ? (float) $line->frequency : 1 }}" required data-calc><small class="form-hint">Days, sessions or months.</small></div>
            <div class="form-group"><label for="{{ $mid }}-cur">Currency *</label><input id="{{ $mid }}-cur" name="currency" value="{{ $line?->currency ?? ($activity->currency ?: 'UGX') }}" maxlength="3" required></div>
            <div class="form-group"><label for="{{ $mid }}-fs">Funding source</label><x-list-select id="{{ $mid }}-fs" name="funding_source" :options="$fundingSourceOptions" :selected="$line?->funding_source ?? $activity->funding_source" placeholder="Select funding source" /></div>
            <div class="form-group full"><label for="{{ $mid }}-notes">Notes</label><textarea id="{{ $mid }}-notes" name="notes" rows="2">{{ $line?->notes }}</textarea></div>
            <p class="full" style="margin:0"><strong>Amount: <span data-calc-total>0</span></strong></p>
        </div></div>
        <div class="eh-modal-footer"><button type="button" class="btn btn-outline" data-modal-close>Cancel</button><button class="btn btn-primary">{{ $line ? 'Save' : 'Add line' }}</button></div>
        </form></div></div>
    @endforeach
@endforeach
@include('admin.finance.partials.multi-line-form', ['mid' => 'addLinesModal', 'activity' => null])
@include('partials.bulk-upload-modal', [
    'id' => 'importBudgetLinesModal', 'title' => 'Bulk upload budget lines', 'noun' => 'budget lines',
    'action' => route('admin.finance.budget-lines.import'), 'template' => route('admin.finance.budget-lines.import-template'),
    'columns' => \App\Services\Finance\BudgetLineImporter::columns(),
    'notes' => 'One sheet can hold lines for many activities. Amount = quantity × unit cost × frequency, and each activity\'s budget is updated to the total of its lines.',
    'guide' => 'Funding sources: '.(collect($fundingSourceOptions)->join(', ') ?: 'none set up').'.',
    'extra' => view('admin.finance.partials.import-workplan', ['workplans' => $workplans])->render(),
])
<script>
document.querySelectorAll('[data-multi-line]').forEach(form => {
    const body = form.querySelector('[data-ml-rows]');
    const fmt = n => n.toLocaleString(undefined, {maximumFractionDigits: 2});
    const calc = () => {
        let total = 0;
        body.querySelectorAll('[data-ml-row]').forEach(row => {
            const v = ['[data-q]', '[data-c]', '[data-f]'].map(s => parseFloat(row.querySelector(s).value) || 0);
            const amount = v[0] * v[1] * v[2]; total += amount;
            row.querySelector('[data-ml-amount]').textContent = fmt(amount);
        });
        form.querySelector('[data-ml-total]').textContent = fmt(total);
    };
    const renumber = () => body.querySelectorAll('[data-ml-row]').forEach((row, i) => row.querySelectorAll('[name]').forEach(input => input.name = input.name.replace(/lines\[\d+\]/, 'lines[' + i + ']')));
    form.querySelector('[data-ml-add]').addEventListener('click', () => {
        const row = body.querySelector('[data-ml-row]').cloneNode(true);
        row.querySelectorAll('input').forEach(i => i.value = i.matches('[data-q],[data-f]') ? '1' : '');
        row.querySelectorAll('select').forEach(s => s.selectedIndex = 0);
        body.appendChild(row); renumber(); calc(); row.querySelector('input').focus();
    });
    body.addEventListener('click', e => {
        const btn = e.target.closest('[data-ml-remove]');
        if (!btn) return;
        if (body.querySelectorAll('[data-ml-row]').length > 1) { btn.closest('[data-ml-row]').remove(); renumber(); calc(); }
    });
    form.querySelector('select[name="activity_id"]')?.addEventListener('change', e => {
        const cur = e.target.selectedOptions[0]?.dataset.currency;
        if (cur) form.querySelector('[data-ml-currency]').value = cur;
    });
    form.addEventListener('input', calc); calc();
});
@if(old('_ml'))
document.addEventListener('DOMContentLoaded', () => document.querySelector('[data-modal-open="{{ old('_ml') }}"]')?.click());
@endif
document.querySelectorAll('[data-line-form]').forEach(form => {
    const calc = () => { const v = [...form.querySelectorAll('[data-calc]')].map(i => parseFloat(i.value) || 0); form.querySelector('[data-calc-total]').textContent = (v[0] * v[1] * v[2]).toLocaleString(undefined, {maximumFractionDigits: 2}); };
    form.addEventListener('input', calc); calc();
});
</script>
@endif
@endsection
