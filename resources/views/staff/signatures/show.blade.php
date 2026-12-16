@extends('layouts.admin')
@section('title', $signatureRequest->title.' | E-Signatures | ElevateHer360')
@section('content')
@php
    $sr = $signatureRequest;
    $verb = $current?->verb();
    $signedCount = $sr->recipients->where('status', 'signed')->count();
@endphp

<div class="admin-page-header">
<div>
    <a href="{{ route('staff.signatures.index') }}" class="es-back"><i class="fas fa-arrow-left" aria-hidden="true"></i> E-Signatures</a>
    <h1>{{ $sr->title }}</h1>
    <p>{{ $sr->reference }} · Sent by {{ $isSender ? 'you' : $sr->sender?->name }} on {{ $sr->created_at?->format('d M Y, H:i') }}@if($sr->due_date) · Complete by {{ $sr->due_date->format('d M Y') }}@endif</p>
</div>
<div class="admin-page-actions">
    <span class="status-chip es-status {{ $sr->status }}">{{ $sr->statusLabel() }}</span>
    @if($sr->isOverdue())<span class="status-chip es-chip-overdue">Overdue</span>@endif
    <a href="{{ route('staff.signatures.download', $sr) }}" class="btn btn-outline"><i class="fas fa-download" aria-hidden="true"></i> {{ $sr->status === 'completed' ? 'Signed PDF' : 'Current PDF' }}</a>
    <a href="{{ route('staff.signatures.certificate', $sr) }}" class="btn btn-outline"><i class="fas fa-certificate" aria-hidden="true"></i> Certificate</a>
</div>
</div>

@if(session('success'))<div class="alert alert-success" role="status">{{ session('success') }}</div>@endif
@if($errors->any())<div class="alert alert-danger" role="alert">{{ $errors->first() }}</div>@endif

@if($myTurn)
<div class="es-turn" role="status">
    <i class="fas fa-pen-nib" aria-hidden="true"></i>
    <div>
        <strong>It's your turn to {{ $verb }} this document.</strong>
        <span>@if($myFields) Read it, then create your signature. It goes in the {{ count($myFields) === 1 ? 'box' : count($myFields).' boxes' }} marked for you. @else Read it, create your signature, then tap “Place signature” and tap the page where it should go. @endif When you finish, it goes to {{ $sr->recipients->firstWhere('status', 'waiting')?->user?->name ?? 'nobody else: you are the last person to sign' }}.</span>
        @if(filled($sr->message) && ! $isSender)<span class="es-turn-message">“{{ $sr->message }}” — {{ $sr->sender?->name }}</span>@endif
    </div>
</div>
@elseif($sr->status === 'completed')
<div class="es-turn es-turn-done" role="status"><i class="fas fa-circle-check" aria-hidden="true"></i><div><strong>Everyone has signed.</strong><span>Download the signed PDF, and the certificate that records who signed, when, and the fingerprint of each version.</span></div></div>
@endif

<div class="es-layout">
<section class="admin-panel es-doc" aria-label="Document">
    <div class="es-doc-bar">
        <span><i class="fas fa-file-pdf" aria-hidden="true"></i> {{ $sr->original_name }} · version {{ $sr->current_version }}</span>
        <span class="es-zoom" role="group" aria-label="Zoom">
            <button type="button" class="btn btn-outline btn-sm" data-esign-zoom="-1" aria-label="Zoom out"><i class="fas fa-magnifying-glass-minus" aria-hidden="true"></i></button>
            <span data-esign-zoom-label>100%</span>
            <button type="button" class="btn btn-outline btn-sm" data-esign-zoom="1" aria-label="Zoom in"><i class="fas fa-magnifying-glass-plus" aria-hidden="true"></i></button>
        </span>
    </div>
    <div class="es-pages" data-esign-viewer
        data-document-url="{{ route('staff.signatures.document', $sr) }}"
        data-base-hash="{{ $sr->current_hash }}"
        data-other-fields="{{ json_encode($otherFields) }}"
        @if($myTurn)
        data-my-fields="{{ json_encode($myFields) }}"
        data-sign-url="{{ route('staff.signatures.sign', $sr) }}"
        data-csrf="{{ csrf_token() }}"
        data-signer-name="{{ auth()->user()->name }}"
        data-role-action="{{ $current->actionLabel() }}"
        data-reference="{{ $sr->reference }}"
        @endif>
        <p class="es-loading" data-esign-status><i class="fas fa-spinner fa-spin" aria-hidden="true"></i> Opening document…</p>
    </div>
