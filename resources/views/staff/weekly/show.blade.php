@extends('layouts.admin')
@section('title','Weekly report | ElevateHer360')
@section('content')
@include('admin.planning._style')
<style>.eh-admin-content>.admin-panel{margin-bottom:18px}</style>
<div class="admin-page-header"><div><span class="admin-eyebrow">Weekly report</span><h1>{{ $report->user->name }}</h1><p>{{ $report->range() }} · <span class="status-chip {{ ['accepted' => 'approved', 'submitted' => 'pending', 'returned' => 'cancelled'][$report->status] ?? 'draft' }}">{{ \App\Models\WeeklyReport::STATUSES[$report->status] }}</span>@if($report->submitted_at) Submitted {{ $report->submitted_at->format('d M Y H:i') }}{{ $report->isLate() ? ', late' : '' }}@endif</p></div>
<div class="admin-page-actions"><x-export-buttons :formats="[]"><a href="{{ route('staff.weekly.pdf', $report) }}"><i class="fas fa-file-pdf" aria-hidden="true"></i> Export PDF</a></x-export-buttons></div></div>
@if($report->reviewed_at)<div class="admin-panel"><strong>{{ $report->status === 'accepted' ? 'Accepted' : 'Returned' }} by {{ $report->reviewer?->name ?? 'a former user' }}</strong> on {{ $report->reviewed_at->format('d M Y') }}@if($report->review_comment)<p class="pl-text">{{ $report->review_comment }}</p>@endif</div>@endif
@include('staff.weekly._items')
@if($canReview && in_array($report->status, ['submitted', 'accepted'], true))
<div class="admin-panel"><p style="margin:0">{{ $report->status === 'accepted' ? 'Found a mistake? Returning the report takes its results out of the KPIs until it is accepted again.' : 'Accepting adds the results to the KPIs and the work plan.' }}</p>
<form method="POST" action="{{ route('staff.weekly.review', $report) }}" class="pl-decide">@csrf<input name="review_comment" maxlength="2000" placeholder="Feedback (required when returning)" aria-label="Feedback"><button name="decision" value="return" class="btn btn-outline">Return</button>@if($report->status === 'submitted')<button name="decision" value="accept" class="btn btn-primary"><i class="fas fa-check" aria-hidden="true"></i> Accept report</button>@endif</form></div>
@endif
@if((int) $report->user_id === auth()->id() && $report->isEditable())<a class="btn btn-primary" href="{{ route('staff.weekly.index', ['week' => $report->week_start->toDateString()]) }}">Open and edit</a>@endif
@endsection
