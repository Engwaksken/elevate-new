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
    @include('staff.org-chart._sheet-style')
    .sheet + .sheet { page-break-before: always; }
</style>
</head>
<body>
@foreach($pages as $page)
@include('staff.org-chart._sheet', ['number' => $loop->iteration, 'count' => count($pages)])
@endforeach
</body>
</html>
