{{-- Accepted weekly results of the appraisal's period, so nobody types them again. Expects $weekly (by KPI id). --}}
@if($weekly->isNotEmpty())
@php $n = fn ($v) => rtrim(rtrim(number_format((float) $v, 2), '0'), '.'); $count = $weekly->flatten()->pluck('weekly_report_id')->unique()->count(); @endphp
<details class="card mb-4"><summary class="card-header bg-white" style="cursor:pointer"><strong>Accepted weekly results in this period</strong> <small class="text-muted">from {{ $count }} {{ \Illuminate\Support\Str::plural('report', $count) }}{{ $canEmployeeEdit ? '. The reflection below only needs what is missing here.' : '' }}</small></summary>
<div class="card-body"><div class="table-responsive"><table class="table table-sm align-middle mb-0"><thead><tr><th>Week of</th><th>Activity</th><th>Achieved</th><th>Result</th><th>Evidence</th></tr></thead><tbody>
@foreach($weekly as $items)
<tr><th colspan="5">{{ $items->first()->staffKpi?->title ?? 'Work outside the KPIs' }}</th></tr>
@foreach($items as $item)<tr><td style="white-space:nowrap">{{ $item->report->week_start->format('d M Y') }}</td><td>{{ $item->title }}</td><td style="white-space:pre-line">{{ $item->achievement }}</td><td>{{ $item->achieved_value === null ? '-' : $n($item->achieved_value).' '.$item->staffKpi?->unit }}</td>
<td style="overflow-wrap:anywhere">{{ $item->evidence }}@if($item->evidence_path) <a href="{{ route('staff.weekly.evidence', $item) }}">{{ $item->evidence_name }}</a>@include('partials.more-files', ['record' => $item, 'url' => route('staff.weekly.evidence', $item)])@endif</td></tr>@endforeach
@endforeach
</tbody></table></div></div></details>
@endif
