{{-- KPI changes waiting for this person, or asked for by them. Optional $only: one employee's id. --}}
@php
    $kpiChanges = app(\App\Services\Planning\PlanChangeService::class)->kpiChangesFor(auth()->user())
        ->when($only ?? null, fn ($rows) => $rows->filter(fn ($row) => (int) $row['change']->subject->employee_id === (int) $only));
@endphp
@include('admin.planning._style')
@if($kpiChanges->isNotEmpty())
<section class="admin-panel" style="margin-bottom:18px">
    <div class="st-section-head"><h2><i class="fas fa-code-compare" aria-hidden="true"></i> Changes to approved KPIs</h2></div>
    @error('decision_comment')<p class="kpi-return-note" role="alert">{{ $message }}</p>@enderror
    @foreach($kpiChanges as $row)
        @php $change = $row['change']; @endphp
        <article class="pl-change">
            <div class="pl-head"><h3>{{ $change->heading() }}</h3><span class="status-chip draft">Awaiting decision</span></div>
            <div class="pl-meta"><span>{{ $row['mine'] ? 'You asked' : 'Asked by '.($change->requester?->name ?? 'a former user') }} on {{ $change->created_at->format('d M Y') }}</span><span>For {{ $change->subject->employee?->user?->name }}</span></div>
            @include('admin.planning._diff')
            <p class="pl-text"><strong>Reason:</strong> {{ $change->reason }}</p>
            @include('admin.planning._decide', ['decide' => $row['decide'], 'mine' => $row['mine']])
        </article>
    @endforeach
</section>
@endif