</section>

<aside class="es-side">
    @if($myTurn)
    <section class="admin-panel es-signpad" aria-labelledby="es-sign-title" data-esign-pad>
        <h2 id="es-sign-title">Your signature</h2>
        <div class="es-pad-tabs" role="tablist">
            <button type="button" role="tab" class="es-pad-tab {{ $savedSignature ? '' : 'active' }}" data-esign-mode="draw" aria-selected="{{ $savedSignature ? 'false' : 'true' }}">Draw</button>
            <button type="button" role="tab" class="es-pad-tab" data-esign-mode="type" aria-selected="false">Type</button>
            @if($savedSignature)<button type="button" role="tab" class="es-pad-tab active" data-esign-mode="saved" aria-selected="true">Saved</button>@endif
        </div>
        <div class="es-pad-panel" data-esign-panel="draw" @if($savedSignature) hidden @endif>
            <canvas class="es-pad-canvas" width="600" height="200" data-esign-draw aria-label="Draw your signature here with your finger or mouse"></canvas>
            <button type="button" class="btn btn-outline btn-sm" data-esign-clear><i class="fas fa-eraser" aria-hidden="true"></i> Clear</button>
        </div>
        <div class="es-pad-panel" data-esign-panel="type" hidden>
            <label for="es-typed" class="visually-hidden">Type your name</label>
            <input id="es-typed" value="{{ auth()->user()->name }}" maxlength="60" data-esign-typed>
            <canvas class="es-pad-canvas" width="600" height="200" data-esign-typed-preview aria-hidden="true"></canvas>
        </div>
        @if($savedSignature)
        <div class="es-pad-panel" data-esign-panel="saved">
            <img src="{{ $savedSignature }}" alt="Your saved signature" class="es-saved" data-esign-saved>
        </div>
        @endif
        <label class="es-check"><input type="checkbox" data-esign-remember @checked(! $savedSignature)> <span>Save this signature for next time</span></label>

        @if($myFields)
        <button type="button" class="btn btn-outline es-wide" data-esign-show-field><i class="fas fa-location-crosshairs" aria-hidden="true"></i> Show me where I sign</button>
        @else
        <button type="button" class="btn btn-primary es-wide" data-esign-place><i class="fas fa-signature" aria-hidden="true"></i> Place signature</button>
        <p class="es-hint" data-esign-place-hint>Then tap the page where your signature goes. Drag it to move it, and use the corner to resize it. You can place it on more than one page.</p>
        @endif
        <ul class="es-placed" data-esign-placed aria-live="polite"></ul>
        <p class="es-auto-note" data-esign-auto-note role="status" hidden></p>

        <label for="es-comment">Comment (optional)</label>
        <textarea id="es-comment" rows="2" maxlength="1000" data-esign-comment placeholder="Shown to {{ $isSender ? 'everyone on the request' : $sr->sender?->name }}"></textarea>

        <p class="es-legal">By selecting “Finish and sign”, you agree that this electronic signature is your signature, and that it is recorded with your name, the time and your device's IP address.</p>
        <p class="es-error" role="alert" data-esign-error hidden></p>
        <button type="button" class="btn btn-primary es-wide" data-esign-finish disabled><i class="fas fa-check" aria-hidden="true"></i> Finish and sign</button>

        <details class="es-decline">
            <summary>{{ $current->role === 'reviewer' ? 'Return for changes' : 'Decline to sign' }}</summary>
            <form method="POST" action="{{ route('staff.signatures.decline', $sr) }}">
                @csrf
                <label for="es-reason">Reason *</label>
                <textarea id="es-reason" name="reason" rows="3" maxlength="1000" required placeholder="{{ $current->role === 'reviewer' ? 'What needs to change before you can sign?' : 'Why are you declining?' }}"></textarea>
                <button class="btn btn-outline es-wide es-danger" type="submit">{{ $current->role === 'reviewer' ? 'Return to '.$sr->sender?->name : 'Decline' }}</button>
            </form>
        </details>
    </section>
    @endif

    <section class="admin-panel" aria-labelledby="es-people-title">
        <h2 id="es-people-title">Signing order <small>{{ $signedCount }} of {{ $sr->recipients->count() }} signed</small></h2>
        <ol class="es-steps">
        @foreach($sr->recipients as $recipient)
            <li class="es-step-item es-step-{{ $recipient->status }}">
                <span class="es-step-dot" aria-hidden="true">
                    <i class="fas {{ match($recipient->status) { 'signed' => 'fa-check', 'declined' => 'fa-xmark', 'pending' => 'fa-pen', 'skipped' => 'fa-minus', default => 'fa-hourglass' } }}"></i>
                </span>
                <span class="es-step-copy">
                    <strong>{{ $recipient->user?->name }}{{ (int) $recipient->user_id === (int) auth()->id() ? ' (you)' : '' }}</strong>
                    <small>{{ $recipient->roleLabel() }} · {{ $recipient->statusLabel() }}@if($recipient->acted_at) · {{ $recipient->acted_at->format('d M Y, H:i') }}@elseif($recipient->status === 'pending' && $recipient->viewed_at) · opened {{ $recipient->viewed_at->diffForHumans() }}@endif</small>
                    @if($recipient->comment)<span class="es-step-comment">“{{ $recipient->comment }}”</span>@endif
                </span>
            </li>
        @endforeach
        </ol>

        @if($isSender && $sr->isOpen())
        <div class="es-sender-actions">
            @if($canRemind)
            <form method="POST" action="{{ route('staff.signatures.remind', $sr) }}">@csrf<button class="btn btn-outline btn-sm" type="submit"><i class="fas fa-bell" aria-hidden="true"></i> Remind {{ $current?->user?->name }}</button></form>
            @elseif($current && (int) $current->user_id !== (int) auth()->id())
            <span class="es-hint">Reminder sent {{ $sr->last_reminded_at?->diffForHumans() }}. You can send another after an hour.</span>
            @endif
            <details class="es-decline">
                <summary>Cancel this request</summary>
                <form method="POST" action="{{ route('staff.signatures.cancel', $sr) }}">
                    @csrf
                    <label for="es-cancel-reason">Reason (shared with the people it was sent to)</label>
                    <textarea id="es-cancel-reason" name="reason" rows="2" maxlength="1000"></textarea>
                    <button class="btn btn-outline btn-sm es-danger" type="submit">Cancel request</button>
                </form>
            </details>
        </div>
        @endif
    </section>

    @if(filled($sr->message))
    <section class="admin-panel"><h2>Message</h2><p class="es-message">{!! nl2br(e($sr->message)) !!}</p></section>
    @endif

    <section class="admin-panel" aria-labelledby="es-activity-title">
        <h2 id="es-activity-title">Activity</h2>
        <ul class="es-activity">
        @foreach($sr->events->reverse() as $event)
            <li>
                <strong>{{ $event->user?->name ?? 'System' }}</strong> {{ lcfirst($event->description) }}
                <small>{{ $event->created_at?->format('d M Y, H:i') }}@if($event->ip_address) · IP {{ $event->ip_address }}@endif @if($event->document_hash) · <span title="SHA-256 fingerprint of the document at this step">#{{ substr($event->document_hash, 0, 12) }}</span>@endif</small>
            </li>
        @endforeach
        </ul>
        <p class="es-hint"><a href="{{ route('staff.signatures.original', $sr) }}"><i class="fas fa-file-arrow-down" aria-hidden="true"></i> Download the original, unsigned PDF</a></p>
    </section>

    @if($savedSignature)
    <div class="es-forget">
        <a href="{{ route('admin.profile.edit') }}#signature">Change my saved signature</a>
        <form method="POST" action="{{ route('staff.signatures.saved-signature.destroy') }}">@csrf @method('DELETE')<button class="btn-link" type="submit">Remove it</button></form>
    </div>
    @endif
</aside>
</div>

@include('staff.signatures.partials.styles')
@vite('resources/js/esign.js')
@endsection
