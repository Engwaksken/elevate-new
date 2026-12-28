@extends('layouts.admin')
@section('title','Fundraising | ElevateHer360')
@section('content')
@php use App\Models\FundingOpportunity; $link = fn ($s) => route('admin.planning.funding.index', ['stage' => $s]); $me = auth()->user(); @endphp
<div class="admin-page-header"><div><span class="admin-eyebrow">Planning &amp; Performance</span><h1>Fundraising</h1><p>Requests for funding, from first contact to the funder's decision.</p></div>
<div class="admin-page-actions"><x-export-buttons />@if($manages)<button type="button" class="btn btn-primary" data-modal-open="fundNew"><i class="fas fa-plus" aria-hidden="true"></i> Add opportunity</button>@endif</div></div>
@include('admin.planning._nav')
@error('opportunity')<div class="alert alert-danger" role="alert">{{ $message }}</div>@enderror
<div class="admin-stats-grid"><x-stat-card label="Open opportunities" :value="$figures['open']" icon="fa-seedling" :href="$link('open')" /><x-stat-card label="Deadline within 14 days" :value="$figures['due']" icon="fa-hourglass-half" :tone="$figures['due'] ? 'warning' : 'success'" :href="$link('due')" /><x-stat-card label="Won this year" :value="$figures['won']" icon="fa-trophy" :href="$link('won')" /><x-stat-card label="Won, no payment dates yet" :value="$figures['unscheduled']" icon="fa-calendar-plus" :tone="$figures['unscheduled'] ? 'warning' : 'success'" :href="$link('unscheduled')" /></div>
@if($pipeline->isNotEmpty())<div class="admin-panel"><div class="admin-panel-head"><div><h2>Open pipeline</h2><p>Likely = amount asked x likelihood. Currencies are not added together.</p></div></div>
<div class="admin-table-wrap"><table class="admin-table"><thead><tr><th>Currency</th><th>Opportunities</th><th>Amount asked</th><th>Likely</th></tr></thead><tbody>@foreach($pipeline as $currency => $p)<tr><td><strong>{{ $currency }}</strong></td><td>{{ $p['count'] }}</td><td>{{ number_format($p['total']) }}</td><td>{{ number_format($p['likely']) }}</td></tr>@endforeach</tbody></table></div></div>@endif
<div class="admin-panel">
<form method="GET" class="admin-toolbar" role="search" data-auto-filter>
    <div class="search-box"><i class="fas fa-magnifying-glass" aria-hidden="true"></i><input name="search" value="{{ request('search') }}" placeholder="Search opportunity or funder..." aria-label="Search opportunities"></div>
    <select name="stage" aria-label="Stage"><option value="open">All open</option><option value="due" @selected($stage === 'due')>Deadline within 14 days</option>@foreach(FundingOpportunity::STAGES as $key => $label)<option value="{{ $key }}" @selected($stage === $key)>{{ $label }}</option>@endforeach<option value="unscheduled" @selected($stage === 'unscheduled')>Won, no payment dates yet</option><option value="all" @selected($stage === 'all')>All</option></select>
    <select name="type" aria-label="Type"><option value="">All types</option>@foreach(FundingOpportunity::TYPES as $t)<option @selected(request('type') === $t)>{{ $t }}</option>@endforeach</select>
    <button class="btn btn-primary btn-sm">Apply</button><a href="{{ route('admin.planning.funding.index') }}" class="btn btn-outline btn-sm">Reset</a>
</form>
<div class="admin-table-wrap"><table class="admin-table"><thead><tr><th>Opportunity</th><th>Stage</th><th>Amount</th><th>Likelihood</th><th>Deadline</th><th>Owner</th><th>Next step</th><th class="table-actions">Actions</th></tr></thead><tbody>
@forelse($opportunities as $o)<tr>
<td><strong>{{ $o->title }}</strong><small class="admin-cell-hint">{{ $o->funder }} · {{ $o->type }}</small>@if($o->objective)<small class="admin-cell-hint">Serves: {{ Str::limit($o->objective->label(), 70) }}</small>@endif</td>
<td>{{ FundingOpportunity::STAGES[$o->stage] }}@if($o->closed_on)<small class="admin-cell-hint">{{ $o->closed_on->format('d M Y') }}</small>@endif</td>
<td style="white-space:nowrap">{{ $o->currency }} {{ number_format((float) $o->amount) }}@if($o->stage === 'won')<small class="admin-cell-hint">Awarded {{ number_format((float) $o->awarded_amount) }}</small><small class="admin-cell-hint">Received {{ number_format((float) $o->income->sum('received_amount')) }}</small>@endif</td>
<td>{{ $o->isOpen() && $o->likelihood !== null ? $o->likelihood.'%' : '-' }}</td>
<td class="{{ $o->isLate() ? 'pl-late' : '' }}" style="white-space:nowrap">{{ $o->deadline?->format('d M Y') ?? '-' }}</td>
<td>{{ $o->owner?->name ?? 'Not assigned' }}</td>
<td>{{ Str::limit($o->next_step, 90) ?: '-' }}</td>
<td class="table-actions"><div class="action-group">@if($o->canEdit($me))<button class="btn-icon" type="button" data-modal-open="fund{{ $o->id }}" aria-label="Edit {{ $o->title }}" title="Edit"><i class="fas fa-pen" aria-hidden="true"></i></button>@endif
@if($manages && $o->income->isEmpty())<form method="POST" action="{{ route('admin.planning.funding.destroy', $o) }}" data-delete-form data-confirm="Delete this opportunity? To keep its history, set its stage to Not pursued instead.">@csrf @method('DELETE')<button class="btn-icon danger" aria-label="Delete {{ $o->title }}" title="Delete"><i class="fas fa-trash" aria-hidden="true"></i></button></form>@endif</div></td></tr>
@empty<tr><td colspan="8"><div class="admin-empty">No opportunities match.</div></td></tr>@endforelse
</tbody></table></div>
<div class="admin-pagination">{{ $opportunities->links() }}</div></div>
<datalist id="funder-names">@foreach($funders as $f)<option value="{{ $f }}">@endforeach</datalist>
@if($manages)@include('admin.planning._funding-modal', ['o' => null])@endif
@foreach($opportunities as $row)@if($row->canEdit($me))@include('admin.planning._funding-modal', ['o' => $row])@endif @endforeach
<script>
document.querySelectorAll('[data-fund-stage]').forEach((select) => {
    const show = () => select.closest('.modal-grid').querySelectorAll('[data-fund-when]').forEach((field) => {
        const on = field.dataset.fundWhen.split(' ').includes(select.value);
        field.hidden = ! on;
        field.querySelectorAll('input').forEach((input) => { input.required = on; });
    });
    select.addEventListener('change', show);
    show();
});
</script>
@endsection
