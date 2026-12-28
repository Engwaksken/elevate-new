{{-- The org chart alone on landscape A4 pages: printed by the browser, or turned into a PDF. Positions come from OrgChartSheet. --}}
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="utf-8">
<title>{{ $heading }}</title>
<style>
    @page { size: A4 landscape; margin: 0; }
    * { box-sizing: border-box; }
    html, body { margin: 0; padding: 0; background: #fff; }
    body { font-family: "DejaVu Sans", Arial, sans-serif; color: #172033; -webkit-print-color-adjust: exact; print-color-adjust: exact; }
    .sheet { position: relative; width: {{ \App\Services\HR\OrgChartSheet::WIDTH }}px; height: {{ \App\Services\HR\OrgChartSheet::HEIGHT - 2 }}px; overflow: hidden; }
    .sheet + .sheet { page-break-before: always; }
    .sheet div { position: absolute; }
    .heading { left: 32px; top: 24px; font-size: 18px; line-height: 24px; font-weight: bold; color: #800000; }
    .meta { right: 32px; top: 28px; width: 400px; text-align: right; font-size: 10px; line-height: 16px; color: #475467; }
    .line { background: #98a2b3; }
    .card { border: 1px solid #98a2b3; border-top: 2px solid #800000; background: #fff; }
    .card.executive { background: #fdf5f5; border-color: #800000; }
    .text { text-align: center; white-space: nowrap; }
    .name { font-weight: bold; }
    .title { color: #344054; }
    .department { color: #667085; }
</style>
</head>
<body>
@foreach($pages as $page)
@php($s = $page['scale'])
<div class="sheet">
    <div class="heading">{{ $heading }}{{ $page['team'] ? ': '.$page['team'].' and team' : '' }}</div>
    <div class="meta">{{ now()->format('j F Y') }}@if(count($pages) > 1) | Page {{ $loop->iteration }} of {{ count($pages) }}@endif</div>
    @foreach($page['lines'] as $line)<div class="line" style="left:{{ $line['x'] }}px;top:{{ $line['y'] }}px;width:{{ $line['w'] }}px;height:{{ $line['h'] }}px"></div>
    @endforeach
    @foreach($page['cards'] as $card)<div class="card {{ $card['executive'] ? 'executive' : '' }}" style="left:{{ $card['x'] }}px;top:{{ $card['y'] }}px;width:{{ $card['w'] }}px;height:{{ $card['h'] }}px"></div>
    @foreach($card['text'] as $row)<div class="text {{ $row['class'] }}" style="left:{{ $card['x'] }}px;top:{{ round($card['y'] + $row['top'] * $s, 2) }}px;width:{{ $card['w'] }}px;height:{{ round($row['step'] * $s, 2) }}px;line-height:{{ round($row['step'] * $s, 2) }}px;font-size:{{ round($row['size'] * $s, 2) }}px">{{ $row['text'] }}</div>
    @endforeach
    @endforeach
</div>
@endforeach
</body>
</html>
