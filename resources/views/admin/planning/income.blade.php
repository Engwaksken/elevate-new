@extends('layouts.admin')
@section('title','Income | ElevateHer360')
@section('content')
@php use App\Models\IncomeRecord; $link = fn ($s) => route('admin.planning.income.index', ['year' => $year, 'status' => $s]); $n = fn ($v) => number_format((float) $v); @endphp
<div class="admin-page-header"><div><span class="admin-eyebrow">Planning &amp; Performance</span><h1>Income {{ $year }}</h1><p>Money expected and money received. Finance keeps this register.</p></div>
<div class="admin-page-actions"><x-export-buttons />@if($manages)<button type="button" class="btn btn-outline" data-modal-open="incomeTarget">Set target</button>@endif @if($records)<button type="button" class="btn btn-primary" data-modal-open="incomeNew"><i class="fas fa-plus" aria-hidden="true"></i> Add expected income</button>@endif</div></div>
@include('admin.planning._nav')
<div class="admin-stats-grid"><x-stat-card label="Payments received" :value="$figures['received']" icon="fa-circle-check" :href="$link('received')" /><x-stat-card label="Payments expected" :value="$figures['expected']" icon="fa-calendar-day" :href="$link('expected')" /><x-stat-card label="Overdue" :value="$figures['overdue']" icon="fa-triangle-exclamation" :tone="$figures['overdue'] ? 'danger' : 'success'" :href="$link('overdue')" /><x-stat-card label="Awards without payment dates" :value="$figures['unscheduled']" icon="fa-calendar-plus" :tone="$figures['unscheduled'] ? 'warning' : 'success'" :href="route('admin.planning.funding.index', ['stage' => 'unscheduled'])" /></div>
@if($totals->isNotEmpty())<div class="admin-panel"><div class="admin-panel-head"><div><h2>Against the target</h2><p>Currencies are not added together.</p></div></div>
<div class="admin-table-wrap"><table class="admin-table"><thead><tr><th>Currency</th><th>Target</th><th>Received</th><th>Still expected</th><th>Received against target</th></tr></thead><tbody>@foreach($totals as $currency => $t)@php $share = $t['target'] ? round($t['received'] / $t['target'] * 100, 1) : null; @endphp<tr><td><strong>{{ $currency }}</strong></td><td>{{ $t['target'] === null ? 'Not set' : $n($t['target']) }}</td><td>{{ $n($t['received']) }}</td><td>{{ $n($t['expected']) }}</td><td>@if($share === null)-@else{{ $share }}%<span class="pl-bar"><span style="width:{{ min(100, $share) }}%"></span></span>@endif</td></tr>@endforeach</tbody></table></div></div>@endif
<div class="admin-panel">
<form method="GET" class="admin-toolbar" role="search" data-auto-filter>
    <div class="search-box"><i class="fas fa-magnifying-glass" aria-hidden="true"></i><input name="search" value="{{ request('search') }}" placeholder="Search funder, description or receipt..." aria-label="Search income"></div>
    <select name="year" aria-label="Year">@foreach($years as $y)<option value="{{ $y }}" @selected($y === $year)>{{ $y }}</option>@endforeach</select>
    <select name="status" aria-label="Status"><option value="all">All</option><option value="overdue" @selected($status === 'overdue')>Overdue, any year</option>@foreach(IncomeRecord::STATUSES as $key => $label)<option value="{{ $key }}" @selected($status === $key)>{{ $label }}</option>@endforeach</select>
    <button class="btn btn-primary btn-sm">Apply</button><a href="{{ route('admin.planning.income.index') }}" class="btn btn-outline btn-sm">Reset</a>
