<!DOCTYPE html>
<html lang="en"><head><meta charset="UTF-8"><title>{{ $title }}</title>
<style>
@page{margin:26px 30px}
body{font-family:DejaVu Sans,sans-serif;font-size:8.5px;color:#1d2939}
h1{font-size:15px;margin:0;color:#7a0000}
h2{font-size:11px;margin:14px 0 4px}
table.r{width:100%;border-collapse:collapse}
table.r th,table.r td{border:1px solid #d0d5dd;padding:3px 5px;vertical-align:top;text-align:left}
table.r th{background:#f2f4f7}
table.r .num{text-align:right;white-space:nowrap}
tr.total td{font-weight:bold;background:#f9fafb}
.muted{color:#667085}
.sig{width:100%;margin-top:40px;border-spacing:20px 0}
.sig td{border-top:1px solid #667085;width:33%;padding-top:4px}
</style></head>
<body>
@php $cell = fn ($v) => \App\Support\ReportFile::cell($v); @endphp
@include('finance.documents.letterhead', ['compact' => true])
<h1>{{ $title }}</h1>
<p class="muted">{{ $subtitle }} · Generated {{ now()->format('d M Y H:i') }} by {{ auth()->user()?->name }}</p>
<table class="r"><tr>@foreach($report['stats'] as $label => $value)<td><span class="muted">{{ $label }}</span><br><strong>{{ $cell($value) }}</strong></td>@endforeach</tr></table>
@foreach($report['sections'] as $section)
<h2>{{ $section['title'] }}</h2>
@if($section['note'])
<p class="muted">{{ $section['note'] }}</p>
@endif
@if($section['rows'])
<table class="r">
    <thead><tr>@foreach($section['columns'] as $label => $number)<th class="{{ $number ? 'num' : '' }}">{{ $label }}</th>@endforeach</tr></thead>
    <tbody>
    @foreach($section['rows'] as $row)
        <tr>@foreach(array_values($section['columns']) as $i => $number)<td class="{{ $number ? 'num' : '' }}">{{ $number === '%' ? ($row[$i] === null ? '-' : $cell($row[$i]).'%') : $cell($row[$i]) }}</td>@endforeach</tr>
    @endforeach
    @if($section['total'])
        <tr class="total">@foreach(array_values($section['columns']) as $i => $number)<td class="{{ $number ? 'num' : '' }}">{{ $cell($section['total'][$i]) }}</td>@endforeach</tr>
    @endif
    </tbody>
</table>
@else
<p class="muted">Nothing to show.</p>
@endif
@endforeach
<p class="muted">{{ $report['note'] ?? '' }}</p>
@if($report['signatures'] ?? true)<table class="sig"><tr><td>Prepared by</td><td>Reviewed by</td><td>Approved by</td></tr></table>@endif
</body></html>
