@extends('layouts.admin')
@section('title','My Refunds | ElevateHer360')
@section('content')
@php $chip = ['draft' => 'draft', 'returned' => 'rejected', 'rejected' => 'rejected', 'authorized' => 'approved', 'paid' => 'approved']; @endphp
<div class="admin-page-header">
    <div><span class="admin-eyebrow">Self-service</span><h1>My Refunds</h1><p>Claim back money you spent on official work. Keep every receipt: each expense needs one.</p></div>
    <div class="admin-page-actions"><x-export-buttons /><a class="btn btn-primary" href="{{ route('staff.refunds.create') }}"><i class="fas fa-plus" aria-hidden="true"></i> New claim</a></div>
</div>
<div class="admin-stats-grid compact">
    @foreach($stats as $label => $value)<div class="admin-stat"><span class="admin-stat-icon"><i class="fas fa-receipt" aria-hidden="true"></i></span><div><small>{{ $label }}</small><strong>{{ number_format($value) }}</strong></div></div>@endforeach
</div>
<div class="admin-panel">
<form method="GET" class="admin-toolbar" data-auto-filter>
    <div class="search-box"><i class="fas fa-magnifying-glass" aria-hidden="true"></i><input name="search" value="{{ request('search') }}" placeholder="Search reference or purpose..." aria-label="Search"></div>
    <select name="status" aria-label="Status"><option value="">All statuses</option>@foreach(\App\Models\StaffRefund::STATUS_LABELS as $k => $label)<option value="{{ $k }}" @selected(request('status') === $k)>{{ $label }}</option>@endforeach</select>
    <button class="btn btn-primary btn-sm">Apply</button><a href="{{ route('staff.refunds.index') }}" class="btn btn-outline btn-sm">Reset</a>
</form>
<div class="admin-table-wrap"><table class="admin-table">
<thead><tr><th>Claim</th><th>Claimed</th><th>Receipts</th><th>Status</th><th>Next step</th><th class="table-actions">Action</th></tr></thead>
<tbody>
@forelse($refunds as $refund)
    <tr>
        <td><strong>{{ $refund->reference }}</strong><small class="admin-cell-hint">{{ \Illuminate\Support\Str::limit($refund->purpose, 80) }}</small></td>
        <td>{{ \App\Support\Money::show($refund->amount_requested, $refund->currency) }}</td>
        <td>{{ $refund->receipts_count }}</td>
        <td><span class="status-chip {{ $chip[$refund->status] ?? 'pending' }}">{{ $refund->statusLabel() }}</span></td>
        <td>{{ $refund->nextStep() }}</td>
        <td class="table-actions"><a class="btn {{ $refund->isEditable() ? 'btn-primary' : 'btn-outline' }} btn-sm" href="{{ route('staff.refunds.show', $refund) }}">{{ $refund->isEditable() ? 'Continue' : 'Open' }}</a></td>
    </tr>
@empty
    <tr><td colspan="6"><div class="admin-empty">No refund claims yet.</div></td></tr>
@endforelse
</tbody></table></div>
<div class="admin-pagination">{{ $refunds->links() }}</div>
</div>
@endsection
