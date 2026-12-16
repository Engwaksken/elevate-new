@extends('layouts.admin')
@section('title','Procurement dashboard | ElevateHer360 Administration')
@section('content')
@php
    $deliveryLabels = \App\Models\PurchaseOrder::DELIVERY_LABELS;
    $paymentLabels = \App\Models\PurchaseOrder::PAYMENT_LABELS;
    $money = fn (array $totals) => collect($totals)->map(fn ($n, $c) => $c.' '.\App\Support\FinanceAccess::compact($n))->implode(' · ');
    $exact = fn (array $totals) => collect($totals)->map(fn ($n, $c) => $c.' '.number_format($n, 2))->implode(' · ');
    $chips = ['delivered' => 'approved', 'partial' => 'submitted', 'overdue' => 'rejected', 'awaiting' => 'pending', 'cancelled' => 'inactive', 'paid' => 'approved', 'part_paid' => 'submitted', 'approved' => 'submitted', 'requested' => 'pending', 'none' => 'draft'];
    $opensNotes = auth()->user()->hasAnyPermission(['concept_notes.approve', 'finance.view', 'finance.manage', 'finance.approve']);
    $orderLink = fn (array $query) => route('admin.procurement.dashboard', ['year' => $year] + $query).'#orders';
@endphp
<style>
.pd-split{display:grid;grid-template-columns:repeat(auto-fit,minmax(280px,1fr));gap:18px;margin-bottom:18px}
.pd-split ul{list-style:none;margin:0;padding:0}
.pd-split li a{display:flex;justify-content:space-between;gap:12px;padding:9px 2px;border-bottom:1px solid var(--ad-border,#e4e7ec);color:inherit;text-decoration:none}
.pd-split li a:hover{text-decoration:underline}
.pd{margin-bottom:18px}
.pd .num{text-align:right;white-space:nowrap}
</style>
<div class="admin-page-header">
    <div><span class="admin-eyebrow">Procurement</span><h1>Procurement dashboard</h1><p>Approved concept notes, and purchase orders with their delivery and payment, for {{ $year }}.</p></div>
    <form method="GET" class="admin-page-actions"><select name="year" aria-label="Year" onchange="this.form.submit()">@foreach($years as $y)<option @selected($y === $year)>{{ $y }}</option>@endforeach</select><noscript><button class="btn btn-primary btn-sm">Show</button></noscript></form>
</div>
@include('admin.procurement.partials.nav')

<div class="admin-stats-grid compact">
    @foreach([
        ['Concept notes approved', number_format($noteCount), $exact($noteValue), 'fa-file-circle-check'],
        ['Purchase orders', number_format($orderCount), '', 'fa-file-invoice'],
        ['Purchase order value', $money($orderValue), $exact($orderValue), 'fa-coins'],
        ['Delivered', number_format($deliveryCounts['delivered'] ?? 0).' of '.number_format($orderCount), '', 'fa-truck'],
        ['Paid', $money($paidValue), $exact($paidValue), 'fa-circle-check'],
        ['Still to pay', $money($unpaidValue), $exact($unpaidValue), 'fa-hourglass-half'],
    ] as [$label, $value, $title, $icon])
    <div class="admin-stat" data-no-link><span class="admin-stat-icon"><i class="fas {{ $icon }}" aria-hidden="true"></i></span><div><small>{{ $label }}</small><strong title="{{ $title }}">{{ $value }}</strong></div></div>
    @endforeach
</div>

<div class="pd-split">
    <section class="admin-panel">
        <div class="admin-panel-head"><div><h2>Delivery status</h2></div></div>
        <ul>@foreach(\Illuminate\Support\Arr::except($deliveryLabels, 'cancelled') as $key => $label)<li><a href="{{ $orderLink(['delivery' => $key]) }}"><span>{{ $label }}</span><strong>{{ $deliveryCounts[$key] ?? 0 }}</strong></a></li>@endforeach</ul>
    </section>
    <section class="admin-panel">
        <div class="admin-panel-head"><div><h2>Payment status</h2></div></div>
        <ul>@foreach($paymentLabels as $key => $label)<li><a href="{{ $orderLink(['payment' => $key]) }}"><span>{{ $label }}</span><strong>{{ $paymentCounts[$key] ?? 0 }}</strong></a></li>@endforeach</ul>
    </section>
</div>

<section class="admin-panel pd" id="orders">
    <div class="admin-panel-head"><div><h2>Purchase orders</h2></div><a class="btn btn-outline btn-sm" href="{{ route('admin.procurement.purchase-orders.index') }}">All purchase orders</a></div>
    <form method="GET" class="admin-toolbar">
        <input type="hidden" name="year" value="{{ $year }}">
        <select name="delivery" aria-label="Delivery status"><option value="">All deliveries</option>@foreach($deliveryLabels as $key => $label)<option value="{{ $key }}" @selected($filters['delivery'] === $key)>{{ $label }}</option>@endforeach</select>
        <select name="payment" aria-label="Payment status"><option value="">All payments</option>@foreach($paymentLabels as $key => $label)<option value="{{ $key }}" @selected($filters['payment'] === $key)>{{ $label }}</option>@endforeach</select>
        <button class="btn btn-primary btn-sm">Apply</button>
        <a class="btn btn-outline btn-sm" href="{{ route('admin.procurement.dashboard', ['year' => $year]) }}">Reset</a>
    </form>
    <div class="admin-table-wrap"><table class="admin-table">
        <thead><tr><th>Order</th><th>Supplier</th><th>Ordered</th><th>Expected</th><th class="num">Value</th><th>Delivery</th><th>Payment</th></tr></thead>
        <tbody>
        @forelse($orders as $po)
            @php $d = $po->deliveryStatus(); $p = $po->paymentStatus(); @endphp
            <tr>
                <td><a href="{{ route('admin.procurement.purchase-orders.index', ['search' => $po->po_number]) }}"><strong>{{ $po->po_number }}</strong></a><small class="admin-cell-hint">{{ $po->purchaseRequest?->request_number }}</small></td>
                <td>{{ $po->supplier?->name ?? '-' }}</td>
                <td>{{ $po->order_date?->format('d M Y') }}</td>
                <td>{{ $po->expected_delivery_date?->format('d M Y') ?? '-' }}</td>
                <td class="num">{{ $po->currency }} {{ number_format((float) $po->total_amount, 2) }}</td>
                <td><span class="status-chip {{ $chips[$d] }}">{{ $deliveryLabels[$d] }}</span></td>
                <td>
                    @if($d === 'cancelled')
                        -
                    @else
                        <span class="status-chip {{ $chips[$p] }}">{{ $paymentLabels[$p] }}</span>
                        @if($p === 'part_paid')<small class="admin-cell-hint">{{ $po->currency }} {{ number_format($po->paidAmount(), 2) }} paid</small>@endif
                    @endif
                </td>
            </tr>
        @empty
            <tr><td colspan="7"><div class="admin-empty">No purchase orders to show.</div></td></tr>
        @endforelse
        </tbody>
    </table></div>
    <div class="admin-pagination">{{ $orders->links() }}</div>
</section>

<section class="admin-panel pd">
    <div class="admin-panel-head"><div><h2>Concept notes approved</h2>@if($noteCount > 10)<p>The latest 10 of {{ $noteCount }}.</p>@endif</div>@if($opensNotes)<a class="btn btn-outline btn-sm" href="{{ route('admin.finance.concept-notes.index', ['status' => 'approved']) }}">All approved</a>@endif</div>
    <div class="admin-table-wrap"><table class="admin-table">
        <thead><tr><th>Concept note</th><th>Prepared by</th><th>Activity</th><th>Approved</th><th class="num">Budget</th></tr></thead>
        <tbody>
        @forelse($notes as $note)
            <tr>
                <td>@if($opensNotes)<a href="{{ route('admin.finance.concept-notes.show', $note) }}"><strong>{{ $note->title }}</strong></a>@else<strong>{{ $note->title }}</strong>@endif<small class="admin-cell-hint">{{ $note->reference_number }}</small></td>
                <td>{{ $note->author?->name ?? '-' }}</td>
                <td>{{ $note->activity?->title ?? '-' }}</td>
                <td>{{ $note->reviewed_at?->format('d M Y') }}</td>
                <td class="num">{{ $note->currency }} {{ number_format((float) $note->total_amount, 2) }}</td>
            </tr>
        @empty
            <tr><td colspan="5"><div class="admin-empty">No concept notes approved in {{ $year }}.</div></td></tr>
        @endforelse
        </tbody>
    </table></div>
</section>
@endsection
