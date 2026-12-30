@extends('layouts.admin')
@section('title','WITU Org Chart')
@section('content')
<div class="admin-page-header">
<div>
    <span class="admin-eyebrow">People</span>
    <h1>WITU Org Chart</h1>
    <p>Who reports to whom, from the supervisor on each employee record. {{ $total }} {{ Str::plural('person', $total) }}.</p>
</div>
<div class="admin-page-actions">
    @if($canManage)<a href="{{ route('admin.hr.employees.index') }}" class="btn btn-outline"><i class="fas fa-pen" aria-hidden="true"></i> Change supervisors</a>@endif
    @if($tree)
        <x-export-buttons :formats="[]"><a href="{{ route('staff.org-chart.pdf') }}" data-oc-export><i class="fas fa-file-pdf" aria-hidden="true"></i> Export PDF</a>
        <a href="{{ route('staff.org-chart.print') }}" target="_blank" data-oc-export="print"><i class="fas fa-print" aria-hidden="true"></i> Print</a></x-export-buttons>
    @endif
</div>
</div>

<section class="admin-panel oc-panel" data-oc>
    <div class="admin-toolbar oc-toolbar" data-no-mobile-compact>
        <div class="search-box"><i class="fas fa-magnifying-glass" aria-hidden="true"></i><input type="search" data-oc-filter placeholder="Find a name, job title or department..." aria-label="Find a person"></div>
        <button type="button" class="btn btn-outline btn-sm" data-oc-all="open">Expand all</button>
        <button type="button" class="btn btn-outline btn-sm" data-oc-all="close">Collapse all</button>
        <div class="oc-pager" data-oc-pager hidden>
            <button type="button" class="btn btn-outline btn-sm" data-oc-step="-1" aria-label="Page before"><i class="fas fa-chevron-left" aria-hidden="true"></i></button>
            <select data-oc-select aria-label="Page of the chart"></select>
            <button type="button" class="btn btn-outline btn-sm" data-oc-step="1" aria-label="Next page"><i class="fas fa-chevron-right" aria-hidden="true"></i></button>
        </div>
        <button type="button" class="btn btn-outline btn-sm oc-full" data-oc-full hidden><i class="fas fa-expand" aria-hidden="true"></i> Full screen</button>
    </div>
    @if($tree)
        <style>@include('staff.org-chart._sheet-style')</style>
        <div class="oc-pages" data-oc-pages data-oc-url="{{ route('staff.org-chart.print', ['screen' => 1]) }}" role="region" aria-label="Organisation chart">@include('staff.org-chart._pages')</div>
        {{-- Phones: the same people as an indented list. --}}
        <div class="oc-list">
            <ul class="oc-tree">
                @foreach($tree as $person)@include('staff.org-chart._node')@endforeach
            </ul>
        </div>
    @else
        <div class="admin-empty"><i class="fas fa-sitemap" aria-hidden="true"></i><strong>No reporting lines yet</strong><span>The chart appears once HR sets supervisors in the Employee Directory.</span></div>
    @endif
</section>

@if($unplaced)
<section class="admin-panel">
    <h2 style="margin:0 0 4px;font-size:1rem">Not on the chart yet</h2>
    <p class="admin-cell-hint" style="margin:0 0 12px">These people have no supervisor set. {{ $canManage ? 'Set one in the Employee Directory to place them.' : 'HR can set one to place them.' }}</p>
    <div class="oc-unplaced">
        @foreach($unplaced as $person)@include('staff.org-chart._card')@endforeach
    </div>
</section>
@endif
@endsection
