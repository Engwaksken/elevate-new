@extends('layouts.admin')
@section('title', $check->name.' | Asset verification')
@section('content')
@include('admin.assets._nav')
@php
    use App\Http\Controllers\Admin\Assets\AssetVerificationController;
    $here = fn (array $q = []) => route('admin.assets.verification.show', [$check] + $q);
    $again = $errors->any() && old('decision') === 'return';
@endphp
<div class="admin-page-header"><div><span class="admin-eyebrow">Asset verification · {{ $check->location ?: 'All locations' }}</span><h1>{{ $check->name }}</h1>
    <p>@include('admin.assets.verification._status') {{ $check->stocktake_date->format('d M Y') }}, checked by {{ $check->checker?->name ?? 'a former staff member' }}{{ $check->approved_at ? ', approved by '.($check->approver?->name ?? 'a former staff member').' on '.$check->approved_at->format('d M Y') : '' }}</p></div>
<div class="admin-page-actions"><x-export-buttons />
    @if($canCheck)<form method="POST" action="{{ route('admin.assets.verification.submit', $check) }}">@csrf<button class="btn {{ $stats['unchecked'] ? 'btn-outline' : 'btn-primary' }}" @disabled($stats['unchecked'] > 0)>Send for approval</button></form>@endif
    @if($canApprove)<button type="button" class="btn btn-outline" data-modal-open="verify-return">Send back</button>
    <form method="POST" action="{{ route('admin.assets.verification.decide', $check) }}" onsubmit="return confirm('Approve? Missing assets are marked lost, and new conditions and locations go into the asset register.')">@csrf<input type="hidden" name="decision" value="approve"><button class="btn btn-primary">Approve</button></form>@endif
</div></div>
@if($check->status === 'completed' && ! $check->approved_at && ! $canApprove && $manages)<div class="alert alert-info" role="status">Somebody who did not take part in the check has to approve this.</div>@endif
@if($check->notes)<div class="alert alert-info" style="white-space:pre-line">{{ $check->notes }}</div>@endif
<div class="admin-stats-grid compact">
    <x-stat-card label="Assets" :value="$stats['all']" icon="fa-laptop" :href="$here()" />
    <x-stat-card label="Not checked" :value="$stats['unchecked']" icon="fa-hourglass-half" :href="$here(['result' => 'unchecked'])" :tone="$stats['unchecked'] ? 'warning' : 'success'" />
    <x-stat-card label="Found" :value="$stats['found']" icon="fa-circle-check" :href="$here(['result' => 'found'])" />
    <x-stat-card label="Missing" :value="$stats['missing']" icon="fa-circle-question" :href="$here(['result' => 'missing'])" :tone="$stats['missing'] ? 'danger' : 'success'" />
</div>
<div class="admin-panel">
<form method="GET" class="admin-toolbar" role="search" data-auto-filter>
    <div class="search-box"><i class="fas fa-magnifying-glass" aria-hidden="true"></i><input name="search" value="{{ request('search') }}" placeholder="Type or scan a code, tag or serial number..." aria-label="Search assets"></div>
    <select name="result" aria-label="Result"><option value="">All results</option>@foreach(['unchecked' => 'Not checked', 'found' => 'Found', 'missing' => 'Missing', 'changed' => 'Condition or location differs'] as $k => $l)<option value="{{ $k }}" @selected($result === $k)>{{ $l }}</option>@endforeach</select>
    <button class="btn btn-primary btn-sm">Apply</button><a href="{{ $here() }}" class="btn btn-outline btn-sm">Reset</a>
