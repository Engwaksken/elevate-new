@extends('layouts.admin')
@section('title','Report a safeguarding concern | ElevateHer360')
@section('content')
@php $SG = \App\Models\SafeguardingCase::class; @endphp
<div class="admin-page-header"><div><span class="admin-eyebrow">Safeguarding</span><h1>Report a safeguarding concern</h1><p>If you think someone is being harmed, or is at risk of harm, tell us. Only the safeguarding team ({{ $handlers->pluck('name')->join(', ') ?: 'administrators' }}) can read what you write.</p></div>
@if(\App\Support\SafeguardingAccess::handles(auth()->user()))<div class="admin-page-actions"><a href="{{ route('admin.safeguarding.dashboard') }}" class="btn btn-outline"><i class="fas fa-shield-heart" aria-hidden="true"></i> Safeguarding dashboard</a></div>@endif</div>
<div class="icm-notice" role="note" style="margin-bottom:16px"><span><i class="fas fa-circle-exclamation" aria-hidden="true"></i> If someone is in immediate danger, call the police or emergency services first, then report it here. Do not investigate yourself or confront the person you are worried about.</span></div>
<form method="POST" action="{{ route('admin.safeguarding.store') }}" class="admin-panel">@csrf
    @if($errors->any())<div class="alert alert-danger" role="alert">{{ $errors->first() }}</div>@endif
    <div class="modal-grid">
        <div class="form-group"><label for="sg-category">What kind of concern *</label><select id="sg-category" name="category" required><option value="">Choose...</option>@foreach($SG::CATEGORIES as $c)<option @selected(old('category') === $c)>{{ $c }}</option>@endforeach</select></div>
        <div class="form-group"><label for="sg-about">Who it concerns *</label><select id="sg-about" name="about" required><option value="">Choose...</option>@foreach($SG::ABOUT as $c)<option @selected(old('about') === $c)>{{ $c }}</option>@endforeach</select></div>
        <div class="form-group"><label for="sg-name">Name of the person at risk</label><input id="sg-name" name="affected_name" value="{{ old('affected_name') }}" maxlength="255"><small class="form-hint">If you know it. It is stored encrypted.</small></div>
        <div class="form-group"><label for="sg-risk">How urgent is it *</label><select id="sg-risk" name="risk_level" required>@foreach($SG::RISKS as $r)<option @selected(old('risk_level', 'Medium') === $r)>{{ $r }}</option>@endforeach</select><small class="form-hint">Critical: someone may be harmed in the next day.</small></div>
        <div class="form-group"><label for="sg-date">When it happened</label><input id="sg-date" type="date" name="occurred_on" value="{{ old('occurred_on') }}" max="{{ today()->toDateString() }}"></div>
        <div class="form-group"><label for="sg-place">Where</label><input id="sg-place" name="location" value="{{ old('location') }}" maxlength="255"></div>
        <div class="form-group full"><label for="sg-details">What happened, or what worries you *</label><textarea id="sg-details" name="details" rows="8" required minlength="10" maxlength="20000" placeholder="What you saw, heard or were told, in the words used if you can. Who was involved and whether it is still happening.">{{ old('details') }}</textarea></div>
        <div class="form-group full"><label for="sg-action">What has been done so far</label><textarea id="sg-action" name="immediate_action" rows="3" maxlength="5000" placeholder="For example: the child was taken home by a parent, or the police were called.">{{ old('immediate_action') }}</textarea></div>
    </div>
    <div style="display:flex;justify-content:flex-end"><button class="btn btn-primary"><i class="fas fa-paper-plane" aria-hidden="true"></i> Send to the safeguarding team</button></div>
</form>
<section class="admin-panel executive-section">
    <div class="admin-panel-head"><div><h2>Concerns you reported</h2><p>You can see where each one stands. What the team writes about it stays with them.</p></div></div>
    <div class="admin-table-wrap"><table class="admin-table"><thead><tr><th>Reference</th><th>Kind</th><th>Reported</th><th>Status</th></tr></thead><tbody>
    @forelse($mine as $c)
    <tr><td><strong>{{ $c->reference }}</strong></td><td>{{ $c->category }}</td><td>{{ $c->created_at->format('d M Y') }}</td><td><span class="status-chip" style="{{ $SG::statusStyle($c->status) }}">{{ $c->statusLabel() }}</span></td></tr>
    @empty<tr><td colspan="4"><div class="admin-empty">You have not reported a concern.</div></td></tr>@endforelse
    </tbody></table></div>
</section>
@endsection
