<!DOCTYPE html>
<html lang="en"><head><meta charset="UTF-8"><title>{{ $title }}</title>
<style>
@page{margin:36px 44px}
body{font-family:"DejaVu Sans",sans-serif;font-size:10px;color:#111;line-height:1.45}
h1{font-size:17px;margin:8px 0 2px}
h2{font-size:12px;margin:16px 0 5px}
table{width:100%;border-collapse:collapse}
th,td{border:1px solid #bbb;padding:5px 6px;text-align:left;vertical-align:top}
th{background:#f3eeee}
small{color:#555}
.draft{color:#b42318;font-weight:bold}
</style></head><body>
@php
    use App\Services\Operations\OperationsKpiService as Kpi;
    $logoFile = public_path(config('organisation.logo') ?? '');
    $words = ['good' => 'On target', 'bad' => 'Off target', 'none' => 'No data', 'info' => 'No target'];
@endphp
@if(is_file($logoFile))<img src="data:image/png;base64,{{ base64_encode(file_get_contents($logoFile)) }}" alt="" style="height:80px">@endif
<h1>{{ $title }}</h1>
<p>{{ $label }}{{ $branch ? ' · '.$branch->name : '' }}{{ $department ? ' · '.$department->name : '' }}<br>Figures worked out {{ $refreshed?->format('d M Y, H:i') }} (formula version {{ Kpi::FORMULA_VERSION }})</p>
@if($snapshot?->approved_at)<p>Approved by {{ $snapshot->approver?->name ?? 'a former staff member' }} on {{ $snapshot->approved_at->format('d M Y') }}</p>@else<p class="draft">{{ $snapshot ? 'DRAFT, not approved' : 'Live figures, not approved' }}</p>@endif
@if($snapshot)
<h2>Key matters</h2><div>{!! nl2br(e($snapshot->highlights ?: 'Nothing added.')) !!}</div>
<h2>Decisions needed from the Board</h2><div>{!! nl2br(e($snapshot->decisions ?: 'None.')) !!}</div>
@endif
@if($overview ?? null)
<h2>At a glance</h2>
<table><tr>@foreach($overview['cards'] as $c)<td><small>{{ $c['label'] }}</small><br><strong>{{ \App\Services\Planning\PerformanceOverview::show($c) }}</strong><br><small>{{ $c['detail'] }}</small></td>@endforeach</tr></table>
@foreach($overview['sections'] as $s)
<h2>{{ $s['title'] }}</h2>
@if($s['note'])<p><small>{{ $s['note'] }}</small></p>@endif
@if($s['rows'])<table><thead><tr>@foreach($s['columns'] as $name => $kind)<th>{{ $name }}</th>@endforeach</tr></thead><tbody>@foreach($s['rows'] as $row)<tr>@foreach(array_values($s['columns']) as $i => $kind)<td>{{ $kind === '%' ? ($row[$i] === null ? '-' : \App\Support\ReportFile::cell($row[$i]).'%') : \App\Support\ReportFile::cell($row[$i]) }}</td>@endforeach</tr>@endforeach</tbody></table>@endif
@endforeach
<h2>Operations</h2>
@endif
<table><thead><tr><th>Measure</th><th>Actual</th><th>Target</th><th>Status</th></tr></thead><tbody>
@foreach($metrics as $m)<tr><td>{{ $m['label'] }}<br><small>{{ $m['detail'] }}{{ ($branch || $department) && ! $m['scoped'] ? ' · whole organisation' : '' }}</small></td><td>{{ Kpi::show($m) }}</td><td>{{ Kpi::show($m, 'target') }}</td><td>{{ $words[Kpi::status($m)] }}</td></tr>@endforeach
</tbody></table>
@if($compare->isNotEmpty())
<h2>Branch comparison (now)</h2>
<table><thead><tr><th>Branch</th><th>Records</th><th>Open</th><th>Overdue</th><th>Awaiting check</th></tr></thead><tbody>@foreach($compare as $c)<tr><td>{{ $c['name'] }}</td><td>{{ $c['total'] }}</td><td>{{ $c['open'] }}</td><td>{{ $c['overdue'] }}</td><td>{{ $c['check'] }}</td></tr>@endforeach</tbody></table>
@endif
@if($overdue->isNotEmpty())
<h2>Overdue, oldest first</h2>
<table><thead><tr><th>Record</th><th>Owner</th><th>Due</th></tr></thead><tbody>@foreach($overdue as $r)<tr><td>{{ $r->reference }} {{ $r->title }}</td><td>{{ $r->owner?->name ?? 'Not assigned' }}</td><td>{{ $r->due_date->format('d M Y') }}</td></tr>@endforeach</tbody></table>
@endif
</body></html>
