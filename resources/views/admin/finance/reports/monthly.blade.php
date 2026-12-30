@extends('layouts.admin')
@section('title', $title.' | ElevateHer360 Administration')
@section('content')
<div class="admin-page-header">
    <div><span class="admin-eyebrow">Finance reports</span><h1>{{ $title }}</h1><p>{{ $intro }} <strong>{{ $subtitle }}</strong></p></div>
    <div class="admin-page-actions">
        <x-export-buttons :formats="[]"><a href="{{ route('admin.finance.reports.monthly', ['report' => $key, 'format' => 'csv'] + $filters) }}"><i class="fas fa-file-csv" aria-hidden="true"></i> Export CSV</a>
        <a href="{{ route('admin.finance.reports.monthly', ['report' => $key, 'format' => 'pdf'] + $filters) }}"><i class="fas fa-file-pdf" aria-hidden="true"></i> Export PDF</a></x-export-buttons>
    </div>
</div>
@include('admin.finance.partials.nav')
@include('admin.finance.partials.reports-nav')
@if($errors->any())<div class="alert alert-danger" role="alert">{{ $errors->first() }}</div>@endif
<form method="GET" class="admin-toolbar">
    <label>{{ $key === 'audit' ? 'From' : 'Month' }} <input type="month" name="month" value="{{ $filters['month'] }}" required></label>
    @if($key === 'audit')<label>to <input type="month" name="to_month" value="{{ $filters['to_month'] }}"></label>@endif
    <select name="currency" aria-label="Currency">@foreach($currencies as $c)<option @selected($filters['currency'] === $c)>{{ $c }}</option>@endforeach</select>
    <button class="btn btn-primary btn-sm">Apply</button>
</form>
@include('admin.finance.partials.report-tables')
@endsection
