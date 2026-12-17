@extends('layouts.admin')
@section('title', $register['label'].' | Administration')
@section('content')
@include('admin.administration._nav')
@php
    $here = fn (array $q = []) => route('admin.administration.registers.index', [$key] + array_filter(['area' => request('area')]) + $q);
    // The short details that fit in the list; the rest are on the entry's page.
    $brief = collect($register['fields'])->reject(fn ($f) => $f[1] === 'textarea')->take(3);
    $columns = 3 + (int) isset($register['date']) + (int) isset($register['due']) + (int) isset($register['amount']) + (int) isset($register['person']);
@endphp
<div class="admin-page-header"><div><span class="admin-eyebrow">Administration</span><h1>{{ $register['label'] }}</h1><p>{{ $register['hint'] }}</p></div>
    <div class="admin-page-actions"><x-export-buttons />@if($manages)<button type="button" class="btn btn-primary" data-modal-open="entry-new"><i class="fas fa-plus" aria-hidden="true"></i> {{ $register['new'] }}</button>@endif</div></div>
<div class="admin-stats-grid compact">
    <x-stat-card label="All entries" :value="$stats['total']" icon="fa-list" :href="$here()" />
    @if($register['done'])<x-stat-card label="Open or active" :value="$stats['open']" icon="fa-circle-half-stroke" :href="$here(['status' => 'attention'])" />@endif
    @if($stats['overdue'] !== null)
    <x-stat-card label="Overdue" :value="$stats['overdue']" icon="fa-triangle-exclamation" :href="$here(['status' => 'overdue'])" :tone="$stats['overdue'] ? 'danger' : 'success'" />
    <x-stat-card :label="$register['due'].': next 30 days'" :value="$stats['soon']" icon="fa-calendar-day" data-no-link />
    @endif
</div>
<div class="admin-panel">
<form method="GET" class="admin-toolbar" role="search" data-auto-filter>
    @if(request('area'))<input type="hidden" name="area" value="{{ request('area') }}">@endif
    <div class="search-box"><i class="fas fa-magnifying-glass" aria-hidden="true"></i><input name="search" value="{{ request('search') }}" placeholder="Search..." aria-label="Search {{ lcfirst($register['label']) }}"></div>
    <select name="status" aria-label="Status"><option value="">All statuses</option>@if($register['done'])<option value="attention" @selected($status === 'attention')>All open or active</option>@endif @isset($register['due'])<option value="overdue" @selected($status === 'overdue')>Overdue</option>@endisset @foreach($register['statuses'] as $s)<option @selected($status === $s)>{{ $s }}</option>@endforeach</select>
    @isset($register['categories'])<select name="category" aria-label="{{ $register['categories'][0] }}"><option value="">{{ $register['categories'][0] }}: all</option>@foreach($register['categories'][1] as $c)<option @selected(request('category') === $c)>{{ $c }}</option>@endforeach</select>@endisset
    @if(! empty($register['building']) && $buildings->isNotEmpty())<select name="building" aria-label="Building"><option value="">All buildings</option>@foreach($buildings as $b)<option value="{{ $b->id }}" @selected((int) request('building') === $b->id)>{{ $b->title }}</option>@endforeach</select>@endif
    <select name="branch" aria-label="Branch"><option value="">All branches</option>@foreach($branches as $b)<option value="{{ $b->id }}" @selected((int) request('branch') === $b->id)>{{ $b->name }}</option>@endforeach</select>
    @if(! empty($register['today']))<input type="date" name="from" value="{{ request('from') }}" aria-label="From date"><input type="date" name="to" value="{{ request('to') }}" aria-label="To date">@endif
    <button class="btn btn-primary btn-sm">Apply</button><a href="{{ $here() }}" class="btn btn-outline btn-sm">Reset</a>
</form>
<div class="admin-table-wrap"><table class="admin-table">
<thead><tr><th>{{ $register['title'] }}</th><th>Status</th><th>Information</th>@isset($register['date'])<th>{{ $register['date'] }}</th>@endisset @isset($register['due'])<th>{{ $register['due'] }}</th>@endisset @isset($register['person'])<th>{{ $register['person'] }}</th>@endisset @isset($register['amount'])<th>{{ $register['amount'] }}</th>@endisset</tr></thead>
<tbody>
@forelse($entries as $e)
<tr>
    <td><a href="{{ route('admin.administration.registers.show', $e) }}"><strong>{{ $e->title }}</strong></a><small class="admin-cell-hint">{{ collect([$e->category, $e->building?->title, $e->branch?->name])->filter()->join(' · ') }}</small></td>
    <td>@include('admin.administration._status')
        @if($manages && $e->step())<form method="POST" action="{{ route('admin.administration.registers.step', $e) }}" style="margin-top:6px">@csrf<input type="hidden" name="from" value="{{ $e->status }}"><button class="btn btn-outline btn-sm" aria-label="{{ $e->step()[0] }}: {{ $e->title }}">{{ $e->step()[0] }}</button></form>@endif</td>
    <td>@foreach($brief as $field => $f)@if(filled($e->data[$field] ?? null))<div><small class="admin-cell-hint" style="display:inline">{{ $f[0] }}:</small> {{ $f[1] === 'number' ? \App\Models\StockItem::quantity($e->data[$field]) : (in_array($f[1], ['date', 'datetime'], true) ? \Illuminate\Support\Carbon::parse($e->data[$field])->format($f[1] === 'date' ? 'd M Y' : 'd M Y, H:i') : Str::limit($e->data[$field], 60)) }}</div>@endif @endforeach</td>
    @isset($register['date'])<td style="white-space:nowrap">{{ $e->entry_date?->format('d M Y') ?? '-' }}</td>@endisset
    @isset($register['due'])<td style="white-space:nowrap">{{ $e->due_date?->format('d M Y') ?? '-' }}</td>@endisset
    @isset($register['person'])<td>{{ $e->responsible?->name ?? '-' }}</td>@endisset
    @isset($register['amount'])<td style="white-space:nowrap">{{ $e->amount === null ? '-' : number_format((float) $e->amount) }}</td>@endisset
</tr>
@empty
<tr><td colspan="{{ $columns }}"><div class="admin-empty">{{ $stats['total'] ? 'Nothing matches.' : 'Nothing recorded yet.' }}</div></td></tr>
@endforelse
</tbody></table></div>
<div class="admin-pagination">{{ $entries->links() }}</div>
</div>
@if($manages)@include('admin.administration._form')@endif
@endsection