</form>
<form method="POST" action="{{ route('admin.assets.verification.record', $check) }}">@csrf
<div class="admin-table-wrap"><table class="admin-table">
<thead><tr><th>Asset</th><th>Result</th><th>Condition</th><th>Location</th><th>Note</th></tr></thead>
<tbody>
@forelse($items as $i)
@php $a = $i->asset; $state = $i->checked_at ? ($i->found ? 'found' : 'missing') : ''; $n = "items[{$i->id}]"; $condition = $i->checked_at ? $i->observed_condition : strtolower((string) $a->condition); @endphp
<tr>
    <td><strong>{{ $a->asset_code }}</strong><small class="admin-cell-hint">{{ $a->description }}{{ $a->asset_tag ? ' · '.$a->asset_tag : '' }}{{ $a->serial_number ? ' · '.$a->serial_number : '' }}</small></td>
    @if($canCheck)
    <td><select name="{{ $n }}[result]" aria-label="Result for {{ $a->asset_code }}"><option value="">Not checked</option><option value="found" @selected($state === 'found')>Found</option><option value="missing" @selected($state === 'missing')>Missing</option></select></td>
    <td><select name="{{ $n }}[condition]" aria-label="Condition of {{ $a->asset_code }}"><option value="">Same as before</option>@foreach(AssetVerificationController::CONDITIONS as $c)<option value="{{ $c }}" @selected($condition === $c)>{{ ucfirst($c) }}</option>@endforeach</select></td>
    <td><input name="{{ $n }}[location]" value="{{ $i->checked_at ? $i->observed_location : $a->location }}" maxlength="190" aria-label="Location of {{ $a->asset_code }}"></td>
    <td><input name="{{ $n }}[note]" value="{{ $i->variance_notes }}" maxlength="1000" aria-label="Note on {{ $a->asset_code }}"></td>
    @else
    <td>{{ $state ? ucfirst($state) : 'Not checked' }}@if($i->checkedBy)<small class="admin-cell-hint">{{ $i->checkedBy->name }}, {{ $i->checked_at->format('d M') }}</small>@endif</td>
    <td>{{ ucfirst((string) $i->observed_condition) ?: '-' }}@if(! $check->approved_at && $i->observed_condition && $i->observed_condition !== strtolower((string) $a->condition))<small class="admin-cell-hint">Was {{ $a->condition ?: 'not recorded' }}</small>@endif</td>
    <td>{{ $i->observed_location ?: '-' }}@if(! $check->approved_at && $i->observed_location && $i->observed_location !== $a->location)<small class="admin-cell-hint">Was {{ $a->location ?: 'not recorded' }}</small>@endif</td>
    <td>{{ $i->variance_notes ?: '-' }}</td>
    @endif
</tr>
@empty<tr><td colspan="5"><div class="admin-empty">No assets match.</div></td></tr>
@endforelse
</tbody></table></div>
@if($canCheck && $items->isNotEmpty())<div style="display:flex;justify-content:space-between;align-items:center;gap:12px;flex-wrap:wrap;margin-top:12px"><small class="form-hint">Save before you open another page of the list.</small><button class="btn btn-primary">Save this page</button></div>@endif
</form>
<div class="admin-pagination">{{ $items->links() }}</div>
</div>
@if($canApprove)
<div class="eh-modal" id="verify-return" aria-hidden="true" role="dialog" aria-modal="true" aria-labelledby="verify-return-h" @if($again) data-modal-autoopen @endif><div class="eh-modal-dialog">
<div class="eh-modal-header"><div><h2 id="verify-return-h">Send back to the checker</h2></div><button type="button" class="eh-modal-close" data-modal-close aria-label="Close"><i class="fas fa-xmark" aria-hidden="true"></i></button></div>
<form method="POST" action="{{ route('admin.assets.verification.decide', $check) }}">@csrf<input type="hidden" name="decision" value="return"><div class="eh-modal-body">@if($again)<div class="icm-notice" role="alert"><span>{{ $errors->first() }}</span></div>@endif
<div class="form-group"><label for="vr-r">What has to be checked again *</label><textarea id="vr-r" name="reason" rows="3" maxlength="1000" required>{{ $again ? old('reason') : '' }}</textarea></div></div>
<div class="eh-modal-footer"><button type="button" class="btn btn-outline" data-modal-close>Cancel</button><button class="btn btn-primary">Send back</button></div></form></div></div>
@endif
@endsection
