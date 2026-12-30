@extends('layouts.admin')
@section('title','Procurement report '.$pr->request_number.' | ElevateHer360 Administration')
@section('content')
<style>
.rpt table{width:100%;border-collapse:collapse;margin:6px 0 12px;font-size:.88rem}
.rpt th,.rpt td{border:1px solid var(--ad-border,#e4e7ec);padding:6px 8px;text-align:left;vertical-align:top}
.rpt thead th,.rpt-kv th{background:#f9fafb;font-weight:600}
.rpt h2{font-size:1.05rem;margin:20px 0 6px;color:#7a0000}
.rpt h3{font-size:.95rem;margin:12px 0 4px}
.rpt-muted{color:#667085}
@media print{.admin-page-actions,.admin-sidebar,.admin-topbar,nav{display:none!important}}
</style>
<div class="admin-page-header">
    <div><span class="admin-eyebrow"><a href="{{ route('admin.procurement.quotations.index', $pr) }}">Sourcing {{ $pr->request_number }}</a></span><h1>Procurement process report</h1><p>From request to payment for {{ $pr->request_number }}.</p></div>
    <div class="admin-page-actions"><x-export-buttons :formats="[]"><button type="button" onclick="window.print()"><i class="fas fa-print" aria-hidden="true"></i> Print</button><a href="{{ route('admin.procurement.report', [$pr, 'format' => 'pdf']) }}"><i class="fas fa-file-pdf" aria-hidden="true"></i> Download PDF</a></x-export-buttons></div>
</div>
<div class="admin-panel">@include('admin.procurement.partials.report-body')</div>
@endsection
