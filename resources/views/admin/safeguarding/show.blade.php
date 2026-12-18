@extends('layouts.admin')
@section('title', $case->reference.' | Safeguarding')
@section('content')
@php $SG = \App\Models\SafeguardingCase::class; @endphp
@include('admin.safeguarding._nav')
<div class="admin-page-header"><div><span class="admin-eyebrow">Safeguarding case</span><h1>{{ $case->reference }} · {{ $case->category }}</h1><p>Reported {{ $case->created_at->format('d M Y, H:i') }} by {{ $case->reporter?->name ?? 'a former member of staff' }}.
    <span class="status-chip" style="{{ $SG::riskStyle($case->risk_level) }}">{{ $case->risk_level }}</span> <span class="status-chip" style="{{ $SG::statusStyle($case->status) }}">{{ $case->statusLabel() }}</span></p></div>
<div class="admin-page-actions"><a href="{{ route('admin.safeguarding.cases.index') }}" class="btn btn-outline">All cases</a></div></div>
<div class="od-split">
    <section class="admin-panel">
        <div class="admin-panel-head"><div><h2>What was reported</h2></div></div>
        <ul>
            <li><span>Concerns</span><strong>{{ $case->about }}{{ $case->affected_name ? ': '.$case->affected_name : '' }}</strong></li>
            <li><span>When</span><strong>{{ $case->occurred_on?->format('d M Y') ?? 'Not given' }}</strong></li>
            <li><span>Where</span><strong>{{ $case->location ?: 'Not given' }}</strong></li>
            <li><span>Reported by</span><strong>{{ $case->reporter?->name ?? '-' }}@if($case->reporter?->email)<small class="admin-cell-hint">{{ $case->reporter->email }}</small>@endif</strong></li>
            @if($case->referred_to)<li><span>Referred to</span><strong>{{ $case->referred_to }}</strong></li>@endif
        </ul>
        <h3 style="font-size:.95rem;margin:14px 0 6px">Details</h3>
        <p style="white-space:pre-line;margin:0">{{ $case->details }}</p>
        @if($case->immediate_action)<h3 style="font-size:.95rem;margin:14px 0 6px">Done so far, at the time of reporting</h3><p style="white-space:pre-line;margin:0">{{ $case->immediate_action }}</p>@endif
        @if($case->outcome)<h3 style="font-size:.95rem;margin:14px 0 6px">Outcome</h3><p style="white-space:pre-line;margin:0">{{ $case->outcome }}</p>@endif
    </section>
    <form method="POST" action="{{ route('admin.safeguarding.cases.update', $case) }}" class="admin-panel">@csrf @method('PUT')
        <div class="admin-panel-head"><div><h2>Next step</h2><p>Each save is kept in the history below.</p></div></div>
        @if($errors->any())<div class="alert alert-danger" role="alert">{{ $errors->first() }}</div>@endif
        <div class="modal-grid">
            <div class="form-group"><label for="sc-status">Status</label><select id="sc-status" name="status">@foreach($SG::STATUSES as $key => $label)<option value="{{ $key }}" @selected(old('status', $case->status) === $key)>{{ $label }}</option>@endforeach</select></div>
            <div class="form-group"><label for="sc-risk">Urgency</label><select id="sc-risk" name="risk_level">@foreach($SG::RISKS as $r)<option @selected(old('risk_level', $case->risk_level) === $r)>{{ $r }}</option>@endforeach</select></div>
            <div class="form-group"><label for="sc-handler">Case handler</label><select id="sc-handler" name="handler_user_id"><option value="">Not assigned</option>@foreach($handlers->concat(collect([$case->handler])->filter())->unique('id') as $h)<option value="{{ $h->id }}" @selected((int) old('handler_user_id', $case->handler_user_id) === (int) $h->id)>{{ $h->name }}</option>@endforeach</select></div>
            <div class="form-group"><label for="sc-review">Next review</label><input id="sc-review" type="date" name="next_review_date" value="{{ old('next_review_date', $case->next_review_date?->toDateString()) }}"></div>
            <div class="form-group full"><label for="sc-ref">Referred to</label><input id="sc-ref" name="referred_to" value="{{ old('referred_to', $case->referred_to) }}" maxlength="255" placeholder="e.g. Police, probation and social welfare office, health facility"></div>
            <div class="form-group full"><label for="sc-note">Note</label><textarea id="sc-note" name="note" rows="4" maxlength="10000" placeholder="What was done, who was spoken to, what was decided.">{{ old('note') }}</textarea></div>
            <div class="form-group full"><label for="sc-outcome">Outcome</label><textarea id="sc-outcome" name="outcome" rows="3" maxlength="10000" placeholder="Needed to close the case.">{{ old('outcome', $case->outcome) }}</textarea></div>
        </div>
        <div style="display:flex;justify-content:flex-end"><button class="btn btn-primary">Save</button></div>
    </form>
</div>
<section class="admin-panel executive-section">
    <div class="admin-panel-head"><div><h2>History</h2></div></div>
    <ul style="list-style:none;margin:0;padding:0">
    @foreach($case->notes as $n)
        <li style="padding:10px 0;border-bottom:1px solid #eaecf0"><strong>{{ $n->author?->name ?? 'Someone' }}</strong> <small class="admin-cell-hint" style="display:inline">{{ $n->created_at->format('d M Y, H:i') }}</small>
            @if($n->status_to)<div><span class="status-chip" style="{{ $SG::statusStyle($n->status_to) }}">{{ $n->status_from ? ($SG::STATUSES[$n->status_from] ?? $n->status_from).' → ' : '' }}{{ $SG::STATUSES[$n->status_to] ?? $n->status_to }}</span></div>@endif
            @if($n->note)<div style="white-space:pre-line;margin-top:4px">{{ $n->note }}</div>@endif
        </li>
    @endforeach
    </ul>
</section>
@include('admin.operations._style')
@endsection
