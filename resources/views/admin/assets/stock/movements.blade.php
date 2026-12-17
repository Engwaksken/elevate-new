@extends('layouts.admin')
@section('title','Stock movements | ElevateHer360 Administration')
@section('content')
@include('admin.assets._nav')
@php use App\Models\StockItem; use App\Models\StockMovement; @endphp
<div class="admin-page-header"><div><span class="admin-eyebrow">Assets and stores</span><h1>Stock movements</h1><p>Everything received, issued, returned, transferred or corrected. To record one, open the item in Stock.</p></div><div class="admin-page-actions"><x-export-buttons /></div></div>
<div class="admin-panel">
<form method="GET" class="admin-toolbar" role="search" data-auto-filter>
    <div class="search-box"><i class="fas fa-magnifying-glass" aria-hidden="true"></i><input name="search" value="{{ request('search') }}" placeholder="Search item, person, reference or note..." aria-label="Search movements"></div>
    <select name="type" aria-label="Movement"><option value="">All movements</option>@foreach(StockMovement::TYPES as $key => $label)<option value="{{ $key }}" @selected(request('type') === $key)>{{ $label }}</option>@endforeach</select>
    <select name="branch" aria-label="Store"><option value="">All stores</option><option value="main" @selected($branch === 'main')>Main store</option>@foreach($branches as $b)<option value="{{ $b->id }}" @selected($branch === (string) $b->id)>{{ $b->name }}</option>@endforeach</select>
    <input type="date" name="from" value="{{ request('from') }}" aria-label="From date"><input type="date" name="to" value="{{ request('to') }}" aria-label="To date">
    <button class="btn btn-primary btn-sm">Apply</button><a href="{{ route('admin.stock.movements') }}" class="btn btn-outline btn-sm">Reset</a>
</form>
<div class="admin-table-wrap"><table class="admin-table">
<thead><tr><th>Date</th><th>Item</th><th>Movement</th><th>Quantity</th><th>Store</th><th>Information</th><th>Recorded by</th></tr></thead>
<tbody>
@forelse($movements as $m)
<tr>
    <td style="white-space:nowrap">{{ $m->moved_on->format('d M Y') }}</td>
    <td><a href="{{ route('admin.stock.show', $m->stock_item_id) }}"><strong>{{ $m->item?->name }}</strong></a><small class="admin-cell-hint">{{ $m->item?->code }}</small></td>
    <td>{{ StockMovement::TYPES[$m->type] ?? $m->type }}</td>
    <td><strong style="color:{{ $m->quantity < 0 ? '#b42318' : '#05603a' }}">{{ $m->quantity > 0 ? '+' : '' }}{{ StockItem::quantity($m->quantity) }}</strong> {{ $m->item?->unit }}</td>
    <td>{{ $m->branch?->name ?? 'Main store' }}</td>
    <td>@include('admin.assets.stock._details')</td>
    <td>{{ $m->creator?->name ?? '-' }}</td>
</tr>
@empty<tr><td colspan="7"><div class="admin-empty">No movements match.</div></td></tr>
@endforelse
</tbody></table></div>
<div class="admin-pagination">{{ $movements->links() }}</div>
</div>
@endsection
