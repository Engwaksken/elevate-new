{{-- A report as submitted. Expects $report, $items. --}}
@php $n = fn ($v) => rtrim(rtrim(number_format((float) $v, 2), '0'), '.'); @endphp
<div class="admin-panel"><div class="admin-table-wrap"><table class="admin-table"><thead><tr><th>Activity</th><th>Planned</th><th>Achieved</th><th>Result</th><th>Evidence</th><th>Status</th></tr></thead><tbody>
@forelse($items as $item)<tr>
<td><strong>{{ $item->title }}</strong>@if($item->staffKpi)<small class="admin-cell-hint">KPI: {{ $item->staffKpi->title }}</small>@endif</td>
<td>{{ $item->deliverable ?: '-' }}@if($item->estimated_hours !== null)<small class="admin-cell-hint">{{ $n($item->estimated_hours) }} hours</small>@endif</td>
<td style="white-space:pre-line">{{ $item->achievement ?: '-' }}</td>
<td>{{ $item->achieved_value === null ? '-' : $n($item->achieved_value).' '.$item->staffKpi?->unit }}</td>
<td style="overflow-wrap:anywhere">{{ $item->evidence }}@if($item->evidence_path) <a href="{{ route('staff.weekly.evidence', $item) }}">{{ $item->evidence_name }}</a>@include('partials.more-files', ['record' => $item, 'url' => route('staff.weekly.evidence', $item)])@elseif(! $item->evidence)-@endif</td>
<td><span class="status-chip {{ $item->task_status }}">{{ \App\Services\WeeklyReportService::TASK_STATUSES[$item->task_status] ?? '-' }}</span></td></tr>
@empty<tr><td colspan="6"><div class="admin-empty">No activities.</div></td></tr>@endforelse</tbody></table></div>
@foreach(['priorities' => 'Priorities', 'challenges' => 'Challenges', 'solutions' => 'Solutions', 'support_needed' => 'Support needed'] as $field => $label)@if($report->$field)<p class="pl-text"><strong>{{ $label }}:</strong> {{ $report->$field }}</p>@endif @endforeach</div>
