@extends('layouts.admin')
@section('title','Stock | ElevateHer360 Administration')
@section('content')
@include('admin.assets._nav')
@php use App\Models\StockItem; @endphp
<div class="admin-page-header"><div><span class="admin-eyebrow">Assets and stores</span><h1>Stock</h1><p>What each store holds. Balances come from the recorded movements.</p></div>
    <div class="admin-page-actions"><x-export-buttons />@if($manages)<button type="button" class="btn btn-primary" data-modal-open="stock-new"><i class="fas fa-plus" aria-hidden="true"></i> Add item</button>@endif</div></div>
<div class="admin-stats-grid compact">
    <x-stat-card label="Items in use" :value="$stats['items']" icon="fa-boxes-stacked" :href="route('admin.stock.index')" />
    <x-stat-card label="Low or out of stock" :value="$stats['low']" icon="fa-triangle-exclamation" :href="route('admin.stock.index', ['level' => 'low'])" :tone="$stats['low'] ? 'danger' : 'success'" />
    <x-stat-card label="Items issued this month" :value="$stats['issued']" icon="fa-arrow-up-from-bracket" :href="route('admin.stock.movements', ['type' => 'issued', 'from' => now()->startOfMonth()->toDateString()])" />
</div>
<div class="admin-panel">
<form method="GET" class="admin-toolbar" role="search" data-auto-filter>
    <div class="search-box"><i class="fas fa-magnifying-glass" aria-hidden="true"></i><input name="search" value="{{ request('search') }}" placeholder="Search item or code..." aria-label="Search stock"></div>
    <select name="category" aria-label="Category"><option value="">All categories</option>@foreach(StockItem::CATEGORIES as $c)<option @selected(request('category') === $c)>{{ $c }}</option>@endforeach</select>
    <select name="branch" aria-label="Store"><option value="">All stores</option><option value="main" @selected($branch === 'main')>Main store</option>@foreach($branches as $b)<option value="{{ $b->id }}" @selected($branch === (string) $b->id)>{{ $b->name }}</option>@endforeach</select>
    <select name="level" aria-label="Level"><option value="">All levels</option><option value="low" @selected($level === 'low')>Low or out of stock</option><option value="retired" @selected($level === 'retired')>Retired items</option></select>
    <button class="btn btn-primary btn-sm">Apply</button><a href="{{ route('admin.stock.index') }}" class="btn btn-outline btn-sm">Reset</a>
</form>
<div class="admin-table-wrap"><table class="admin-table">
<thead><tr><th>Item</th><th>Category</th>@if($branch !== '')<th>In this store</th>@endif<th>All stores</th><th>Reorder at</th><th>Level</th></tr></thead>
<tbody>
@forelse($items as $i)
@php $low = $i->isLow((float) $i->balance); $out = (float) $i->balance <= 0; @endphp
<tr>
    <td><a href="{{ route('admin.stock.show', $i) }}"><strong>{{ $i->name }}</strong></a><small class="admin-cell-hint">{{ $i->code }}</small></td>
    <td>{{ $i->category }}</td>
    @if($branch !== '')<td><strong>{{ StockItem::quantity($i->store_balance) }}</strong> {{ $i->unit }}</td>@endif
    <td><strong>{{ StockItem::quantity($i->balance) }}</strong> {{ $i->unit }}</td>
    <td>{{ (float) $i->reorder_level > 0 ? StockItem::quantity($i->reorder_level) : 'Not set' }}</td>
    <td><span class="status-chip" style="{{ $out || $low ? 'background:#fee4e2;color:#b42318' : 'background:#dcfae6;color:#05603a' }}">{{ $out ? 'Out of stock' : ($low ? 'Low' : 'In stock') }}</span></td>
</tr>
@empty
<tr><td colspan="6"><div class="admin-empty">{{ $stats['items'] ? 'No items match.' : 'No stock items yet.' }}</div></td></tr>
@endforelse
</tbody></table></div>
<div class="admin-pagination">{{ $items->links() }}</div>
</div>
@if($manages)@include('admin.assets.stock._item')@endif
@endsection
