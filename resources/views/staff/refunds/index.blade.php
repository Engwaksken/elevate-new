@extends('layouts.admin')
@section('title','My Refunds | ElevateHer360')
@section('content')
@php $chip = ['draft' => 'draft', 'returned' => 'rejected', 'rejected' => 'rejected', 'authorized' => 'approved', 'paid' => 'approved']; @endphp
<div class="admin-page-header">
    <div><span class="admin-eyebrow">Self-service</span><h1>My Refunds</h1><p>Claim back money you spent on official work. Keep every receipt: each expense needs one.</p></div>
    <div class="admin-page-actions"><x-export-buttons :url="route('staff.refunds.index')" :params="\Illuminate\Support\Arr::except(request()->query(), ['page', 'export', 'export_columns', 'modal'])" /><a class="btn btn-primary" href="{{ route('staff.refunds.create') }}" data-record-modal-link><i class="fas fa-plus" aria-hidden="true"></i> New claim</a></div>
</div>
<div class="admin-stats-grid compact">
    @foreach($stats as $label => $value)<div class="admin-stat"><span class="admin-stat-icon"><i class="fas fa-receipt" aria-hidden="true"></i></span><div><small>{{ $label }}</small><strong>{{ number_format($value) }}</strong></div></div>@endforeach
</div>
<div class="admin-panel">
<form method="GET" action="{{ route('staff.refunds.index') }}" class="admin-toolbar" data-auto-filter>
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
        <td class="table-actions"><a class="btn {{ $refund->isEditable() ? 'btn-primary' : 'btn-outline' }} btn-sm" href="{{ route('staff.refunds.show', $refund) }}" data-record-modal-link>{{ $refund->isEditable() ? 'Continue' : 'Open' }}</a></td>
    </tr>
@empty
    <tr><td colspan="6"><div class="admin-empty">No refund claims yet.</div></td></tr>
@endforelse
</tbody></table></div>
<div class="admin-pagination">{{ $refunds->links() }}</div>
</div>
<style>
.rf-item{display:grid;grid-template-columns:2fr 1.3fr 1.3fr 34px;gap:8px 10px;align-items:end;margin-bottom:10px;padding:10px;border:1px solid #eef0f3;border-radius:9px;background:#fcfcfd}
.rf-item .form-group{margin:0;min-width:0}
.rf-item .btn-icon{grid-column:4;grid-row:1}
.rf-item label input,.rf-item label select{margin-top:4px}
@media(max-width:640px){.rf-item{grid-template-columns:1fr 1fr}.rf-item .form-group:first-of-type{grid-column:1/-1}.rf-item .btn-icon{grid-column:2;grid-row:auto;justify-self:end}}
</style>
<script>
(function () {
    var list = function () { return document.querySelector('[data-rf-items]'); };
    function refresh() {
        var rows = list();
        if (!rows) return;
        var cents = Array.from(rows.querySelectorAll('[data-rf-amount]')).reduce(function (sum, el) { return sum + Math.round((parseFloat(el.value) || 0) * 100); }, 0);
        document.querySelector('[data-rf-total]').textContent = (cents / 100).toLocaleString('en', { minimumFractionDigits: 2 });
        rows.querySelectorAll('[data-rf-remove]').forEach(function (b) { b.hidden = rows.children.length === 1; });
    }
    // Only the projects of the chosen programme; every project while none is chosen.
    function narrow() {
        var programme = document.querySelector('[data-rf-programme]');
        var project = document.querySelector('[data-rf-project]');
        if (!programme) return;
        Array.from(project.options).forEach(function (o) { o.hidden = o.disabled = !!(o.value && programme.value && o.dataset.programme !== programme.value); });
        if (project.selectedOptions[0] && project.selectedOptions[0].disabled) project.value = '';
    }
    document.addEventListener('click', function (e) {
        var remove = e.target.closest('[data-rf-remove]');
        if (remove && list().children.length > 1) { remove.closest('.rf-item').remove(); refresh(); }
        if (!e.target.closest('[data-rf-add]')) return;
        var rows = list();
        var next = Number(rows.dataset.rfNext);
        var row = rows.firstElementChild.cloneNode(true);
        row.querySelectorAll('input,select').forEach(function (el) { el.name = el.name.replace(/items\[\d+\]/, 'items[' + next + ']'); el.value = ''; });
        rows.dataset.rfNext = next + 1;
        rows.appendChild(row);
        refresh();
        row.querySelector('input:not([type=hidden])').focus();
    });
    document.addEventListener('input', function (e) { if (e.target.closest('[data-rf-items]')) refresh(); });
    document.addEventListener('change', function (e) {
        if (e.target.matches('[data-rf-project]') && e.target.value && e.target.selectedOptions[0].dataset.programme) document.querySelector('[data-rf-programme]').value = e.target.selectedOptions[0].dataset.programme;
        if (e.target.matches('[data-rf-project],[data-rf-programme]')) narrow();
    });
    document.addEventListener('record-modal:open', function () { refresh(); narrow(); });
})();
</script>
@include('partials.record-modal-host', ['view' => $dialog, 'data' => $dialogData, 'listUrl' => $dialog ? route('staff.refunds.index') : null])
@endsection
