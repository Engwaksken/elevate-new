@extends('layouts.admin')
@section('title','KPIs for '.($employee->user?->name ?? 'staff member').' | ElevateHer360')
@section('content')
@php
    $name = $employee->user?->name ?? 'this staff member';
    $statusLabels = ['draft' => 'Draft', 'submitted' => 'Awaiting approval', 'approved' => 'Approved', 'returned' => 'Returned'];
    $totalWeight = (float) $kpis->sum('weight');
    $balanced = abs($totalWeight - 100) < 0.01;
    // After a refused save, reopen the same form with what was typed.
    $typed = null;
    if ($errors->any()) {
        $old = array_filter(\Illuminate\Support\Arr::only((array) old(), array_keys(\App\Models\StaffKpi::rules())), 'is_string');
        $old['weight'] = is_numeric($old['weight'] ?? null) ? $old['weight'] : 0;
        $old['target_value'] = is_numeric($old['target_value'] ?? null) ? $old['target_value'] : null;
        $typed = new \App\Models\StaffKpi($old);
    }
@endphp

<div class="admin-page-header">
<div>
    <span class="admin-eyebrow"><a href="{{ route('staff.kpis.staff.index') }}">Staff KPIs</a></span>
    <h1>KPIs for {{ $name }}</h1>
    <p>New KPIs are approved straight away and {{ $name }} is notified. Changing or removing an approved KPI needs {{ $name }} to agree. Supervisor: {{ $employee->supervisor?->name ?? 'not set' }}.</p>
</div>
<div class="admin-page-actions"><button type="button" class="btn btn-primary" data-modal-open="kpi-new"><i class="fas fa-plus"></i> Add KPI</button></div>
</div>

@include('staff.kpis._changes', ['only' => $employee->id])
<section class="admin-panel">
    <div class="st-section-head">
        <h2><i class="fas fa-file-signature"></i>
            @if($contract)
                {{ $contract->contract_type ? ucfirst(str_replace('_', ' ', $contract->contract_type)).' contract' : 'Contract' }}
                · {{ $contract->start_date->format('d M Y') }} – {{ $contract->end_date?->format('d M Y') ?? 'open-ended' }}
            @else
                KPIs (no contract on record)
            @endif
        </h2>
        @if($contracts->count() > 1)
            <form method="GET"><select name="contract" onchange="this.form.submit()" aria-label="Choose contract">
                @foreach($contracts as $option)
                    <option value="{{ $option->id }}" @selected($contract?->id === $option->id)>{{ $option->start_date->format('M Y') }} – {{ $option->end_date?->format('M Y') ?? 'open' }} ({{ $option->status }})</option>
                @endforeach
            </select></form>
        @endif
    </div>

    @if($kpis->isEmpty())
        <div class="admin-empty"><i class="fas fa-bullseye"></i><strong>No KPIs yet</strong><span>Add the first KPI for {{ $name }}.</span></div>
    @else
        <div class="kpi-weight {{ $balanced ? 'is-ok' : 'is-off' }}">
            <i class="fas {{ $balanced ? 'fa-circle-check' : 'fa-scale-unbalanced' }}"></i>
            Total weight {{ $totalWeight }}%{{ $balanced ? '' : ' - weights should add up to 100%' }}
        </div>
        @foreach($kpis->groupBy('kra') as $kra => $kraKpis)
            <div class="kpi-kra">
                <h3>{{ $kra }} <span>{{ (float) $kraKpis->sum('weight') }}%</span></h3>
                @foreach($kraKpis as $kpi)
                    <article class="kpi-item">
                        <div>
                            <strong>{{ $kpi->title }}</strong>
                            <div class="st-task-meta">
                                @if($kpi->target)<span><i class="fas fa-flag-checkered"></i> {{ $kpi->target }} {{ $kpi->unit }}</span>@endif
                                @if($kpi->measurement_method)<span><i class="fas fa-ruler"></i> {{ $kpi->measurement_method }}</span>@endif
                                <span><i class="fas fa-weight-hanging"></i> {{ (float) $kpi->weight }}%</span>
                            </div>
                            @include('staff.kpis._links')
                        </div>
                        <span class="kpi-status kpi-status-{{ $kpi->status }}">{{ $statusLabels[$kpi->status] ?? $kpi->status }}</span>
                        <div class="pl-actions">
                        <button type="button" class="btn btn-outline btn-sm" data-modal-open="kpi-edit-{{ $kpi->id }}"><i class="fas fa-pen"></i><span class="sr-only"> Edit {{ $kpi->title }}</span></button>
                        @if($kpi->status === 'approved')<button type="button" class="btn btn-outline btn-sm st-delete" data-modal-open="kpi-remove-{{ $kpi->id }}"><i class="fas fa-trash"></i><span class="sr-only"> Remove {{ $kpi->title }}</span></button>@endif
                        </div>
                    </article>
                @endforeach
            </div>
        @endforeach
    @endif
