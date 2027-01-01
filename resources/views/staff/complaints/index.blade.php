@extends('layouts.admin')
@section('title','My Complaints | ElevateHer360')
@section('content')
@php($chip = ['submitted' => 'pending', 'in_review' => 'in_progress', 'resolved' => 'approved', 'closed' => 'cancelled'])
<style>
.cp-card{border:1px solid var(--ad-border,#e4e7ec);border-radius:12px;padding:14px 16px;background:#fff;margin-bottom:10px}
.cp-top{display:flex;justify-content:space-between;gap:10px;align-items:flex-start}
.cp-top h3{margin:0;font-size:1rem}
.cp-meta{color:#667085;font-size:.8rem;margin:4px 0 8px}
.cp-details{white-space:pre-line;color:#344054;font-size:.9rem;margin:0}
.cp-response{margin-top:10px;padding:10px 12px;border-radius:8px;background:#eff8ff;color:#175cd3;font-size:.88rem;white-space:pre-line}
.cp-private{display:flex;gap:10px;align-items:flex-start;padding:10px 12px;border-radius:8px;background:#f9fafb;color:#475467;font-size:.85rem;margin-bottom:12px}
</style>
<div class="admin-page-header"><div><span class="admin-eyebrow">My Work</span><h1>My Complaints</h1><p>Raise a concern with HR or the Executive Director, in confidence, and follow its progress.</p></div>
<div class="admin-page-actions">@if($canHandle)<a href="{{ route('staff.complaints.inbox') }}" class="btn btn-outline"><i class="fas fa-inbox"></i> Complaints inbox</a>@endif<button type="button" class="btn btn-primary" data-modal-open="newComplaint"><i class="fas fa-plus"></i> New complaint</button></div></div>

<div class="admin-panel">
@forelse($complaints as $c)
    <article class="cp-card">
        <div class="cp-top"><h3>{{ $c->subject }}</h3><span class="status-chip {{ $chip[$c->status] ?? $c->status }}">{{ $c->statusLabel() }}</span></div>
        <p class="cp-meta">{{ $c->reference }} · To the {{ $c->recipientLabel() }} · {{ $c->category }} · {{ $c->created_at->format('d M Y') }}@if($c->attachment_path) · <a href="{{ route('staff.complaints.attachment', $c) }}" target="_blank" rel="noopener"><i class="fas fa-paperclip"></i> Document</a>@include('partials.more-files', ['record' => $c, 'url' => route('staff.complaints.attachment', $c)])@endif</p>
        <p class="cp-details">{{ $c->details }}</p>
        @if($c->response)<div class="cp-response"><strong>Response{{ $c->responder ? ' from '.$c->responder->name : '' }}{{ $c->responded_at ? ' · '.$c->responded_at->format('d M Y') : '' }}:</strong>
{{ $c->response }}</div>@endif
    </article>
@empty
    <div class="admin-empty">You haven't raised any complaints.</div>
@endforelse
</div>

<div class="eh-modal" id="newComplaint" aria-hidden="true" @if($errors->any()) data-modal-autoopen @endif><div class="eh-modal-dialog eh-modal-lg">
<div class="eh-modal-header"><div><h2>New complaint</h2><p>Only the people you send it to can read it.</p></div><button type="button" class="eh-modal-close" data-modal-close aria-label="Close"><i class="fas fa-xmark"></i></button></div>
<form method="POST" action="{{ route('staff.complaints.store') }}" enctype="multipart/form-data">@csrf
<div class="eh-modal-body">
    @if($errors->any())<div class="alert alert-danger" role="alert">{{ $errors->first() }}</div>@endif
    <div class="cp-private"><i class="fas fa-lock" aria-hidden="true" style="margin-top:3px"></i><span>A complaint to <strong>HR</strong> is read by the HR team. A complaint to the <strong>Executive Director</strong> is read only by them, not by HR. You'll be told when they respond.</span></div>
    <div class="modal-grid">
        <div class="form-group"><label for="cp-to">Send to *</label><select id="cp-to" name="recipient" required>@foreach(\App\Models\StaffComplaint::RECIPIENTS as $key => $label)<option value="{{ $key }}" @selected(old('recipient') === $key)>{{ $label }}</option>@endforeach</select></div>
        <div class="form-group"><label for="cp-cat">Category *</label><select id="cp-cat" name="category" required><option value="">Choose a category</option>@foreach(\App\Models\StaffComplaint::CATEGORIES as $cat)<option value="{{ $cat }}" @selected(old('category') === $cat)>{{ $cat }}</option>@endforeach</select></div>
        <div class="form-group full"><label for="cp-sub">Subject *</label><input id="cp-sub" name="subject" required maxlength="190" value="{{ old('subject') }}" placeholder="A short summary"></div>
        <div class="form-group full"><label for="cp-det">What happened? *</label><textarea id="cp-det" name="details" required maxlength="10000" rows="7" placeholder="Include what happened, when and where, who was involved, and any witnesses.">{{ old('details') }}</textarea></div>
        <div class="form-group full"><label for="cp-doc">Supporting documents</label><x-many-files name="attachment" id="cp-doc" accept=".pdf,.jpg,.jpeg,.png,.doc,.docx" /><small class="form-hint">Optional. You can choose several files: PDF, Word or image, up to 10 MB each.</small></div>
    </div>
</div>
<div class="eh-modal-footer"><button type="button" class="btn btn-outline" data-modal-close>Cancel</button><button class="btn btn-primary"><i class="fas fa-paper-plane"></i> Send complaint</button></div>
</form></div></div>
@endsection
