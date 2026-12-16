@extends('layouts.admin')
@section('title',$policy->title.' | My HR')
@section('content')
@php
    $isPdf = $policy->file_name && str_ends_with(strtolower($policy->file_name), '.pdf');
    $canSign = $assignment && $policy->is_active && $policy->requires_acknowledgement && $assignment->status !== 'approved';
    $statement = 'I have read and understood the '.$policy->title.($policy->version ? ' (version '.$policy->version.')' : '').' and agree to comply with it.';
@endphp
<div class="admin-page-header">
    <div>
        <span class="admin-eyebrow"><a href="{{ route('staff.hr.index') }}">My HR</a></span>
        <h1>{{ $policy->title }}</h1>
        <p>{{ collect([$policy->category, $policy->version ? 'Version '.$policy->version : null, $policy->effective_date ? 'Effective '.$policy->effective_date->format('d M Y') : null])->filter()->join(' · ') }}</p>
    </div>
    <div class="admin-page-actions">
        @if($policy->file_path)<a href="{{ route('staff.hr.policies.file', [$policy, 'download' => 1]) }}" class="btn btn-outline"><i class="fas fa-file-arrow-down" aria-hidden="true"></i> Download</a>@endif
        @if($canSign && $assignment->status !== 'submitted')<a href="#sign" class="btn btn-primary"><i class="fas fa-signature" aria-hidden="true"></i> Sign</a>@endif
    </div>
</div>

@if($errors->any())<div class="alert alert-danger" role="alert">{{ $errors->first() }}</div>@endif
@if($assignment && $policy->requires_acknowledgement)
    @if($assignment->status === 'approved')
        <div class="alert alert-success" role="status">{{ $assignment->signed_path ? 'HR approved your signed copy' : 'You acknowledged this policy' }} on {{ ($assignment->reviewed_at ?? $assignment->acknowledged_at)?->format('d M Y') }}.@if($assignment->signed_path) <a href="{{ route('staff.hr.policies.signed', $policy) }}">Download it</a>@endif</div>
    @elseif($assignment->status === 'submitted')
        <div class="alert alert-info" role="status">You signed on {{ $assignment->acknowledged_at?->format('d M Y, H:i') }}. HR is checking your copy. <a href="{{ route('staff.hr.policies.signed', $policy) }}">Download it</a></div>
    @elseif($assignment->status === 'returned')
        <div class="alert alert-warning" role="status"><strong>HR asked you to sign again:</strong> {{ $assignment->review_note }}</div>
    @endif
@endif

@if($policy->summary)<div class="admin-panel"><strong>Summary</strong><p style="margin:4px 0 0">{{ $policy->summary }}</p></div>@endif

@if($policy->file_path)
<div class="admin-panel">
    @if($isPdf)
        <iframe src="{{ route('staff.hr.policies.file', $policy) }}" title="{{ $policy->title }}" style="width:100%;height:75vh;border:1px solid var(--ad-border,#e3e5ea);border-radius:8px"></iframe>
    @else
        <p>This policy is a Word document. <a href="{{ route('staff.hr.policies.file', [$policy, 'download' => 1]) }}">Download {{ $policy->file_name }}</a> to read it.</p>
    @endif
</div>
@endif

@if($policy->body)
<div class="admin-panel" data-no-collapse><div style="white-space:pre-line;max-width:80ch">{{ $policy->body }}</div></div>
@endif

@if($canSign)
<div id="sign" style="margin-top:16px;display:grid;grid-template-columns:repeat(auto-fit,minmax(min(340px,100%),1fr));gap:16px;align-items:start">
    <form method="POST" action="{{ route('staff.hr.policies.sign', $policy) }}" class="admin-panel" style="margin:0" data-no-collapse>@csrf
        <input type="hidden" name="method" value="screen">
        <h2 style="margin-top:0;font-size:1.05rem">{{ $assignment->status === 'submitted' ? 'Replace your signature' : 'Sign on screen' }}</h2>
        @php $useSaved = $savedSignature && old('signature_source', 'saved') === 'saved'; @endphp
        <div data-sig-form>
            @if($savedSignature)
                <div class="eh-sig-current"><img src="{{ $savedSignature }}" alt="Your saved signature">
                    <div>
                        <label class="modal-check"><input type="radio" name="signature_source" value="saved" data-sig-source @checked($useSaved)> <span>Use my saved signature</span></label>
                        <label class="modal-check"><input type="radio" name="signature_source" value="new" data-sig-source @checked(! $useSaved)> <span>Use a different signature</span></label>
                    </div></div>
            @endif
            <div data-sig-new @if($useSaved) hidden @endif>
                @include('partials.signature-pad')
                <label class="modal-check" style="margin-top:10px"><input type="checkbox" name="remember_signature" value="1" @checked(! $savedSignature)> <span>Save this signature to my profile for next time</span></label>
            </div>
        </div>
        <label class="modal-check" style="margin:12px 0"><input type="checkbox" name="confirm" value="1" required> <span>{{ $statement }}</span></label>
        <button class="btn btn-primary">Sign and send to HR</button>
    </form>

    <form method="POST" action="{{ route('staff.hr.policies.sign', $policy) }}" enctype="multipart/form-data" class="admin-panel" style="margin:0" data-no-collapse>@csrf
        <input type="hidden" name="method" value="upload">
        <h2 style="margin-top:0;font-size:1.05rem">Or upload a signed copy</h2>
        <p class="form-hint">{{ $policy->file_path ? 'Download the policy, sign it' : 'Print this page, sign it' }}, then upload a scan or a clear photo.</p>
        <div class="form-group"><label for="signed-file">Signed copy *</label><input id="signed-file" type="file" name="signed_file" required accept=".pdf,.doc,.docx,.jpg,.jpeg,.png"><small class="form-hint">PDF, Word, JPG or PNG, up to 20 MB.</small></div>
        <label class="modal-check" style="margin:12px 0"><input type="checkbox" name="confirm" value="1" required> <span>{{ $statement }}</span></label>
        <button class="btn btn-primary">Upload and send to HR</button>
    </form>
</div>
@endif
@endsection
