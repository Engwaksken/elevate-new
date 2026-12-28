{{-- KPI results and scores, read only. --}}
@if($appraisal->kras->isNotEmpty())
<div class="card mb-4"><div class="card-header bg-white"><h2 class="h5 mb-0">Results</h2></div><div class="card-body"><div class="table-responsive"><table class="table align-middle mb-0">
<thead><tr><th>KPI</th><th>Target</th><th>Achieved</th><th>Weight</th><th>Self</th><th>Supervisor</th><th>Agreed</th></tr></thead><tbody>
@foreach($appraisal->kras as $kra)
<tr><th colspan="3">{{ $kra->title }}</th><th>{{ (float) $kra->weight }}%</th><th>{{ $kra->employee_rating ?? '-' }}</th><th>{{ $kra->supervisor_rating ?? '-' }}</th><th>{{ $kra->agreed_rating ?? '-' }}</th></tr>
@foreach($kra->kpis as $kpi)<tr><td>{{ $kpi->title }}</td><td>{{ $kpi->target ?? '-' }} {{ $kpi->unit }}</td><td>{{ $kpi->actual_achievement ?? '-' }}@if($kpi->achieved_value !== null)<br><small class="text-muted">From accepted weekly reports{{ (float) $kpi->target_value > 0 ? ' · '.round((float) $kpi->achieved_value / (float) $kpi->target_value * 100).'% of target' : '' }}</small>@endif</td><td>{{ (float) $kpi->weight }}%</td><td>{{ $kpi->employee_score ?? '-' }}</td><td>{{ $kpi->supervisor_score ?? '-' }}</td><td><strong>{{ $kpi->agreed_score ?? '-' }}</strong></td></tr>@endforeach
@endforeach
</tbody></table></div></div></div>
@endif
