@extends('layouts.admin')
@section('title','Success Stories | ElevateHer360 Administration')
@section('content')
@php($formData = compact('programmes', 'projects', 'cohorts', 'courses'))
<div class="admin-page-header">
    <div><span class="admin-eyebrow">MEAL</span><h1>Success Stories</h1>
        <p>Record participants' stories of change. MEAL managers approve them; approved stories with consent appear in reports.</p></div>
    <div class="admin-page-actions">
        @if(Route::has('admin.meal.reports.index') && \App\Support\MealAccess::canView(auth()->user()))<a href="{{ route('admin.meal.reports.index') }}" class="btn btn-outline"><i class="fas fa-file-lines"></i> MEAL reports</a>@endif
        <button type="button" class="btn btn-primary" data-modal-open="newStory"><i class="fas fa-plus"></i> New story</button>
    </div>
</div>

<div class="admin-stats-grid compact">
    @foreach(['submitted' => ['Waiting for review', 'fa-clock'], 'approved' => ['Approved', 'fa-circle-check'], 'rejected' => ['Returned', 'fa-rotate-left']] as $status => [$label, $icon])
        <a class="admin-stat" href="{{ route('admin.meal.stories.index', ['status' => $status]) }}"><span class="admin-stat-icon"><i class="fas {{ $icon }}"></i></span><div><small>{{ $label }}</small><strong>{{ number_format($counts[$status] ?? 0) }}</strong></div></a>
    @endforeach
</div>

<section class="admin-panel">
    <form method="GET" style="display:flex;gap:10px;flex-wrap:wrap;align-items:end;margin-bottom:12px">
        <div class="form-group" style="margin:0;min-width:220px"><label for="s-search">Search</label><input id="s-search" name="search" value="{{ request('search') }}" placeholder="Title or participant"></div>
        <div class="form-group" style="margin:0;min-width:160px"><label for="s-status">Status</label><select id="s-status" name="status"><option value="">Any</option>@foreach(['submitted' => 'Waiting for review', 'approved' => 'Approved', 'rejected' => 'Returned'] as $k => $l)<option value="{{ $k }}" @selected(request('status') === $k)>{{ $l }}</option>@endforeach</select></div>
        <div class="form-group" style="margin:0;min-width:200px"><label for="s-programme">Programme</label><select id="s-programme" name="programme_id"><option value="">All</option>@foreach($programmes as $id => $name)<option value="{{ $id }}" @selected((int) request('programme_id') === $id)>{{ $name }}</option>@endforeach</select></div>
        <button class="btn btn-outline"><i class="fas fa-filter"></i> Filter</button>
    </form>
    @error('decision')<div class="admin-alert admin-alert-error" style="margin-bottom:10px">{{ $message }}</div>@enderror

    <div class="admin-table-wrap"><table class="admin-table">
        <thead><tr><th>Story</th><th>Participant</th><th>Programme</th><th>Consent</th><th>Status</th><th>Submitted</th><th></th></tr></thead>
        <tbody>
        @forelse($stories as $story)
            <tr>
                <td><strong>{{ $story->title }}</strong><br><small style="color:#667085">{{ \Illuminate\Support\Str::limit($story->summary ?: $story->change_achieved, 110) }}</small></td>
                <td>{{ $story->participant_name ?: ($story->participant?->name ?? '—') }}@if($story->anonymise)<br><small style="color:#667085">Name withheld in reports</small>@endif</td>
                <td>{{ $story->programme?->name ?? '—' }}</td>
                <td>@if($story->consent_obtained)<span class="status-chip approved">{{ \App\Models\SuccessStory::CONSENT_SCOPES[$story->consent_scope] ?? 'Given' }}</span>@else<span class="status-chip rejected">Not recorded</span>@endif</td>
                <td><span class="status-chip {{ $story->status }}">{{ ['submitted' => 'Waiting for review', 'approved' => 'Approved', 'rejected' => 'Returned'][$story->status] ?? $story->status }}</span>@if($story->review_note)<br><small style="color:#667085">{{ $story->review_note }}</small>@endif</td>
                <td><small>{{ $story->created_at?->format('d M Y') }}<br>{{ $story->submitter?->name }}</small></td>
                <td style="white-space:nowrap">
                    <button type="button" class="btn btn-outline btn-sm" data-modal-open="story{{ $story->id }}">Open</button>
                </td>
            </tr>
        @empty
            <tr><td colspan="7"><div class="admin-empty">No stories yet.</div></td></tr>
        @endforelse
        </tbody>
    </table></div>
    {{ $stories->links() }}
