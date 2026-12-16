@extends('layouts.admin')
@section('title','E-Signatures | ElevateHer360')
@section('content')
@php
    $openCreate = $errors->any();
    $oldReviewers = array_values(array_filter((array) old('reviewers', [])));
    $oldApprovers = array_values(array_filter((array) old('approvers', [])));
    $oldAuthorisers = array_values(array_filter((array) old('authorisers', [])));
@endphp

<div class="admin-page-header">
<div>
    <span class="admin-eyebrow">My Work</span>
    <h1>E-Signatures</h1>
    <p>Send a PDF to reviewers, approvers and authorisers, mark where each of them signs, and sign documents waiting for you.</p>
</div>
<div class="admin-page-actions">
    <button type="button" class="btn btn-primary" data-modal-open="es-new"><i class="fas fa-file-signature" aria-hidden="true"></i> Request signatures</button>
</div>
</div>

@if(session('success'))<div class="alert alert-success" role="status">{{ session('success') }}</div>@endif

<div class="admin-stats-grid compact">
@foreach([['action','Waiting for my signature','fa-pen-nib'],['out','Out for signature','fa-paper-plane'],['completed','Completed','fa-circle-check'],['declined','Declined or cancelled','fa-circle-xmark']] as [$key,$label,$icon])
<div class="admin-stat"><span class="admin-stat-icon"><i class="fas {{ $icon }}" aria-hidden="true"></i></span><div><small>{{ $label }}</small><strong>{{ number_format($stats[$key]) }}</strong></div></div>
@endforeach
</div>

<section class="admin-panel es-panel" aria-labelledby="es-list-title">
    <h2 id="es-list-title" class="visually-hidden">Signature requests</h2>
    <nav class="es-tabs" aria-label="Signature request lists">
        @foreach($tabs as $key => $label)
            <a href="{{ route('staff.signatures.index', ['tab' => $key]) }}" class="es-tab {{ $tab === $key ? 'active' : '' }}" @if($tab === $key) aria-current="page" @endif>
                {{ $label }}@if($key === 'action' && $stats['action'] > 0) <span class="es-count">{{ $stats['action'] }}</span>@endif
            </a>
        @endforeach
    </nav>

    <form method="GET" class="admin-toolbar" aria-label="Filter signature requests" data-auto-filter>
        <input type="hidden" name="tab" value="{{ $tab }}">
        <div class="search-box"><i class="fas fa-magnifying-glass" aria-hidden="true"></i><input name="search" value="{{ request('search') }}" placeholder="Search title, reference or file name..." aria-label="Search signature requests"></div>
        <select name="status" aria-label="Status"><option value="">All statuses</option>@foreach($statuses as $value => $label)<option value="{{ $value }}" @selected(request('status') === $value)>{{ $label }}</option>@endforeach</select>
        <button class="btn btn-primary btn-sm">Apply</button>
        <a href="{{ route('staff.signatures.index', ['tab' => $tab]) }}" class="btn btn-outline btn-sm">Reset</a>
    </form>

    <div class="es-list">
    @forelse($requests as $item)
        @php
            $signed = $item->recipients->where('status', 'signed')->count();
            $total = $item->recipients->count();
            $current = $item->currentRecipient();
            $myTurn = $current && (int) $current->user_id === (int) auth()->id();
        @endphp
        <a href="{{ route('staff.signatures.show', $item) }}" class="es-item es-{{ $item->status }} {{ $myTurn ? 'es-my-turn' : '' }}">
            <span class="es-item-icon" aria-hidden="true"><i class="fas {{ $item->status === 'completed' ? 'fa-file-circle-check' : 'fa-file-signature' }}"></i></span>
            <span class="es-item-copy">
                <strong>{{ $item->title }}</strong>
                <small>{{ $item->reference }} · From {{ (int) $item->sender_id === (int) auth()->id() ? 'you' : $item->sender?->name }} · {{ $item->created_at?->format('d M Y') }}@if($item->due_date) · Due {{ $item->due_date->format('d M Y') }}@endif</small>
                <span class="es-progress" aria-label="{{ $signed }} of {{ $total }} signed"><span style="width: {{ $total ? round($signed / $total * 100) : 0 }}%"></span></span>
            </span>
            <span class="es-item-meta">
                @if($myTurn)
                    <span class="status-chip es-chip-action">Your turn to {{ $current->verb() }}</span>
                @else
                    <span class="status-chip {{ $item->status }}">{{ $item->statusLabel() }}</span>
                @endif
                @if($item->isOverdue())<span class="status-chip es-chip-overdue">Overdue</span>@endif
                <small>{{ $signed }} of {{ $total }} signed{{ $current && ! $myTurn ? ' · with '.$current->user?->name : '' }}</small>
            </span>
        </a>
    @empty
        <div class="admin-empty">
            <i class="fas fa-file-signature" aria-hidden="true"></i>
            @if($tab === 'action')
                <strong>Nothing to sign</strong><span>Documents sent to you to review, approve or authorise appear here.</span>
            @else
                <strong>No signature requests yet</strong><span>Use “Request signatures” to send a PDF to reviewers, approvers and authorisers.</span>
            @endif
        </div>
    @endforelse
    </div>
    <div class="admin-pagination">{{ $requests->links() }}</div>
