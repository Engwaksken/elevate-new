{{-- A report that was sent: a dialog over My weekly report, or over the reports I review (see partials/record-modal-host).
     Expects $report, $items, $canReview, $targets (only on one's own). --}}
@php
    $own = (int) $report->user_id === auth()->id();
    $decide = $canReview && in_array($report->status, ['submitted', 'accepted'], true);
    $notes = collect(['priorities' => 'Priorities', 'challenges' => 'Challenges', 'solutions' => 'Solutions', 'support_needed' => 'Support needed'])->filter(fn ($label, $field) => filled($report->$field));
    $tabs = array_filter([
        'activities' => ['label' => 'Activities ('.$items->count().')', 'icon' => 'fa-list-check'],
        'notes' => $notes->isNotEmpty() ? ['label' => 'Priorities and challenges', 'icon' => 'fa-comment-dots'] : null,
        'targets' => $targets->isNotEmpty() ? ['label' => 'My targets', 'icon' => 'fa-bullseye'] : null,
        'review' => $decide || $report->reviewed_at ? ['label' => 'Review', 'icon' => 'fa-user-check', 'fields' => ['review_comment', 'decision']] : null,
    ]);
@endphp
<div class="eh-modal is-open is-wide" id="recordModal" data-record-modal role="dialog" aria-modal="true" aria-labelledby="recordModalTitle"><div class="eh-modal-dialog eh-modal-lg" tabindex="-1">
<div class="eh-modal-header"><div><h2 id="recordModalTitle">{{ $own ? 'Report for '.$report->range() : $report->user->name }}</h2><p>{{ $own ? '' : $report->range().'. ' }}{{ \App\Models\WeeklyReport::STATUSES[$report->status] }}.@if($report->submitted_at) Submitted {{ $report->submitted_at->format('d M Y H:i') }}{{ $report->isLate() ? ', late' : '' }}.@endif</p></div><button type="button" class="eh-modal-close" data-modal-close aria-label="Close"><i class="fas fa-xmark" aria-hidden="true"></i></button></div>
<div class="eh-modal-body">
@include('partials.record-modal-messages')
<x-form-tabs id="weekly-view" label="Weekly report" :tabs="$tabs">
<x-form-tab name="activities">@include('staff.weekly._items')</x-form-tab>
@if($notes->isNotEmpty())<x-form-tab name="notes">@foreach($notes as $field => $label)<p class="pl-text" style="margin:0 0 14px"><strong>{{ $label }}</strong><br>{{ $report->$field }}</p>@endforeach</x-form-tab>@endif
@if($targets->isNotEmpty())<x-form-tab name="targets">@include('staff.weekly._targets', ['friday' => \App\Models\WeeklyReport::friday($report->week_start)])</x-form-tab>@endif
@if(isset($tabs['review']))<x-form-tab name="review">
@if($report->reviewed_at)<p style="margin:0 0 14px"><strong>{{ $report->status === 'accepted' ? 'Accepted' : 'Returned' }} by {{ $report->reviewer?->name ?? 'a former user' }}</strong> on {{ $report->reviewed_at->format('d M Y') }}@if($report->review_comment)<span class="pl-text" style="display:block">{{ $report->review_comment }}</span>@endif</p>@endif
@if($decide)<p>{{ $report->status === 'accepted' ? 'Found a mistake? Returning the report takes its results out of the KPIs until it is accepted again.' : 'Accepting adds the results to the KPIs and the work plan.' }}</p>
<form method="POST" action="{{ route('staff.weekly.review', $report) }}">@csrf<div class="form-group"><label for="wr-feedback">Feedback</label><textarea id="wr-feedback" name="review_comment" rows="3" maxlength="2000" placeholder="e.g. Please add the names of the employers you met">{{ old('review_comment') }}</textarea><small class="form-hint">Needed when you return the report.</small></div>
<div class="pl-actions" style="margin-top:14px"><button name="decision" value="return" class="btn btn-outline">Return</button>@if($report->status === 'submitted')<button name="decision" value="accept" class="btn btn-primary"><i class="fas fa-check" aria-hidden="true"></i> Accept report</button>@endif</div></form>@endif
</x-form-tab>@endif
</x-form-tabs>
</div>
<div class="eh-modal-footer"><button type="button" class="btn btn-outline" data-modal-close>Close</button><a class="btn btn-outline" href="{{ route('staff.weekly.pdf', $report) }}"><i class="fas fa-file-pdf" aria-hidden="true"></i> Export PDF</a>@if($own && $report->status === 'submitted')<form method="POST" action="{{ route('staff.weekly.withdraw', $report) }}">@csrf<button class="btn btn-outline">Take back to change</button></form>@endif</div>
</div></div>
