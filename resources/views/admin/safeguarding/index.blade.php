@extends('layouts.admin')
@section('title','Safeguarding cases | ElevateHer360 Administration')
@section('content')
@php $SG = \App\Models\SafeguardingCase::class; @endphp
@include('admin.safeguarding._nav')
<div class="admin-page-header"><div><span class="admin-eyebrow">Safeguarding</span><h1>Cases</h1><p>Every concern reported, most serious first. What was reported is encrypted, so search by reference.</p></div></div>
<div class="admin-panel">
<form method="GET" class="admin-toolbar" role="search" data-auto-filter>
    <div class="search-box"><i class="fas fa-magnifying-glass" aria-hidden="true"></i><input name="search" value="{{ request('search') }}" placeholder="Reference, e.g. SG-2026-0001" aria-label="Search by reference"></div>
    <select name="status" aria-label="Status">@foreach(['open' => 'All open', 'due' => 'Review due', 'all' => 'All cases'] + $SG::STATUSES as $key => $label)<option value="{{ $key }}" @selected($status === $key)>{{ $label }}</option>@endforeach</select>
    <select name="risk" aria-label="Urgency"><option value="">Any urgency</option>@foreach($SG::RISKS as $r)<option @selected(request('risk') === $r)>{{ $r }}</option>@endforeach</select>
    <select name="category" aria-label="Kind"><option value="">Any kind</option>@foreach($SG::CATEGORIES as $c)<option @selected(request('category') === $c)>{{ $c }}</option>@endforeach</select>
    <button class="btn btn-primary btn-sm">Apply</button><a href="{{ route('admin.safeguarding.cases.index') }}" class="btn btn-outline btn-sm">Reset</a>
</form>
<div class="admin-table-wrap"><table class="admin-table"><thead><tr><th>Reference</th><th>Kind</th><th>Concerns</th><th>Urgency</th><th>Status</th><th>Handler</th><th>Next review</th></tr></thead><tbody>
@forelse($cases as $c)
<tr><td><a href="{{ route('admin.safeguarding.cases.show', $c) }}"><strong>{{ $c->reference }}</strong></a><small class="admin-cell-hint">Reported {{ $c->created_at->format('d M Y') }}</small></td><td>{{ $c->category }}</td><td>{{ $c->about }}</td>
<td><span class="status-chip" style="{{ $SG::riskStyle($c->risk_level) }}">{{ $c->risk_level }}</span></td><td><span class="status-chip" style="{{ $SG::statusStyle($c->status) }}">{{ $c->statusLabel() }}</span></td><td>{{ $c->handler?->name ?? 'Not assigned' }}</td>
<td style="white-space:nowrap;{{ $c->isOpen() && $c->next_review_date && $c->next_review_date->lte(today()) ? 'color:#b42318;font-weight:600' : '' }}">{{ $c->next_review_date?->format('d M Y') ?? '-' }}</td></tr>
@empty<tr><td colspan="7"><div class="admin-empty">No cases to show.</div></td></tr>@endforelse
</tbody></table></div>
<div class="admin-pagination">{{ $cases->links() }}</div>
</div>
@endsection