</section>

{{-- New signature request --}}
<div class="eh-modal" id="es-new" aria-hidden="true" role="dialog" aria-modal="true" aria-labelledby="es-new-title" @if($openCreate) data-modal-autoopen @endif>
<div class="eh-modal-dialog es-modal-dialog">
<form method="POST" action="{{ route('staff.signatures.store') }}" enctype="multipart/form-data" data-esign-create data-self-id="{{ auth()->id() }}">
    @csrf
    <input type="hidden" name="placements" value="" data-esign-placements>
    <div class="eh-modal-header">
        <div><h2 id="es-new-title">Request signatures</h2><p>People sign one at a time, in the order below. Each person is emailed and notified when it is their turn.</p></div>
        <button type="button" class="eh-modal-close" data-modal-close aria-label="Close"><i class="fas fa-xmark" aria-hidden="true"></i></button>
    </div>
    <div class="eh-modal-body" data-esign-step="details">
        <p class="es-create-error" role="alert" data-esign-create-error hidden></p>
        @if($errors->any())<div class="icm-notice" role="alert"><span><i class="fas fa-triangle-exclamation" aria-hidden="true"></i> {{ $errors->first() }}</span></div>@endif
        <div class="modal-grid">
            <div class="form-group full"><label for="es-title">Document title *</label><input id="es-title" name="title" value="{{ old('title') }}" required maxlength="255" placeholder="e.g. Partnership agreement with Kampala Youth Hub"></div>
            <div class="form-group full"><label for="es-document">PDF to sign *</label><input id="es-document" type="file" name="document" accept="application/pdf,.pdf" required><small class="es-hint">PDF only, up to 20 MB. Convert Word files to PDF first.</small></div>

            <div class="form-group full">
                <label class="es-check"><input type="checkbox" name="sign_myself" value="1" @checked(old('sign_myself'))> <span><strong>I need to sign this too</strong><small>You sign first, before it goes to anyone else.</small></span></label>
            </div>

            @foreach(['reviewers' => ['Reviewers', 'Check the document and sign to show it has been reviewed.', $oldReviewers], 'approvers' => ['Approvers', 'Sign to approve, after every reviewer has signed.', $oldApprovers], 'authorisers' => ['Authorisers', 'Sign last, to give the final authorisation.', $oldAuthorisers]] as $field => [$label, $help, $selected])
            <fieldset class="form-group full es-people" data-esign-people="{{ $field }}" data-role-label="{{ Str::singular($label) }}">
                <legend>{{ $label }}</legend>
                <small class="es-hint">{{ $help }} They sign in this order.</small>
                <ol class="es-people-list" data-esign-list>
                    @foreach($selected ?: ($field === 'approvers' ? [''] : []) as $value)
                    <li class="es-person" data-esign-row>
                        <span class="es-step" aria-hidden="true"></span>
                        <select name="{{ $field }}[]" aria-label="{{ Str::singular($label) }}">
                            <option value="">Choose a staff member…</option>
                            @foreach($staff as $person)<option value="{{ $person->id }}" data-name="{{ $person->name }}" @selected((string) $value === (string) $person->id)>{{ $person->name }} ({{ $person->email }})</option>@endforeach
                        </select>
                        <button type="button" class="btn btn-outline btn-sm" data-esign-up aria-label="Move up"><i class="fas fa-arrow-up" aria-hidden="true"></i></button>
                        <button type="button" class="btn btn-outline btn-sm" data-esign-remove aria-label="Remove"><i class="fas fa-xmark" aria-hidden="true"></i></button>
                    </li>
                    @endforeach
                </ol>
                <template data-esign-template>
                    <li class="es-person" data-esign-row>
                        <span class="es-step" aria-hidden="true"></span>
                        <select name="{{ $field }}[]" aria-label="{{ Str::singular($label) }}">
                            <option value="">Choose a staff member…</option>
                            @foreach($staff as $person)<option value="{{ $person->id }}" data-name="{{ $person->name }}">{{ $person->name }} ({{ $person->email }})</option>@endforeach
                        </select>
                        <button type="button" class="btn btn-outline btn-sm" data-esign-up aria-label="Move up"><i class="fas fa-arrow-up" aria-hidden="true"></i></button>
                        <button type="button" class="btn btn-outline btn-sm" data-esign-remove aria-label="Remove"><i class="fas fa-xmark" aria-hidden="true"></i></button>
                    </li>
                </template>
                <button type="button" class="btn btn-outline btn-sm" data-esign-add><i class="fas fa-plus" aria-hidden="true"></i> Add {{ strtolower(Str::singular($label)) }}</button>
            </fieldset>
            @endforeach

            <div class="form-group full"><label for="es-message">Message to everyone</label><textarea id="es-message" name="message" rows="3" maxlength="2000" placeholder="What should they check before signing?">{{ old('message') }}</textarea></div>
            <div class="form-group"><label for="es-due">Complete by</label><input id="es-due" type="date" name="due_date" value="{{ old('due_date') }}" min="{{ now()->toDateString() }}"></div>
        </div>
    </div>
    <div class="eh-modal-body es-place" data-esign-step="place" hidden>
        <div class="es-place-side">
            <h3>Who signs where?</h3>
            <p class="es-hint">Select a person, then tap the page where they sign. Drag a box to move it, and drag its corner to resize it.</p>
            <div class="es-place-people" data-esign-place-people></div>
            <p class="es-place-status" role="status" data-esign-place-status></p>
        </div>
        <div class="es-pages es-place-pages" data-esign-place-pages tabindex="0" role="region" aria-label="Document pages"></div>
    </div>
    <div class="eh-modal-footer" data-esign-footer="details">
        <button type="button" class="btn btn-outline" data-modal-close>Cancel</button>
        <button class="btn btn-outline" type="submit" data-esign-skip>Send without boxes</button>
        <button class="btn btn-primary" type="button" data-esign-next>Next: place signatures <i class="fas fa-arrow-right" aria-hidden="true"></i></button>
    </div>
    <div class="eh-modal-footer" data-esign-footer="place" hidden>
        <button type="button" class="btn btn-outline" data-esign-back><i class="fas fa-arrow-left" aria-hidden="true"></i> Back</button>
        <button class="btn btn-primary" type="submit"><i class="fas fa-paper-plane" aria-hidden="true"></i> Send for signature</button>
    </div>
</form>
</div>
</div>

@include('staff.signatures.partials.styles')
@vite('resources/js/esign.js')
@endsection
