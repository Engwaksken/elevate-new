<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="utf-8">
<title>Weekly task report · {{ $person->name }} · {{ $weekStart->format('d M Y') }}</title>
<style>
    @page { margin: 26px 30px 40px; }
    body { font-family: DejaVu Sans, sans-serif; font-size: 10px; color: #1d2939; }
    h1 { font-size: 17px; margin: 0; color: #800000; }
    h2 { font-size: 12px; margin: 18px 0 6px; color: #800000; border-bottom: 1px solid #e4e7ec; padding-bottom: 3px; }
    h3 { font-size: 10.5px; margin: 10px 0 4px; }
    .muted { color: #667085; }
    .head { width: 100%; border-bottom: 3px solid #800000; padding-bottom: 8px; margin-bottom: 6px; }
    .head td { vertical-align: bottom; }
    .summary { width: 100%; border-collapse: separate; border-spacing: 6px 0; margin: 8px -6px 0; }
    .summary td { width: 16.6%; border: 1px solid #e4e7ec; border-radius: 6px; padding: 7px 8px; }
    .summary strong { display: block; font-size: 15px; color: #101828; }
    table.list { width: 100%; border-collapse: collapse; }
    table.list th { text-align: left; background: #f9fafb; color: #475467; font-weight: bold; font-size: 9px; padding: 5px; border-bottom: 1px solid #e4e7ec; }
    table.list td { padding: 5px; border-bottom: 1px solid #f2f4f7; vertical-align: top; }
    .bar { width: 90px; height: 6px; background: #f2f4f7; border-radius: 3px; }
    .bar span { display: block; height: 6px; background: #800000; border-radius: 3px; }
    .done { color: #067647; font-weight: bold; }
    .late { color: #b42318; font-weight: bold; }
    .open { color: #b54708; }
    .day { background: #f9fafb; font-weight: bold; }
    .outcome { color: #475467; font-style: italic; }
    .foot { position: fixed; bottom: -24px; left: 0; right: 0; font-size: 8px; color: #98a2b3; }
</style>
</head>
<body>
@php
    $orgName = rescue(fn () => app(\App\Services\SettingsService::class)->get('branding.system_name'), null, false) ?: config('app.name', 'ElevateHer360');
    $status = function ($task) {
        if ($task->status === 'completed') return ['Done'.($task->completed_at ? ' '.$task->completed_at->format('D d M') : ''), 'done'];
        if ($task->isOverdue()) return ['Overdue', 'late'];
        return [ucfirst(str_replace('_', ' ', $task->status)), 'open'];
    };
@endphp

<table class="head">
    <tr>
        <td>
            <h1>Weekly Task Report</h1>
            <div><strong>{{ $person->name }}</strong> · Week of {{ $weekStart->format('D d M') }} – {{ $weekEnd->format('D d M Y') }}</div>
        </td>
        <td style="text-align:right" class="muted">{{ $orgName }}<br>Generated {{ now()->format('d M Y H:i') }}</td>
    </tr>
</table>

<table class="summary">
    <tr>
        <td><span class="muted">Tasks this week</span><strong>{{ $summary['planned'] }}</strong></td>
        <td><span class="muted">Completed</span><strong>{{ $summary['completed'] }}</strong></td>
        <td><span class="muted">Completion rate</span><strong>{{ $summary['completion_rate'] }}%</strong></td>
        <td><span class="muted">Done on time</span><strong>{{ $summary['on_time'] }}</strong></td>
        <td><span class="muted">Still open</span><strong>{{ $summary['open'] }}</strong></td>
        <td><span class="muted">Overdue</span><strong @if($summary['overdue']) class="late" @endif>{{ $summary['overdue'] }}</strong></td>
    </tr>
</table>

@if($report ?? null)
@php $n = fn ($v) => rtrim(rtrim(number_format((float) $v, 2), '0'), '.'); $items = $report->items->where('left_out', false); @endphp
<h2>Submitted report · {{ \App\Models\WeeklyReport::STATUSES[$report->status] }}</h2>
<p class="muted">Submitted {{ $report->submitted_at?->format('D d M Y H:i') }}@if($report->isLate()) (late)@endif @if($report->reviewer) · Reviewed by {{ $report->reviewer->name }}@endif</p>
<table class="list"><thead><tr><th style="width:26%">Activity</th><th>Hours</th><th>Expected deliverable</th><th style="width:28%">Achieved</th><th>Result</th><th>Evidence</th></tr></thead><tbody>
@foreach($items as $item)
<tr><td>{{ $item->title }}@if($item->staffKpi)<div class="muted">{{ $item->staffKpi->title }}</div>@endif</td><td>{{ $item->estimated_hours === null ? '–' : $n($item->estimated_hours) }}</td><td>{{ $item->deliverable ?: '–' }}</td><td>{{ $item->achievement }}</td><td>{{ $item->achieved_value === null ? '–' : $n($item->achieved_value).' '.$item->staffKpi?->unit }}</td><td>{{ \Illuminate\Support\Str::limit((string) $item->evidence, 200) }} {{ collect([$item->evidence_name])->merge($item->evidence_path ? $item->furtherFiles()->pluck('name') : [])->filter()->implode(', ') }}</td></tr>
@endforeach
</tbody></table>
@foreach(['priorities' => 'Priorities', 'challenges' => 'Challenges', 'solutions' => 'Solutions', 'support_needed' => 'Support needed', 'review_comment' => 'Supervisor comment'] as $field => $label)
@if($report->$field)<h3>{{ $label }}</h3><div>{!! nl2br(e($report->$field)) !!}</div>@endif
@endforeach
@endif

<h2>Progress per KPI</h2>
@php $kpiRows = $kpiSummary->filter(fn ($k) => $k['total'] > 0 || $k['week_total'] > 0); @endphp
@if($kpiRows->isEmpty())
    <p class="muted">No tasks were linked to KPIs. Link tasks to KPIs in My Tasks to track KPI progress.</p>
@else
    <table class="list">
        <thead><tr><th style="width:34%">KPI</th><th>This week</th><th>Week progress</th><th>All tasks</th><th>Overall progress</th><th>Overdue</th></tr></thead>
        <tbody>
        @foreach($kpiRows->groupBy('kra') as $kra => $rows)
            <tr><td colspan="6" class="day">{{ $kra }}</td></tr>
            @foreach($rows as $kpi)
                <tr>
                    <td>{{ $kpi['title'] }}</td>
                    <td>{{ $kpi['week_completed'] }}/{{ $kpi['week_total'] }} done</td>
                    <td><div class="bar"><span style="width:{{ $kpi['week_progress'] }}%"></span></div>{{ $kpi['week_progress'] }}%</td>
                    <td>{{ $kpi['completed'] }}/{{ $kpi['total'] }} done</td>
                    <td><div class="bar"><span style="width:{{ $kpi['progress'] }}%"></span></div>{{ $kpi['progress'] }}%</td>
                    <td @if($kpi['overdue']) class="late" @endif>{{ $kpi['overdue'] }}</td>
                </tr>
            @endforeach
        @endforeach
        </tbody>
    </table>
@endif

<h2>Tasks by day</h2>
@if($summary['planned'] === 0)
    <p class="muted">No tasks were planned or completed this week.</p>
@else
    <table class="list">
        <thead><tr><th style="width:36%">Task</th><th>KPI / activity</th><th>Priority</th><th>Due</th><th>Progress</th><th>Status</th></tr></thead>
        <tbody>
        @foreach($days as $date => $dayTasks)
            @continue($dayTasks->isEmpty())
            <tr><td colspan="6" class="day">{{ \Illuminate\Support\Carbon::parse($date)->format('l d F') }} · {{ $dayTasks->where('status', 'completed')->count() }}/{{ $dayTasks->count() }} done</td></tr>
            @foreach($dayTasks as $task)
                @php [$label, $class] = $status($task); @endphp
                <tr>
                    <td>{{ $task->title }}@if($task->outcome)<div class="outcome">{{ \Illuminate\Support\Str::limit($task->outcome, 300) }}</div>@endif</td>
                    <td>{{ $task->kpiTitle() ?? $task->activity?->title ?? '–' }}</td>
                    <td>{{ ucfirst($task->priority ?: 'medium') }}</td>
                    <td>{{ $task->whenLabel('due') ?? '–' }}</td>
                    <td>{{ $task->status === 'completed' ? 100 : round((float) $task->progress_percent) }}%</td>
                    <td class="{{ $class }}">{{ $label }}</td>
                </tr>
            @endforeach
        @endforeach
        </tbody>
    </table>
@endif

@if($carriedOver->isNotEmpty())
    <h2>Carried over from earlier weeks (still open)</h2>
    <table class="list">
        <thead><tr><th style="width:46%">Task</th><th>KPI / activity</th><th>Was due</th><th>Progress</th></tr></thead>
        <tbody>
        @foreach($carriedOver as $task)
            <tr>
                <td>{{ $task->title }}</td>
                <td>{{ $task->kpiTitle() ?? $task->activity?->title ?? '–' }}</td>
                <td class="late">{{ $task->whenLabel('due', 'D d M Y') }}</td>
                <td>{{ round((float) $task->progress_percent) }}%</td>
            </tr>
        @endforeach
        </tbody>
    </table>
@endif

<div class="foot">{{ $orgName }} · Weekly task report for {{ $person->name }} · {{ $weekStart->format('d M') }} – {{ $weekEnd->format('d M Y') }}</div>
</body>
</html>
