<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<title>Procurement report {{ $pr->request_number }}</title>
<style>
@page{margin:24px 28px}
body{font-family:DejaVu Sans,sans-serif;font-size:9px;color:#1d2939}
h1{font-size:16px;margin:0 0 4px;color:#7a0000}
h2{font-size:12px;margin:14px 0 4px;color:#7a0000;border-bottom:1px solid #e4e7ec;padding-bottom:2px}
h3{font-size:10px;margin:8px 0 2px}
table{width:100%;border-collapse:collapse;margin:4px 0 8px}
th,td{border:1px solid #e4e7ec;padding:3px 4px;text-align:left;vertical-align:top}
thead th,.rpt-kv th{background:#f2f4f7}
.rpt-muted{color:#667085}
p{margin:3px 0}
</style>
</head>
<body>
<p class="rpt-muted">{{ config('app.name', 'ElevateHer360') }} · Procurement</p>
<h1>Procurement process report · {{ $pr->request_number }}</h1>
@include('admin.procurement.partials.report-body')
</body>
</html>
