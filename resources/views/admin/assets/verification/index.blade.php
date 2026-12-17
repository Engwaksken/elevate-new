@extends('layouts.admin')
@section('title','Asset verification | ElevateHer360 Administration')
@section('content')
@include('admin.assets._nav')
@php $again = $errors->any() && old('_modal') === 'verify-new'; $o = fn ($f, $d = null) => $again ? old($f) : $d; @endphp
<div class="admin-page-header"><div><span class="admin-eyebrow">Assets and stores</span><h1>Asset verification</h1><p>Find every asset, note its condition, then have somebody else approve the result.</p></div>
    @if($manages)<div class="admin-page-actions"><button type="button" class="btn btn-primary" data-modal-open="verify-new"><i class="fas fa-plus" aria-hidden="true"></i> Start verification</button></div>@endif</div>
<div class="admin-panel"><div class="admin-table-wrap"><table class="admin-table">
<thead><tr><th>Verification</th><th>Date</th><th>Checker</th><th>Checked</th><th>Missing</th><th>Status</th></tr></thead>
<tbody>
@forelse($checks as $c)
<tr>
    <td><a href="{{ route('admin.assets.verification.show', $c) }}"><strong>{{ $c->name }}</strong></a><small class="admin-cell-hint">{{ $c->location ?: 'All locations' }}</small></td>
    <td style="white-space:nowrap">{{ $c->stocktake_date->format('d M Y') }}</td>
    <td>{{ $c->checker?->name ?? '-' }}</td>
    <td>{{ $c->checked_count }} of {{ $c->items_count }}</td>
    <td>{{ $c->missing_count }}</td>
    <td>@include('admin.assets.verification._status', ['check' => $c])</td>
</tr>
@empty<tr><td colspan="6"><div class="admin-empty">No verification has been done yet.</div></td></tr>
@endforelse
</tbody></table></div><div class="admin-pagination">{{ $checks->links() }}</div></div>

@if($manages)
<div class="eh-modal" id="verify-new" aria-hidden="true" role="dialog" aria-modal="true" aria-labelledby="verify-new-h" @if($again) data-modal-autoopen @endif><div class="eh-modal-dialog">
<div class="eh-modal-header"><div><h2 id="verify-new-h">Start verification</h2><p>Lists every asset that matches, except disposed and retired ones.</p></div><button type="button" class="eh-modal-close" data-modal-close aria-label="Close"><i class="fas fa-xmark" aria-hidden="true"></i></button></div>
<form method="POST" action="{{ route('admin.assets.verification.store') }}">@csrf<input type="hidden" name="_modal" value="verify-new">
<div class="eh-modal-body">
@if($again)<div class="icm-notice" role="alert"><span>{{ $errors->first() }}</span></div>@endif
<div class="modal-grid">
    <div class="form-group full"><label for="vn-n">Name *</label><input id="vn-n" name="name" value="{{ $o('name', 'Asset verification '.now()->format('F Y')) }}" maxlength="255" required></div>
    <div class="form-group"><label for="vn-d">Date *</label><input id="vn-d" type="date" name="stocktake_date" value="{{ $o('stocktake_date', today()->toDateString()) }}" required></div>
    <div class="form-group"><label for="vn-c">Checker *</label><select id="vn-c" name="conducted_by" required><option value="">Choose...</option>@foreach($staff as $s)<option value="{{ $s->id }}" @selected((int) $o('conducted_by') === $s->id)>{{ $s->name }}</option>@endforeach</select><small class="form-hint">The checker cannot approve the result.</small></div>
    <div class="form-group"><label for="vn-l">Location</label><select id="vn-l" name="location"><option value="">All locations</option>@foreach($locations as $l)<option @selected($o('location') === $l)>{{ $l }}</option>@endforeach</select></div>
    <div class="form-group"><label for="vn-k">Category</label><select id="vn-k" name="asset_category_id"><option value="">All categories</option>@foreach($categories as $c)<option value="{{ $c->id }}" @selected((int) $o('asset_category_id') === $c->id)>{{ $c->name }}</option>@endforeach</select></div>
    <div class="form-group full"><label for="vn-x">Notes</label><textarea id="vn-x" name="notes" rows="2" maxlength="2000">{{ $o('notes') }}</textarea></div>
</div></div>
<div class="eh-modal-footer"><button type="button" class="btn btn-outline" data-modal-close>Cancel</button><button class="btn btn-primary">Start</button></div>
</form></div></div>
@endif
@endsection