</section>

<div class="eh-modal" id="newStory" aria-hidden="true" @if($errors->any() && ! $errors->has('decision')) data-modal-autoopen @endif><div class="eh-modal-dialog eh-modal-lg"><div class="eh-modal-header"><div><h2>New success story</h2><p>Tell the story in the participant's words where you can.</p></div><button type="button" class="eh-modal-close" data-modal-close aria-label="Close"><i class="fas fa-xmark"></i></button></div>
<form method="POST" action="{{ route('admin.meal.stories.store') }}">@csrf
<div class="eh-modal-body">@include('admin.me.stories.partials.form', $formData + ['story' => null, 'prefix' => 'new'])</div>
<div class="eh-modal-footer"><button type="button" class="btn btn-outline" data-modal-close>Cancel</button><button class="btn btn-primary">Submit for review</button></div>
</form></div></div>

@foreach($stories as $story)
@php($canEdit = $canManage || ($story->submitted_by === auth()->id() && $story->status !== 'approved'))
<div class="eh-modal" id="story{{ $story->id }}" aria-hidden="true"><div class="eh-modal-dialog eh-modal-lg"><div class="eh-modal-header"><div><h2>{{ $story->title }}</h2><p>{{ $story->participant_name ?: ($story->participant?->name ?? 'Participant') }}</p></div><button type="button" class="eh-modal-close" data-modal-close aria-label="Close"><i class="fas fa-xmark"></i></button></div>
<div class="eh-modal-body">
    @if($canManage && $story->status !== 'approved')
        <form method="POST" action="{{ route('admin.meal.stories.review', $story) }}" style="border:1px solid #e4e7ec;border-radius:10px;padding:10px 12px;margin-bottom:14px">@csrf
            <strong>Review</strong>
            @unless($story->consent_obtained)<p style="color:#b42318;margin:6px 0">Consent is not recorded. Record it below before approving.</p>@endunless
            <div class="form-group" style="margin-top:6px"><label for="note{{ $story->id }}">Note to the submitter (required when returning)</label><textarea id="note{{ $story->id }}" name="review_note" rows="2"></textarea></div>
            <button name="decision" value="approved" class="btn btn-primary btn-sm" @disabled(! $story->consent_obtained)><i class="fas fa-check"></i> Approve</button>
            <button name="decision" value="rejected" class="btn btn-outline btn-sm"><i class="fas fa-rotate-left"></i> Return</button>
        </form>
    @endif
    @if($canEdit)
        <form method="POST" action="{{ route('admin.meal.stories.update', $story) }}" id="edit{{ $story->id }}">@csrf @method('PUT')
            @include('admin.me.stories.partials.form', $formData + ['story' => $story, 'prefix' => 's'.$story->id])
        </form>
    @else
        @if($story->summary)<p><strong>{{ $story->summary }}</strong></p>@endif
        @if($story->before_situation)<p><b>Before:</b> {{ $story->before_situation }}</p>@endif
        @if($story->support_received)<p><b>Support received:</b> {{ $story->support_received }}</p>@endif
        <p><b>Change:</b> {{ $story->change_achieved }}</p>
        @if($story->quote)<blockquote>“{{ $story->quote }}”</blockquote>@endif
    @endif
</div>
<div class="eh-modal-footer">
    @if($canEdit)
        <form method="POST" action="{{ route('admin.meal.stories.destroy', $story) }}" onsubmit="return confirm('Delete this story?')" style="margin-right:auto">@csrf @method('DELETE')<button class="btn btn-outline">Delete</button></form>
    @endif
    <button type="button" class="btn btn-outline" data-modal-close>Close</button>
    @if($canEdit)<button class="btn btn-primary" form="edit{{ $story->id }}">Save changes</button>@endif
</div></div></div>
@endforeach
@endsection
