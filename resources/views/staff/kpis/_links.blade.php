{{-- What a KPI serves, and what happened to it since approval. Expects $kpi with its relations loaded. --}}
@if($kpi->activity || $kpi->strategicObjective)
<div class="st-task-meta">
    @if($kpi->activity)<span><i class="fas fa-list-check" aria-hidden="true"></i> {{ $kpi->activity->label() }}</span>@endif
    @if($objective = $kpi->objective())<span><i class="fas fa-compass" aria-hidden="true"></i> {{ $objective->label() }}</span>@endif
</div>
@endif
@if($overview = app(\App\Services\Planning\KpiProgressService::class)->overview($kpi))
@php $n = fn ($v) => $v === null ? '-' : rtrim(rtrim(number_format((float) $v, 2), '0'), '.'); @endphp
@if($kpi->status === 'approved' || $overview['quarters'])
<div class="st-task-meta"><span><i class="fas fa-chart-line" aria-hidden="true"></i> Accepted so far: {{ $n($overview['achieved']) }} of {{ $n($overview['target']) }} {{ $kpi->unit }}@if($overview['percent'] !== null) ({{ $n($overview['percent']) }}%)@endif</span></div>
@endif
@if($overview['quarters'])
<details><summary>Quarterly and monthly targets</summary>
<table class="pl-months"><thead><tr><th>Period</th><th>Target</th><th>Accepted</th></tr></thead><tbody>
@php $quarterOf = fn ($m) => 'Q'.(int) ceil((int) substr($m, 5) / 3).' '.substr($m, 0, 4); @endphp
@foreach($overview['quarters'] as $key => $quarter)
<tr><th>{{ $quarter['label'] }}</th><th>{{ $n($quarter['target']) }}</th><th>{{ $n($quarter['achieved']) }}</th></tr>
@foreach($overview['months'] as $month => $row)@if($quarterOf($month) === $key)<tr><td>{{ $row['label'] }}</td><td>{{ $n($row['target']) }}</td><td>{{ $n($row['achieved']) }}</td></tr>@endif @endforeach
@endforeach
</tbody></table></details>
@endif
@endif
@if($kpi->changes->isNotEmpty())
<details><summary>Change history ({{ $kpi->changes->count() }})</summary>
@foreach($kpi->changes as $change)
    <div class="pl-change"><strong>{{ \App\Models\PlanChange::STATUSES[$change->status] }}</strong>
    <div class="pl-meta"><span>Asked by {{ $change->requester?->name ?? 'a former user' }} on {{ $change->created_at->format('d M Y') }}</span>@if($change->decider)<span>Decided by {{ $change->decider->name }} on {{ $change->decided_at->format('d M Y') }}</span>@endif</div>
    @if($change->action === 'remove')<p class="pl-text">Remove this KPI</p>@endif
    @include('admin.planning._diff')
    <p class="pl-text">{{ $change->reason }}</p>@if($change->decision_comment)<p class="pl-text">{{ $change->decision_comment }}</p>@endif</div>
@endforeach
</details>
@endif
