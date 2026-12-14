@extends('layouts.admin')
@section('title','Exit Clearances | ElevateHer360')
@section('content')
<style>
.xc-card{border:1px solid var(--ad-border,#e4e7ec);border-left:4px solid #b54708;border-radius:12px;padding:16px;background:#fff;margin-bottom:12px}
.xc-card.is-held{border-left-color:#b42318}
.xc-card h3{margin:0 0 4px;font-size:1.05rem}
.xc-meta{color:#475467;font-size:.88rem;margin:0 0 10px}
.xc-steps{display:flex;flex-wrap:wrap;gap:4px;margin:0 0 12px}
.xc-steps span{font-size:.72rem;padding:3px 8px;border-radius:999px;background:#f2f4f7;color:#475467}
.xc-steps span.done{background:#ecfdf3;color:#067647}
.xc-steps span.now{background:#fffaeb;color:#b54708;font-weight:700}
.xc-check{display:flex;align-items:flex-start;gap:8px;font-weight:500;margin:0}
.xc-check input{width:auto!important;margin-top:3px}
.xc-actions{display:flex;flex-wrap:wrap;gap:8px;margin-top:12px}
</style>
<div class="admin-page-header"><div><span class="admin-eyebrow">My Work</span><h1>Exit Clearances</h1><p>When a staff member leaves, each department signs their clearance in turn. Check nothing is outstanding for your department, then sign to pass it on.</p></div></div>
@if($errors->any())<div class="alert alert-danger" role="alert">{{ $errors->first() }}</div>@endif

<div class="admin-panel">
    <h2 style="margin-top:0">Waiting for your signature @if($toSign->count())<span class="status-chip pending">{{ $toSign->count() }}</span>@endif</h2>
    @forelse($toSign as $c)
        @php($exit = $c->staffExit)
        <article class="xc-card {{ $c->status === 'blocked' ? 'is-held' : '' }}">
            <h3>{{ $exit->employee?->user?->name ?? 'Staff member' }} <small style="font-weight:400;color:#667085">· {{ $c->clearance_area }}</small></h3>
            <p class="xc-meta">{{ ucfirst(str_replace('_', ' ', $exit->exit_type)) }} · Last working day {{ $exit->last_working_date?->format('l j F Y') ?? 'to be confirmed' }}</p>
            <div class="xc-steps">@foreach($exit->clearances as $s)<span class="{{ $s->status === 'cleared' ? 'done' : ($s->id === $c->id ? 'now' : '') }}">{{ $s->clearance_area }}{{ $s->status === 'cleared' ? ' ✓' : '' }}</span>@endforeach</div>
            @if($c->status === 'blocked')<div class="alert alert-danger" role="alert" style="margin-bottom:10px">On hold: {{ $c->remarks }}</div>@endif
            <form method="POST" action="{{ route('staff.exit-clearances.sign', $c) }}">@csrf
                <div class="modal-grid">
                    <div class="form-group"><label for="xs-n{{ $c->id }}">Sign with your full name *</label><input id="xs-n{{ $c->id }}" name="signed_name" required maxlength="190" value="{{ old('signed_name', auth()->user()->name) }}"></div>
                    <div class="form-group"><label for="xs-r{{ $c->id }}">Remarks</label><input id="xs-r{{ $c->id }}" name="remarks" maxlength="2000" placeholder="Optional"></div>
                    <div class="form-group full"><label class="xc-check"><input type="checkbox" name="confirm" value="1" required> <span>I confirm nothing is outstanding from {{ $c->clearance_area }} (equipment, money, documents or work handed over).</span></label></div>
                </div>
                <div class="xc-actions">
                    <button class="btn btn-primary"><i class="fas fa-signature"></i> Sign and send to next</button>
                    <button type="button" class="btn btn-outline" data-modal-open="flag{{ $c->id }}"><i class="fas fa-circle-pause"></i> Something is outstanding</button>
                </div>
            </form>
        </article>
        <div class="eh-modal" id="flag{{ $c->id }}" aria-hidden="true"><div class="eh-modal-dialog"><div class="eh-modal-header"><div><h2>Put clearance on hold</h2><p>{{ $exit->employee?->user?->name }} · {{ $c->clearance_area }}</p></div><button type="button" class="eh-modal-close" data-modal-close aria-label="Close"><i class="fas fa-xmark"></i></button></div>
            <form method="POST" action="{{ route('staff.exit-clearances.flag', $c) }}">@csrf
                <div class="eh-modal-body"><div class="form-group"><label for="xf{{ $c->id }}">What is outstanding? *</label><textarea id="xf{{ $c->id }}" name="issue" required maxlength="2000" rows="4" placeholder="e.g. Laptop and office keys not yet returned"></textarea><small class="form-hint">HR and the staff member are told. Sign the clearance once it's sorted.</small></div></div>
                <div class="eh-modal-footer"><button type="button" class="btn btn-outline" data-modal-close>Cancel</button><button class="btn btn-primary">Put on hold</button></div>
            </form></div></div>
    @empty
        <div class="admin-empty">Nothing is waiting for you.</div>
    @endforelse
</div>

@if($upcoming->isNotEmpty())
<div class="admin-panel">
    <h2 style="margin-top:0">Coming to you</h2>
    <p class="admin-cell-hint">You'll be notified when it's your turn.</p>
    <div class="admin-table-wrap"><table class="admin-table"><thead><tr><th>Staff member</th><th>Your step</th><th>Now with</th><th>Last working day</th></tr></thead><tbody>
    @foreach($upcoming as $c)
        <tr><td><strong>{{ $c->staffExit->employee?->user?->name }}</strong></td><td>{{ $c->clearance_area }}</td><td>{{ $c->staffExit->currentClearance()?->clearance_area ?? '-' }}</td><td>{{ $c->staffExit->last_working_date?->format('d M Y') }}</td></tr>
    @endforeach
    </tbody></table></div>
</div>
@endif

<div class="admin-panel">
    <h2 style="margin-top:0">Signed by you</h2>
    <div class="admin-table-wrap"><table class="admin-table"><thead><tr><th>Staff member</th><th>Step</th><th>Signed</th><th>Remarks</th></tr></thead><tbody>
    @forelse($signed as $c)
        <tr><td><strong>{{ $c->staffExit?->employee?->user?->name }}</strong></td><td>{{ $c->clearance_area }}</td><td>{{ $c->cleared_at?->format('d M Y H:i') }}<small class="admin-cell-hint">as {{ $c->signed_name }}</small></td><td>{{ $c->remarks ?: '-' }}</td></tr>
    @empty
        <tr><td colspan="4"><div class="admin-empty">You haven't signed any exit clearances yet.</div></td></tr>
    @endforelse
    </tbody></table></div>
</div>
@endsection
