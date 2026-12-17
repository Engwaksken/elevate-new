@extends('layouts.admin')
@section('title','Assets dashboard | ElevateHer360 Administration')
@section('content')
@php
    $register = fn (array $q = []) => route('admin.assets.index', $q);
    $asset = fn ($a) => $a ? trim($a->asset_code.' '.$a->description) : '-';
@endphp
@include('admin.assets._nav')
<div class="admin-page-header"><div><span class="admin-eyebrow">Operations</span><h1>Assets</h1><p>What the organisation holds, who is late returning it, and what needs repair or a decision.</p></div>
    <div class="admin-page-actions"><a class="btn btn-primary" href="{{ $register() }}">Open asset register</a></div></div>
<div class="admin-stats-grid compact">
    <x-stat-card label="Assets held" :value="$total" icon="fa-laptop" :href="$register()" />
    @forelse($value as $currency => $sum)
    <x-stat-card :label="'Purchase value ('.$currency.')'" :value="\App\Support\FinanceAccess::compact($sum)" :title="$currency.' '.number_format((float) $sum, 2)" icon="fa-coins" :hint="$loop->first && $unpriced ? $unpriced.' with no price' : null" data-no-link />
    @empty
    <x-stat-card label="Purchase value" value="-" icon="fa-coins" hint="No prices recorded" data-no-link />
    @endforelse
    <x-stat-card label="Overdue for return" :value="$overdueCount" icon="fa-rotate-left" href="#overdue" :tone="$overdueCount ? 'danger' : 'success'" />
    <x-stat-card label="Open repairs" :value="$maintenanceCount" icon="fa-screwdriver-wrench" href="#repairs" :tone="$maintenanceCount ? 'warning' : 'success'" />
    <x-stat-card label="Disposals to approve" :value="$disposals" icon="fa-trash-can" :href="$register()" :tone="$disposals ? 'warning' : 'success'" />
</div>
<div class="od-split">
    <section class="admin-panel" style="min-width:0"><div class="admin-panel-head"><div><h2>By status</h2></div></div>
        <div class="admin-table-wrap"><table class="admin-table" style="min-width:0" data-no-mobile-compact><thead><tr><th>Status</th><th style="text-align:right">Assets</th></tr></thead><tbody>
        @foreach(['available' => 'Available', 'assigned' => 'Assigned', 'in_use' => 'In use', 'under_maintenance' => 'Under maintenance', 'damaged' => 'Damaged', 'lost' => 'Lost', 'retired' => 'Retired', 'disposed' => 'Disposed'] as $key => $label)<tr><td><a href="{{ $register(['status' => $key]) }}">{{ $label }}</a></td><td style="text-align:right">{{ number_format($statuses[$key] ?? 0) }}</td></tr>@endforeach
        </tbody></table></div></section>
    <section class="admin-panel" style="min-width:0"><div class="admin-panel-head"><div><h2>By category</h2></div></div>
        <div class="admin-table-wrap"><table class="admin-table" style="min-width:0" data-no-mobile-compact><thead><tr><th>Category</th><th style="text-align:right">Assets</th></tr></thead><tbody>
        @forelse($categories as $c)<tr><td>{{ $c['name'] }}</td><td style="text-align:right">{{ number_format($c['total']) }}</td></tr>@empty<tr><td colspan="2"><div class="admin-empty">No assets recorded yet.</div></td></tr>@endforelse
        </tbody></table></div></section>
</div>
<section class="admin-panel executive-section">
    <div class="admin-panel-head"><div><h2>Warranties ending in 60 days</h2></div></div>
    <div class="admin-table-wrap"><table class="admin-table"><thead><tr><th>Asset</th><th>Warranty ends</th></tr></thead><tbody>
        @forelse($warranties as $a)<tr><td><a href="{{ $register(['search' => $a->asset_code]) }}">{{ $asset($a) }}</a></td><td>{{ $a->warranty_end_date->format('d M Y') }}</td></tr>
        @empty<tr><td colspan="2"><div class="admin-empty">No warranties end in the next 60 days.</div></td></tr>@endforelse
    </tbody></table></div>
</section>
<section class="admin-panel executive-section" id="overdue">
    <div class="admin-panel-head"><div><h2>Overdue for return</h2>@if($overdueCount > 10)<p>The 10 longest overdue of {{ $overdueCount }}.</p>@endif</div></div>
    <div class="admin-table-wrap"><table class="admin-table"><thead><tr><th>Asset</th><th>With</th><th>Due back</th></tr></thead><tbody>
        @forelse($overdue as $o)<tr><td><a href="{{ $register(['search' => $o->asset?->asset_code]) }}">{{ $asset($o->asset) }}</a></td><td>{{ $o->assignedTo?->name ?? '-' }}</td><td>{{ $o->expected_return_date->format('d M Y') }}</td></tr>
        @empty<tr><td colspan="3"><div class="admin-empty">Nothing is overdue.</div></td></tr>@endforelse
    </tbody></table></div>
</section>
<section class="admin-panel executive-section" id="repairs">
    <div class="admin-panel-head"><div><h2>Open repairs</h2>@if($maintenanceCount > 10)<p>The 10 oldest of {{ $maintenanceCount }}.</p>@endif</div></div>
    <div class="admin-table-wrap"><table class="admin-table"><thead><tr><th>Asset</th><th>Problem</th><th>Reported</th></tr></thead><tbody>
        @forelse($maintenance as $m)<tr><td><a href="{{ $register(['search' => $m->asset?->asset_code]) }}">{{ $asset($m->asset) }}</a></td><td>{{ Str::limit($m->issue_description ?: $m->maintenance_type, 90) ?: '-' }}</td><td>{{ $m->reported_date->format('d M Y') }}</td></tr>
        @empty<tr><td colspan="3"><div class="admin-empty">No repairs open.</div></td></tr>@endforelse
    </tbody></table></div>
</section>
@include('admin.operations._style')
@endsection
