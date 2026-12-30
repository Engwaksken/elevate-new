@extends('layouts.admin')
@section('title','Board dashboard | ElevateHer360')
@section('content')
@include('admin.operations._nav')
@php $last = now()->subMonthsNoOverflow(3); $editing = $snapshot && ! $snapshot->approved_at ? $snapshot : null; @endphp
<div class="admin-page-header"><div><span class="admin-eyebrow">Operations</span><h1>Board dashboard</h1><p>Approved quarterly figures on strategy, outcomes, money, fundraising and risks. No names of staff or individual scores.</p></div>
    <div class="admin-page-actions">
        @if($available->count() > 1)<form method="GET" data-auto-filter><select name="snapshot" aria-label="Quarter">@foreach($available as $s)<option value="{{ $s->id }}" @selected($snapshot?->id === $s->id)>{{ $s->label() }}{{ $s->approved_at ? '' : ' (draft)' }}</option>@endforeach</select><button class="btn btn-outline btn-sm">Open</button></form>@endif
        @if($snapshot)<x-export-buttons :formats="[]"><a href="{{ route('admin.operations.board', ['snapshot' => $snapshot->id, 'export' => 'pdf']) }}"><i class="fas fa-file-pdf" aria-hidden="true"></i> Export PDF</a><a href="{{ route('admin.operations.board', ['snapshot' => $snapshot->id, 'export' => 'xlsx']) }}"><i class="fas fa-file-excel" aria-hidden="true"></i> Export Excel</a></x-export-buttons>@endif
        @if($manages)<button type="button" class="btn btn-primary" data-modal-open="prepareSnapshot">Prepare a quarter</button>@endif
    </div></div>
@error('snapshot')<div class="alert alert-danger" role="alert">{{ $message }}</div>@enderror
@if($snapshot)
<section class="admin-panel executive-section">
    <div class="admin-panel-head" style="display:flex;justify-content:space-between;gap:12px;flex-wrap:wrap;align-items:center"><div><h2>{{ $snapshot->label() }}</h2><p>{{ $snapshot->approved_at ? 'Approved by '.($snapshot->approver?->name ?? 'a former staff member').' on '.$snapshot->approved_at->format('d M Y') : 'Draft, seen only by operations managers. Prepared by '.($snapshot->preparer?->name ?? 'a former staff member') }}. Figures worked out {{ $snapshot->calculated_at?->format('d M Y, H:i') }}.</p></div>
    @if($canApprove)<form method="POST" action="{{ route('admin.operations.snapshots.approve', $snapshot) }}" onsubmit="return confirm('Approve this snapshot and share it with the Board? It cannot be changed afterwards.')">@csrf<button class="btn btn-primary">Approve for the Board</button></form>@endif</div>
    @if($canApprove)<p class="form-hint">Before approving, check that risk titles, key matters and decisions name nobody.</p>@endif
    @if(! $snapshot->overview)<p class="form-hint">{{ $snapshot->approved_at ? 'This quarter was approved before strategy, finance and fundraising figures were added.' : 'Prepare this quarter again to add strategy, finance and fundraising figures.' }}</p>@endif
</section>
<div class="od-split">
    <section class="admin-panel"><div class="admin-panel-head"><div><h2>Key matters</h2></div></div><p style="white-space:pre-line;margin:0">{{ $snapshot->highlights ?: 'Nothing added.' }}</p></section>
    <section class="admin-panel"><div class="admin-panel-head"><div><h2>Decisions needed from the Board</h2></div></div><p style="white-space:pre-line;margin:0">{{ $snapshot->decisions ?: 'None.' }}</p></section>
</div>
@if($snapshot->overview)@include('admin.planning._overview', ['overview' => $snapshot->overview])@endif
<section class="admin-panel executive-section"><div class="admin-panel-head"><div><h2>Operations</h2></div></div>
    @include('admin.operations._metrics', ['metrics' => $snapshot->metrics, 'before' => $before])
</section>
@else
<div class="admin-panel"><div class="admin-empty">No approved snapshot yet.</div></div>
@endif
@if($manages)
@php $again = $errors->hasAny(['year', 'quarter', 'highlights', 'decisions']); @endphp
<div class="eh-modal" id="prepareSnapshot" aria-hidden="true" role="dialog" aria-modal="true" aria-labelledby="prepareSnapshot-h" @if($again) data-modal-autoopen @endif><div class="eh-modal-dialog eh-modal-lg">
<div class="eh-modal-header"><div><h2 id="prepareSnapshot-h">Prepare a quarter</h2><p>Works the figures out now and saves a draft. Someone else approves it.</p></div><button type="button" class="eh-modal-close" data-modal-close aria-label="Close"><i class="fas fa-xmark" aria-hidden="true"></i></button></div>
<form method="POST" action="{{ route('admin.operations.snapshots.prepare') }}">@csrf<div class="eh-modal-body">
@if($again)<div class="icm-notice" role="alert"><span>{{ $errors->first() }}</span></div>@endif
<div class="modal-grid">
    <div class="form-group"><label for="ps-q">Quarter *</label><select id="ps-q" name="quarter" required>@foreach([1 => 'January to March', 2 => 'April to June', 3 => 'July to September', 4 => 'October to December'] as $q => $name)<option value="{{ $q }}" @selected((int) old('quarter', $editing?->quarter ?? $last->quarter) === $q)>{{ $q }}: {{ $name }}</option>@endforeach</select></div>
    <div class="form-group"><label for="ps-y">Year *</label><input id="ps-y" type="number" name="year" min="2020" max="{{ now()->year }}" value="{{ old('year', $editing?->year ?? $last->year) }}" required></div>
    <div class="form-group full"><label for="ps-h">Key matters</label><textarea id="ps-h" name="highlights" rows="5" maxlength="10000" placeholder="Material risks, breaches and variances. No names of staff.">{{ old('highlights', $editing?->highlights) }}</textarea></div>
    <div class="form-group full"><label for="ps-d">Decisions needed from the Board</label><textarea id="ps-d" name="decisions" rows="4" maxlength="10000">{{ old('decisions', $editing?->decisions) }}</textarea></div>
</div></div>
<div class="eh-modal-footer"><button type="button" class="btn btn-outline" data-modal-close>Back</button><button class="btn btn-primary">Save draft</button></div></form></div></div>
@endif
@include('admin.operations._style')
@endsection
