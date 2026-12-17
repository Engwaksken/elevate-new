@extends('layouts.admin')
@section('title','Maintenance history | ElevateHer360 Administration')
@section('content')
@include('admin.administration._nav', ['section' => 'maintenance'])
@php
    $money = fn ($totals) => collect($totals)->filter()->map(fn ($sum, $currency) => $currency.' '.number_format($sum))->join(', ') ?: '-';
    $view = fn (array $q) => route('admin.administration.maintenance', array_filter($q + ['year' => $year, 'source' => $source]));
@endphp
<div class="admin-page-header"><div><span class="admin-eyebrow">Administration</span><h1>{{ $spending ? 'Maintenance expenditure' : 'Maintenance history' }}</h1><p>Finished work on equipment and buildings, from asset repairs, maintenance requests, servicing and building repairs.</p></div>
    <div class="admin-page-actions"><x-export-buttons /><a class="btn btn-outline" href="{{ $view(['view' => $spending ? null : 'spending']) }}">{{ $spending ? 'Show history' : 'Show expenditure' }}</a></div></div>
<div class="admin-stats-grid compact">
    <x-stat-card :label="'Jobs finished in '.$year" :value="$jobs->total()" icon="fa-screwdriver-wrench" data-no-link />
    @forelse($totals->filter() as $currency => $sum)<x-stat-card :label="'Spent ('.$currency.')'" :value="\App\Support\FinanceAccess::compact($sum)" :title="$currency.' '.number_format($sum, 2)" icon="fa-coins" data-no-link />
    @empty<x-stat-card label="Spent" value="-" hint="No costs recorded" icon="fa-coins" data-no-link />@endforelse
    <x-stat-card label="Jobs with no cost recorded" :value="$unpriced" icon="fa-circle-question" data-no-link />
</div>
<div class="admin-panel">
<form method="GET" class="admin-toolbar" data-auto-filter>
    @if($spending)<input type="hidden" name="view" value="spending">@endif
    <select name="year" aria-label="Year">@foreach(range(now()->year, 2024) as $y)<option @selected($year === $y)>{{ $y }}</option>@endforeach</select>
    <select name="source" aria-label="Source"><option value="">All sources</option>@foreach($sources as $s)<option @selected($source === $s)>{{ $s }}</option>@endforeach</select>
    <button class="btn btn-primary btn-sm">Apply</button>
</form>
@if($spending)
<div class="od-split" style="margin:0">
    <div class="admin-table-wrap"><table class="admin-table" style="min-width:0"><thead><tr><th>Month</th><th>Jobs</th><th>Spent</th></tr></thead><tbody>
        @forelse($months as $month => $m)<tr><td>{{ \Illuminate\Support\Carbon::create($year, $month)->format('F') }}</td><td>{{ $m['jobs'] }}</td><td>{{ $money($m['totals']) }}</td></tr>@empty<tr><td colspan="3"><div class="admin-empty">Nothing finished in {{ $year }}.</div></td></tr>@endforelse</tbody></table></div>
    <div class="admin-table-wrap"><table class="admin-table" style="min-width:0"><thead><tr><th>Source</th><th>Jobs</th><th>Spent</th></tr></thead><tbody>
        @forelse($bySource as $name => $m)<tr><td>{{ $name }}</td><td>{{ $m['jobs'] }}</td><td>{{ $money($m['totals']) }}</td></tr>@empty<tr><td colspan="3"><div class="admin-empty">Nothing finished in {{ $year }}.</div></td></tr>@endforelse</tbody></table></div>
</div>
@else
<div class="admin-table-wrap"><table class="admin-table"><thead><tr><th>Date</th><th>Item</th><th>Work</th><th>Done by</th><th>Cost</th></tr></thead><tbody>
    @forelse($jobs as $j)<tr><td style="white-space:nowrap">{{ $j->date->format('d M Y') }}</td><td>@if($j->url)<a href="{{ $j->url }}"><strong>{{ $j->title }}</strong></a>@else<strong>{{ $j->title }}</strong>@endif<small class="admin-cell-hint">{{ $j->source }}</small></td><td>{{ Str::limit($j->work, 100) ?: '-' }}</td><td>{{ $j->provider ?: '-' }}</td><td style="white-space:nowrap">{{ $j->cost === null ? '-' : $j->currency.' '.number_format((float) $j->cost) }}</td></tr>
    @empty<tr><td colspan="5"><div class="admin-empty">Nothing finished in {{ $year }}.</div></td></tr>@endforelse</tbody></table></div>
<div class="admin-pagination">{{ $jobs->links() }}</div>
@endif
</div>
@include('admin.operations._style')
@endsection
