@extends('layouts.admin')
@section('title','Email Imported Participants | ElevateHer360 Administration')
@section('content')
@php
    $states = ['draft' => ['Not started', 'draft'], 'sending' => ['Sending', 'active'], 'paused' => ['Paused', 'pending'], 'finished' => ['Finished', 'approved']];
    [$stateLabel, $stateChip] = $states[$announcement->status];
    $sending = $announcement->status === 'sending';
    $days = (int) ceil($stats['waiting'] / max(1, $announcement->per_day));
@endphp
<div class="admin-page-header">
    <div><span class="admin-eyebrow">Communications</span><h1>Email Imported Participants</h1><p>Tells people moved from the old learning site how to set a password. Only people who have not signed in yet get it, once each. <span class="status-chip {{ $stateChip }}">{{ $stateLabel }}</span></p></div>
    <div class="admin-page-actions">
        <form method="POST" action="{{ route('admin.participant-announcement.test') }}">@csrf<button class="btn btn-outline"><i class="fas fa-envelope" aria-hidden="true"></i> Send me a test</button></form>
        @if($sending)
            <form method="POST" action="{{ route('admin.participant-announcement.pause') }}">@csrf<button class="btn btn-primary"><i class="fas fa-pause" aria-hidden="true"></i> Pause</button></form>
        @elseif($stats['waiting'])
            <button type="button" class="btn btn-primary" data-modal-open="announcementStart"><i class="fas fa-paper-plane" aria-hidden="true"></i> {{ $announcement->status === 'draft' ? 'Start sending' : 'Continue' }}</button>
        @endif
    </div>
</div>

@if($announcement->paused_reason)<div class="alert alert-danger" role="alert">Sending was paused: {{ $announcement->paused_reason }}</div>@endif
@if($stalled)<div class="alert alert-warning" role="status">Nothing has been sent for more than 30 minutes. Check that the scheduled task (cron) is running on the server.</div>@endif

<div class="admin-stats-grid compact">
    <x-stat-card label="Waiting" :value="$stats['waiting']" icon="fa-hourglass-half" :hint="$stats['waiting'] ? 'About '.$days.' '.\Illuminate\Support\Str::plural('day', $days) : null" data-no-link />
    <x-stat-card label="Sent" :value="$stats['sent']" icon="fa-paper-plane" :hint="$stats['today'].' of '.$announcement->per_day.' today'" data-no-link />
    <x-stat-card label="Signed in since" :value="$stats['signed_in']" icon="fa-user-check" tone="success" data-no-link />
    <x-stat-card label="Not sent" :value="$stats['failed']" icon="fa-triangle-exclamation" :tone="$stats['failed'] ? 'danger' : null" data-no-link />
</div>

<section class="admin-panel">
    <div class="admin-panel-head"><div><h2>Message</h2><p>Each email starts with "Hello" and the person's first name, and ends with a "Set your password" button.</p></div></div>
    <form method="POST" action="{{ route('admin.participant-announcement.update') }}">@csrf @method('PUT')
        @if($errors->any())<div class="alert alert-danger" role="alert">{{ $errors->first() }}</div>@endif
        <div class="form-group"><label for="pa-subject">Subject</label><input id="pa-subject" name="subject" value="{{ old('subject', $announcement->subject) }}" maxlength="150" required @readonly($sending)></div>
        <div class="form-group"><label for="pa-body">Message</label><textarea id="pa-body" name="body" rows="18" maxlength="5000" required @readonly($sending)>{{ old('body', $announcement->body) }}</textarea>@if($sending)<small class="form-hint">Pause sending to change the text.</small>@endif</div>
        <div class="form-group" style="max-width:260px"><label for="pa-day">Emails a day</label><input id="pa-day" type="number" name="per_day" min="10" max="1000" value="{{ old('per_day', $announcement->per_day) }}" required><small class="form-hint">Sent 10 at a time, every 5 minutes, from 08:00 to 18:00.</small></div>
        <div class="eh-form-actions"><button class="btn btn-primary">Save</button></div>
    </form>
</section>

@if($failed->total())
<section class="admin-panel" style="margin-top:16px">
    <div class="admin-panel-head" style="display:flex;justify-content:space-between;align-items:center;gap:12px;flex-wrap:wrap"><div><h2>Not sent</h2><p>"Not confirmed" means sending was interrupted, so the email may have arrived. Those are not sent again.</p></div>
        <form method="POST" action="{{ route('admin.participant-announcement.retry') }}">@csrf<button class="btn btn-outline btn-sm">Try the failed ones again</button></form></div>
    <div class="admin-table-wrap"><table class="admin-table"><thead><tr><th>Name</th><th>Email</th><th>Result</th><th>Reason</th></tr></thead><tbody>
    @foreach($failed as $row)<tr><td>{{ $row->name }}</td><td>{{ $row->email }}</td><td>{{ $row->status === 'failed' ? 'Failed' : 'Not confirmed' }}</td><td>{{ $row->error ?: '-' }}</td></tr>@endforeach
    </tbody></table></div>
    <div class="admin-pagination">{{ $failed->links() }}</div>
</section>
@endif

@unless($sending)
<div class="eh-modal" id="announcementStart" aria-hidden="true" role="dialog" aria-modal="true" aria-labelledby="announcementStart-title"><div class="eh-modal-dialog">
    <div class="eh-modal-header"><div><h2 id="announcementStart-title">Email {{ number_format($stats['waiting']) }} {{ \Illuminate\Support\Str::plural('person', $stats['waiting']) }}?</h2></div><button type="button" class="eh-modal-close" data-modal-close aria-label="Close"><i class="fas fa-xmark" aria-hidden="true"></i></button></div>
    <form method="POST" action="{{ route('admin.participant-announcement.start') }}">@csrf
        <div class="eh-modal-body"><p>Up to {{ number_format($announcement->per_day) }} emails go out each day, so this takes about {{ $days }} {{ \Illuminate\Support\Str::plural('day', $days) }}. You can pause at any time, but emails already sent cannot be taken back.</p>@unless($announcement->tested_at)<p><strong>Send yourself a test first.</strong> Sending cannot start until you have tested this text.</p>@endunless</div>
        <div class="eh-modal-footer"><button type="button" class="btn btn-outline" data-modal-close>Cancel</button><button class="btn btn-primary" @disabled(! $announcement->tested_at)>{{ $announcement->status === 'draft' ? 'Start sending' : 'Continue' }}</button></div>
    </form></div></div>
@endunless
@endsection
