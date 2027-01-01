@extends('layouts.admin')
@section('title','Staff refunds | ElevateHer360 Administration')
@section('content')
@php $labels = collect(\App\Models\StaffRefund::STATUS_LABELS)->except('draft'); @endphp
<div class="admin-page-header">
    <div><span class="admin-eyebrow">Finance</span><h1>Staff refunds</h1><p>Money staff spent on official work and claim back.</p></div>
    <div class="admin-page-actions"><x-export-buttons :url="route('admin.finance.refunds.index')" :params="\Illuminate\Support\Arr::except(request()->query(), ['page', 'export', 'export_columns', 'modal'])" /></div>
</div>
@if(\App\Support\FinanceAccess::canView(auth()->user()))@include('admin.finance.partials.nav')@endif
<div class="admin-stats-grid compact">
    @foreach(['submitted' => 'fa-inbox', 'finance_reviewed' => 'fa-check', 'finance_approved' => 'fa-stamp', 'authorized' => 'fa-money-bill-wave', 'returned' => 'fa-rotate-left'] as $k => $icon)
        <a class="admin-stat" href="{{ route('admin.finance.refunds.index', ['status' => $k]) }}" style="text-decoration:none;color:inherit"><span class="admin-stat-icon"><i class="fas {{ $icon }}" aria-hidden="true"></i></span><div><small>{{ $k === 'authorized' ? 'To pay' : $labels[$k] }}</small><strong>{{ number_format($stats[$k] ?? 0) }}</strong></div></a>
    @endforeach
</div>
<div class="admin-panel">
<form method="GET" action="{{ route('admin.finance.refunds.index') }}" class="admin-toolbar" data-auto-filter>
    <div class="search-box"><i class="fas fa-magnifying-glass" aria-hidden="true"></i><input name="search" value="{{ request('search') }}" placeholder="Search reference, staff or purpose..." aria-label="Search"></div>
    <select name="status" aria-label="Status"><option value="">All statuses</option>@foreach($labels as $k => $label)<option value="{{ $k }}" @selected(request('status') === $k)>{{ $label }}</option>@endforeach</select>
    <select name="receipts" aria-label="Receipts"><option value="">All receipts</option><option value="attention" @selected(request('receipts') === 'attention')>Receipts to check</option></select>
    <input type="date" name="from" value="{{ request('from') }}" aria-label="Submitted from"><input type="date" name="to" value="{{ request('to') }}" aria-label="Submitted to">
    <button class="btn btn-primary btn-sm">Apply</button><a href="{{ route('admin.finance.refunds.index') }}" class="btn btn-outline btn-sm">Reset</a>
</form>
<div class="admin-table-wrap"><table class="admin-table">
<thead><tr><th>Claim</th><th>Staff member</th><th>Claimed</th><th>Paid</th><th>Status</th><th class="table-actions">Action</th></tr></thead>
<tbody>
@forelse($refunds as $refund)
    <tr>
        <td><strong>{{ $refund->reference }}</strong><small class="admin-cell-hint">{{ \Illuminate\Support\Str::limit($refund->purpose, 80) }}</small></td>
        <td>{{ $refund->staff_name }}<small class="admin-cell-hint">{{ $refund->submitted_at?->format('d M Y') }}</small></td>
        <td>{{ \App\Support\Money::show($refund->amount_requested, $refund->currency) }}<small class="admin-cell-hint">{{ $refund->receipts_count }} receipt(s)</small></td>
        <td>{{ (float) $refund->paid_amount > 0 ? \App\Support\Money::show($refund->paid_amount, $refund->currency) : '-' }}</td>
        <td><span class="status-chip {{ ['authorized' => 'approved', 'paid' => 'approved', 'returned' => 'rejected', 'rejected' => 'rejected'][$refund->status] ?? 'pending' }}">{{ $refund->statusLabel() }}</span></td>
        <td class="table-actions"><a class="btn btn-outline btn-sm" href="{{ route('admin.finance.refunds.show', $refund) }}" data-record-modal-link>Open</a></td>
    </tr>
@empty
    <tr><td colspan="6"><div class="admin-empty">No refund claims found.</div></td></tr>
@endforelse
</tbody></table></div>
<div class="admin-pagination">{{ $refunds->links() }}</div>
</div>
@include('partials.record-modal-host', ['view' => $dialog, 'data' => $dialogData, 'listUrl' => $dialog ? route('admin.finance.refunds.index') : null])
@endsection
