@extends('layouts.admin')
@section('title','Executive Director KPIs | ElevateHer360')
@section('content')
<div class="admin-page-header">
<div>
    <span class="admin-eyebrow">Board</span>
    <h1>Executive Director KPIs</h1>
    <p>Private to you and the Executive Director. Approve the KPIs, or return them with a comment.</p>
</div>
</div>

@include('staff.kpis._changes')
@forelse($plans as $plan)
@php($name = $plan['employee']->user?->name ?? 'Executive Director')
<section class="admin-panel kpi-review-panel">
    <div class="st-section-head">
        <h2><i class="fas fa-user-tie" aria-hidden="true"></i> {{ $name }}
            @if($plan['contract'])· contract from {{ $plan['contract']->start_date->format('d M Y') }}@endif</h2>
    </div>

    @if($plan['unsent'])<p class="st-muted">{{ $plan['unsent'] }} {{ $plan['unsent'] === 1 ? 'KPI' : 'KPIs' }} still being worked on and not yet submitted to you.</p>@endif

    @foreach(['waiting' => 'Awaiting your approval', 'approved' => 'Approved'] as $group => $heading)
        @continue($plan[$group]->isEmpty())
        @php($reviewing = $group === 'waiting')
        @if($reviewing)<form method="POST" action="{{ route('staff.kpis.review', $plan['employee']) }}" class="kpi-review">@csrf @endif
        <h3 style="margin:14px 0 8px">{{ $heading }} <small>{{ (float) $plan[$group]->sum('weight') }}% weight</small></h3>
        <div class="admin-table-wrap">
        <table class="admin-table">
            <thead><tr>@if($reviewing)<th style="width:34px"><input type="checkbox" data-select-all checked aria-label="Select all"></th>@endif<th>KRA</th><th>KPI</th><th>Target</th><th>Weight</th></tr></thead>
            <tbody>
            @foreach($plan[$group] as $kpi)
                <tr>
                    @if($reviewing)<td><input type="checkbox" name="kpi_ids[]" value="{{ $kpi->id }}" checked data-row-select aria-label="Select {{ $kpi->title }}"></td>@endif
                    <td>{{ $kpi->kra }}</td>
                    <td><strong>{{ $kpi->title }}</strong>
                        @if($kpi->description)<small class="admin-cell-hint">{{ $kpi->description }}</small>@endif
                        @if($kpi->measurement_method)<small class="admin-cell-hint">Measured by: {{ $kpi->measurement_method }}</small>@endif
                        @include('staff.kpis._links')</td>
                    <td>{{ $kpi->target ?: '-' }} {{ $kpi->unit }}</td>
                    <td>{{ (float) $kpi->weight }}%</td>
                </tr>
            @endforeach
            </tbody>
        </table>
        </div>
        @if($reviewing)
            <div class="kpi-review-actions">
                <input name="review_comment" maxlength="2000" value="{{ old('review_comment') }}" placeholder="Comment (required when returning)" aria-label="Review comment">
                <button name="decision" value="return" class="btn btn-outline btn-sm"><i class="fas fa-rotate-left" aria-hidden="true"></i> Return</button>
                <button name="decision" value="approve" class="btn btn-primary btn-sm"><i class="fas fa-check" aria-hidden="true"></i> Approve selected</button>
            </div>
            @error('review_comment')<p class="kpi-return-note" role="alert">{{ $message }}</p>@enderror
        </form>
        @endif
    @endforeach

    @if($plan['waiting']->isEmpty() && $plan['approved']->isEmpty())
        <div class="admin-empty"><i class="fas fa-bullseye" aria-hidden="true"></i><strong>Nothing to review yet</strong><span>You will be notified when {{ $name }} submits KPIs.</span></div>
    @endif
</section>
@empty
<div class="admin-panel"><div class="admin-empty"><i class="fas fa-user-tie" aria-hidden="true"></i><strong>No Executive Director on record</strong><span>An administrator gives the person the Executive Director role under Users, and HR adds their employee record.</span></div></div>
@endforelse
@endsection
