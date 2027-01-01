@extends('layouts.admin')
@section('title','Complaints Inbox | ElevateHer360')
@section('content')
@php($chip = ['submitted' => 'pending', 'in_review' => 'in_progress', 'resolved' => 'approved', 'closed' => 'cancelled'])
<style>
.cp-card{border:1px solid var(--ad-border,#e4e7ec);border-radius:12px;padding:14px 16px;background:#fff;margin-bottom:10px}
.cp-top{display:flex;justify-content:space-between;gap:10px;align-items:flex-start}
.cp-top h3{margin:0;font-size:1rem}
.cp-meta{color:#667085;font-size:.8rem;margin:4px 0 8px}
.cp-details{white-space:pre-line;color:#344054;font-size:.9rem;margin:0}
.cp-response{margin-top:10px;padding:10px 12px;border-radius:8px;background:#eff8ff;color:#175cd3;font-size:.88rem;white-space:pre-line}
</style>
<div class="admin-page-header"><div><span class="admin-eyebrow">Approvals & Queues</span><h1>Complaints Inbox</h1><p>Staff complaints addressed to {{ collect($recipients)->map(fn ($r) => 'the '.\App\Models\StaffComplaint::RECIPIENTS[$r])->join(' and ') }}. Treat them in confidence.</p></div>
<div class="admin-page-actions"><a href="{{ route('staff.complaints.index') }}" class="btn btn-outline"><i class="fas fa-comment-dots"></i> My complaints</a></div></div>
@if($errors->any())<div class="alert alert-danger" role="alert">{{ $errors->first() }}</div>@endif

<div class="admin-panel">
<nav class="admin-tab-nav" aria-label="Filter complaints">
@foreach(['open' => 'Open ('.$openCount.')', 'resolved' => 'Resolved', 'closed' => 'Closed', 'all' => 'All'] as $key => $label)
    <a href="{{ route('staff.complaints.inbox', ['status' => $key]) }}" class="admin-tab-button {{ $status === $key ? 'active' : '' }}" style="text-decoration:none">{{ $label }}</a>
@endforeach
</nav>
@forelse($complaints as $c)
    <article class="cp-card">
        <div class="cp-top"><h3>{{ $c->subject }}</h3><span class="status-chip {{ $chip[$c->status] ?? $c->status }}">{{ $c->statusLabel() }}</span></div>
        <p class="cp-meta">{{ $c->reference }} · From <strong>{{ $c->user?->name }}</strong> ({{ $c->user?->email }}) · To the {{ $c->recipientLabel() }} · {{ $c->category }} · {{ $c->created_at->format('d M Y H:i') }}@if($c->attachment_path) · <a href="{{ route('staff.complaints.attachment', $c) }}" target="_blank" rel="noopener"><i class="fas fa-paperclip"></i> Document</a>@include('partials.more-files', ['record' => $c, 'url' => route('staff.complaints.attachment', $c)])@endif</p>
        <p class="cp-details">{{ $c->details }}</p>
        @if($c->response)<div class="cp-response"><strong>Response{{ $c->responder ? ' from '.$c->responder->name : '' }}{{ $c->responded_at ? ' · '.$c->responded_at->format('d M Y') : '' }}:</strong>
{{ $c->response }}</div>@endif
        <div style="margin-top:10px"><button type="button" class="btn btn-outline btn-sm" data-modal-open="respond{{ $c->id }}"><i class="fas fa-reply"></i> Respond / update</button></div>
    </article>
    <div class="eh-modal" id="respond{{ $c->id }}" aria-hidden="true"><div class="eh-modal-dialog"><div class="eh-modal-header"><div><h2>Respond to {{ $c->reference }}</h2><p>{{ $c->user?->name }} · {{ $c->subject }}</p></div><button type="button" class="eh-modal-close" data-modal-close aria-label="Close"><i class="fas fa-xmark"></i></button></div>
        <form method="POST" action="{{ route('staff.complaints.respond', $c) }}">@csrf @method('PUT')
            <div class="eh-modal-body"><div class="modal-grid">
                <div class="form-group full"><label for="cr-s{{ $c->id }}">Status *</label><select id="cr-s{{ $c->id }}" name="status">@foreach(\App\Models\StaffComplaint::STATUSES as $key => $label)<option value="{{ $key }}" @selected($c->status === $key || ($c->status === 'submitted' && $key === 'in_review'))>{{ $label }}</option>@endforeach</select></div>
                <div class="form-group full"><label for="cr-r{{ $c->id }}">Response to the staff member</label><textarea id="cr-r{{ $c->id }}" name="response" rows="5" maxlength="10000" placeholder="Required when resolving or closing.">{{ $c->response }}</textarea><small class="form-hint">They're notified in the app and by email.</small></div>
            </div></div>
            <div class="eh-modal-footer"><button type="button" class="btn btn-outline" data-modal-close>Cancel</button><button class="btn btn-primary">Save and notify</button></div>
        </form></div></div>
@empty
    <div class="admin-empty">No complaints here.</div>
@endforelse
</div>
@endsection
