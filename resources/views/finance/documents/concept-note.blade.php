<!DOCTYPE html>
<html lang="en"><head><meta charset="UTF-8"><title>Concept note {{ $note->reference_number }}</title>
<style>
@page{margin:48px 60px 54px}
body{font-family:times,"Times New Roman",serif;font-size:12.5px;color:#000;line-height:1.45}
.cn-title{text-align:center;color:#00b0f0;font-weight:bold;font-size:15px;margin:22px 0 10px}
.cn-sub{text-align:center;font-style:italic;font-weight:bold;font-size:14px;margin:0 0 6px}
.cn-sub2{text-align:center;font-style:italic;font-size:13.5px;margin:0 0 18px}
h2{color:#4a6fa5;font-size:13.5px;margin:18px 0 3px}
p{margin:0 0 8px;text-align:justify}
ol,ul{margin:0 0 8px 0;padding-left:26px}
li{margin:0 0 2px;text-align:justify}
table.grid{width:100%;border-collapse:collapse;margin:4px 0 6px}
table.grid th,table.grid td{border:1px solid #000;padding:2px 5px;vertical-align:top;text-align:left}
table.grid th{font-weight:bold}
.num{text-align:right;white-space:nowrap}
.status{position:fixed;top:-30px;right:0;font-size:9px;color:#666;font-family:DejaVu Sans,sans-serif}
.approval{margin-top:24px;font-size:11px;color:#333;border-top:1px solid #999;padding-top:6px;font-family:DejaVu Sans,sans-serif}
</style></head>
<body>
<div class="status">{{ $note->reference_number }} · {{ \App\Models\ConceptNote::STATUS_LABELS[$note->status] ?? $note->status }}</div>
@include('finance.documents.concept-note-body')
</body></html>