</section>
@include('staff.kpis._removed')

<datalist id="kra-suggestions">
    @foreach($kpis->pluck('kra')->unique() as $kra)<option value="{{ $kra }}">@endforeach
</datalist>

{{-- One form per KPI, then the form for a new one. --}}
@foreach($kpis->toBase()->push(null) as $kpi)
@php
    $modal = $kpi ? 'kpi-edit-'.$kpi->id : 'kpi-new';
    $failed = $typed && (int) old('kpi_id') === (int) $kpi?->id;
@endphp
<div class="eh-modal" id="{{ $modal }}" aria-hidden="true" role="dialog" aria-modal="true" aria-labelledby="{{ $modal }}-title" @if($failed) data-modal-autoopen @endif>
<div class="eh-modal-dialog">
<form method="POST" action="{{ $kpi ? route('staff.kpis.staff.update', $kpi) : route('staff.kpis.staff.store', $employee) }}">
    @csrf
    @if($kpi)
        @method('PUT')
        <input type="hidden" name="kpi_id" value="{{ $kpi->id }}">
    @else
        <input type="hidden" name="contract_id" value="{{ $contract?->id }}">
    @endif
    <div class="eh-modal-header">
        <div><h2 id="{{ $modal }}-title">{{ $kpi ? 'Edit KPI' : 'Add KPI' }}</h2><p>For {{ $name }}</p></div>
        <button type="button" class="eh-modal-close" data-modal-close aria-label="Close"><i class="fas fa-xmark"></i></button>
    </div>
    <div class="eh-modal-body">
        @if($failed)<div class="icm-notice" role="alert"><span><i class="fas fa-triangle-exclamation"></i> {{ $errors->first() }}</span></div>@endif
        @if($kpi && $kpi->status !== 'approved')<div class="icm-notice"><span><i class="fas fa-circle-info"></i> Status: {{ strtolower($statusLabels[$kpi->status] ?? $kpi->status) }}. Saving approves it.</span></div>@endif
        @include('staff.kpis._fields', ['prefix' => $modal, 'kpi' => $failed ? $typed : $kpi, 'approved' => $kpi?->status === 'approved'])
    </div>
    <div class="eh-modal-footer">
        @if($kpi && $kpi->status !== 'approved')<button type="submit" form="kpi-delete-{{ $kpi->id }}" class="btn btn-outline st-delete"><i class="fas fa-trash"></i> Delete</button>@endif
        <button type="button" class="btn btn-outline" data-modal-close>Cancel</button>
        <button class="btn btn-primary"><i class="fas fa-check"></i> {{ $kpi ? ($kpi->status === 'approved' ? 'Send to agree' : 'Save and approve') : 'Add and approve' }}</button>
    </div>
</form>
@if($kpi && $kpi->status !== 'approved')<form method="POST" action="{{ route('staff.kpis.staff.destroy', $kpi) }}" id="kpi-delete-{{ $kpi->id }}" data-delete-form data-confirm="Delete the KPI “{{ $kpi->title }}” for {{ $name }}? Tasks linked to it stay.">@csrf @method('DELETE')</form>@endif
</div>
</div>
@if($kpi?->status === 'approved')@include('admin.planning._remove-modal', ['id' => 'kpi-remove-'.$kpi->id, 'what' => $kpi->title, 'action' => route('staff.kpis.staff.destroy', $kpi), 'locked' => true, 'note' => $name.' is asked to agree. Once removed, the KPI and its tasks stay on record.'])@endif
@endforeach
@endsection