</form>
<div class="admin-table-wrap"><table class="admin-table"><thead><tr><th>Funder or payer</th><th>Category</th><th>Expected</th><th>Received</th><th>Status</th>@if($records)<th class="table-actions">Actions</th>@endif</tr></thead><tbody>
@forelse($income as $i)<tr>
<td><strong>{{ $i->funder }}</strong>@if($i->description)<small class="admin-cell-hint">{{ $i->description }}</small>@endif @if($i->opportunity)<small class="admin-cell-hint">Award: {{ $i->opportunity->title }}</small>@endif</td>
<td>{{ $i->category }}<small class="admin-cell-hint">{{ $i->restricted ? 'Restricted' : 'Unrestricted' }}</small></td>
<td style="white-space:nowrap">{{ $i->currency }} {{ $n($i->amount) }}<small class="admin-cell-hint {{ $i->isOverdue() ? 'pl-late' : '' }}">{{ $i->expected_on->format('d M Y') }}</small></td>
<td style="white-space:nowrap">@if($i->status === 'received'){{ $i->currency }} {{ $n($i->received_amount) }}<small class="admin-cell-hint">{{ $i->received_on->format('d M Y') }}{{ $i->receipt_reference ? ' · '.$i->receipt_reference : '' }}</small>@else-@endif</td>
<td>{{ $i->isOverdue() ? 'Overdue' : IncomeRecord::STATUSES[$i->status] }}</td>
@if($records)<td class="table-actions"><div class="action-group">
@if($i->status === 'expected')<button class="btn-icon" type="button" data-modal-open="receive{{ $i->id }}" aria-label="Record {{ $i->funder }} payment as received" title="Record as received"><i class="fas fa-check" aria-hidden="true"></i></button><button class="btn-icon" type="button" data-modal-open="income{{ $i->id }}" aria-label="Edit {{ $i->funder }} payment" title="Edit"><i class="fas fa-pen" aria-hidden="true"></i></button>
<form method="POST" action="{{ route('admin.planning.income.step', $i) }}" data-delete-form data-confirm="Cancel this expected income? It stays on record but no longer counts.">@csrf<input type="hidden" name="step" value="cancel"><button class="btn-icon danger" aria-label="Cancel {{ $i->funder }} payment" title="Cancel"><i class="fas fa-ban" aria-hidden="true"></i></button></form>
@else<form method="POST" action="{{ route('admin.planning.income.step', $i) }}" data-delete-form data-confirm="Set this back to expected? The receipt details are removed.">@csrf<input type="hidden" name="step" value="reopen"><button class="btn-icon" aria-label="Set {{ $i->funder }} payment back to expected" title="Set back to expected"><i class="fas fa-rotate-left" aria-hidden="true"></i></button></form>@endif
</div></td>@endif</tr>
@empty<tr><td colspan="{{ $records ? 6 : 5 }}"><div class="admin-empty">No income recorded here yet.</div></td></tr>@endforelse
</tbody></table></div>
<div class="admin-pagination">{{ $income->links() }}</div></div>
@if($records)
<datalist id="funder-names">@foreach($funders as $f)<option value="{{ $f }}">@endforeach</datalist>
@include('admin.planning._income-modal', ['i' => null])
@foreach($income as $row)@if($row->status === 'expected')@include('admin.planning._income-modal', ['i' => $row])@endif @endforeach
<script>
document.querySelectorAll('[data-income-award]').forEach((select) => {
    const show = () => select.closest('.modal-grid').querySelectorAll('[data-income-payer]').forEach((field) => {
        field.hidden = select.value !== '';
        field.querySelectorAll('input, select').forEach((input) => { input.disabled = select.value !== ''; });
    });
    select.addEventListener('change', show);
    show();
});
</script>
@endif
@if($manages)
@php $again = old('_modal') === 'incomeTarget' && $errors->any(); @endphp
<div class="eh-modal" id="incomeTarget" aria-hidden="true" role="dialog" aria-modal="true" aria-labelledby="incomeTarget-h" @if($again) data-modal-autoopen @endif><div class="eh-modal-dialog">
<div class="eh-modal-header"><div><h2 id="incomeTarget-h">Income target</h2><p>Saving again for the same year and currency replaces the target.</p></div><button type="button" class="eh-modal-close" data-modal-close aria-label="Close"><i class="fas fa-xmark" aria-hidden="true"></i></button></div>
<form method="POST" action="{{ route('admin.planning.income.target') }}">@csrf<input type="hidden" name="_modal" value="incomeTarget"><div class="eh-modal-body">@if($again)<div class="icm-notice" role="alert"><span>{{ $errors->first() }}</span></div>@endif
<div class="modal-grid"><div class="form-group"><label for="it-y">Year *</label><input id="it-y" type="number" name="year" value="{{ $again ? old('year') : $year }}" min="2020" max="{{ now()->year + 10 }}" required></div>
<div class="form-group"><label for="it-c">Currency *</label><select id="it-c" name="currency">@foreach(\App\Models\FundingOpportunity::CURRENCIES as $c)<option @selected($again && old('currency') === $c)>{{ $c }}</option>@endforeach</select></div>
<div class="form-group full"><label for="it-a">Amount to bring in *</label><input id="it-a" type="number" name="amount" value="{{ $again ? old('amount') : '' }}" min="0" step="0.01" required></div></div></div>
<div class="eh-modal-footer"><button type="button" class="btn btn-outline" data-modal-close>Cancel</button><button class="btn btn-primary">Save target</button></div></form></div></div>
@endif
@endsection
