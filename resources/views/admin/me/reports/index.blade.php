@extends('layouts.admin')
@section('title','MEAL Reports | ElevateHer360 Administration')
@section('content')
@php
    $periodic = collect($types)->filter(fn ($t) => $t['periodic']);
@endphp
<style>
.mr-types{display:grid;grid-template-columns:repeat(auto-fill,minmax(230px,1fr));gap:12px}
.mr-type{border:1px solid var(--ad-border,#e4e7ec);border-radius:12px;padding:14px;background:#fff;display:flex;flex-direction:column;gap:6px;text-align:left;cursor:pointer;font:inherit;color:inherit}
.mr-type:hover{border-color:#b42318;box-shadow:0 2px 8px rgba(16,24,40,.06)}
.mr-type i{color:#b42318;font-size:1.1rem}
.mr-type strong{font-size:.95rem}
.mr-type span{color:#667085;font-size:.82rem;line-height:1.35}
.mr-muted{color:#667085;font-size:.85rem}
</style>

<div class="admin-page-header">
    <div><span class="admin-eyebrow">Monitoring, Evaluation, Accountability & Learning</span><h1>MEAL Reports</h1>
        <p>Generate, review and approve reports. Monthly, quarterly and annual reports are also created automatically when each period ends.</p></div>
    <div class="admin-page-actions">
        <a href="{{ route('admin.meal.stories.index') }}" class="btn btn-outline"><i class="fas fa-star"></i> Success stories</a>
        <a href="{{ route('admin.meal.dashboard') }}" class="btn btn-outline"><i class="fas fa-bullseye"></i> MEAL dashboard</a>
    </div>
</div>

<section class="admin-panel">
    <h2 style="font-size:1.05rem;margin:0 0 10px">Generate a report</h2>
    <div class="mr-types">
        @foreach($types as $key => $t)
            <button type="button" class="mr-type" data-modal-open="generateReport" data-report-type="{{ $key }}">
                <i class="fas {{ $t['icon'] }}" aria-hidden="true"></i><strong>{{ $t['label'] }}</strong><span>{{ $t['description'] }}</span>
            </button>
        @endforeach
    </div>
</section>

<section class="admin-panel">
    <form method="GET" style="display:flex;gap:10px;flex-wrap:wrap;align-items:end;margin-bottom:12px">
        <div class="form-group" style="margin:0;min-width:220px"><label for="f-type">Type</label><select id="f-type" name="type"><option value="">All reports</option>@foreach($types as $key => $t)<option value="{{ $key }}" @selected(request('type') === $key)>{{ $t['label'] }}</option>@endforeach</select></div>
        <div class="form-group" style="margin:0;min-width:160px"><label for="f-status">Status</label><select id="f-status" name="status"><option value="">Any</option><option value="draft" @selected(request('status') === 'draft')>Draft</option><option value="approved" @selected(request('status') === 'approved')>Approved</option></select></div>
        <button class="btn btn-outline"><i class="fas fa-filter"></i> Filter</button>
    </form>
    <div class="admin-table-wrap"><table class="admin-table">
        <thead><tr><th>Report</th><th>Type</th><th>Period</th><th>Status</th><th>Generated</th><th></th></tr></thead>
        <tbody>
        @forelse($reports as $report)
            <tr>
                <td><a href="{{ route('admin.meal.reports.show', $report) }}"><strong>{{ $report->title }}</strong></a></td>
                <td>{{ $report->typeLabel() }}</td>
                <td>{{ $report->period_label }}</td>
                <td><span class="status-chip {{ $report->status }}">{{ ucfirst($report->status) }}</span></td>
                <td><small>{{ $report->generated_at?->format('d M Y H:i') }}<br>{{ $report->auto_generated ? 'Automatically' : ($report->generator?->name ?? '—') }}</small></td>
                <td style="white-space:nowrap"><a href="{{ route('admin.meal.reports.show', $report) }}" class="btn btn-outline btn-sm">Open</a> <a href="{{ route('admin.meal.reports.pdf', $report) }}" class="btn btn-outline btn-sm"><i class="fas fa-file-pdf"></i> PDF</a></td>
            </tr>
        @empty
            <tr><td colspan="6"><div class="admin-empty">No reports yet. Choose a report type above to generate one.</div></td></tr>
        @endforelse
        </tbody>
    </table></div>
    {{ $reports->links() }}
</section>

<div class="eh-modal" id="generateReport" aria-hidden="true" @if($errors->any()) data-modal-autoopen @endif><div class="eh-modal-dialog"><div class="eh-modal-header"><div><h2>Generate a report</h2><p>The figures are taken from the system now. You can refresh them while the report is a draft.</p></div><button type="button" class="eh-modal-close" data-modal-close aria-label="Close"><i class="fas fa-xmark"></i></button></div>
<form method="POST" action="{{ route('admin.meal.reports.store') }}">@csrf
<div class="eh-modal-body">
    <div class="form-group"><label for="g-type">Report type *</label>
        <select id="g-type" name="type" required>@foreach($types as $key => $t)<option value="{{ $key }}" data-periodic="{{ $t['periodic'] }}" @selected(old('type') === $key)>{{ $t['label'] }}</option>@endforeach</select>
        @error('type')<small class="form-error">{{ $message }}</small>@enderror</div>
    <div class="form-group" data-when="month"><label for="g-month">Month</label><input id="g-month" type="month" data-period-input value="{{ now()->subMonthNoOverflow()->format('Y-m') }}"><small class="mr-muted">Any month; defaults to last month.</small></div>
    <div class="form-group" data-when="quarter"><label for="g-quarter">Quarter</label><select id="g-quarter" data-period-input>@for($i = 0; $i < 8; $i++)@php($q = now()->subQuarters($i)->startOfQuarter())<option value="{{ $q->toDateString() }}" @selected($i === 1)>Q{{ $q->quarter }} {{ $q->year }}</option>@endfor</select></div>
    <div class="form-group" data-when="year"><label for="g-year">Year</label><select id="g-year" data-period-input>@for($y = now()->year; $y >= now()->year - 5; $y--)<option value="{{ $y }}-01-01">{{ $y }}</option>@endfor</select></div>
    <input type="hidden" name="period_date" id="g-period-date" value="{{ old('period_date') }}">
    <div data-when="range" style="display:grid;grid-template-columns:1fr 1fr;gap:10px">
        <div class="form-group"><label for="g-from">From</label><input id="g-from" type="date" name="from" value="{{ old('from', now()->startOfYear()->toDateString()) }}"></div>
        <div class="form-group"><label for="g-to">To</label><input id="g-to" type="date" name="to" value="{{ old('to', now()->toDateString()) }}">@error('to')<small class="form-error">{{ $message }}</small>@enderror</div>
    </div>
    <div class="form-group" data-when-type="course_call"><label for="g-call">Course call</label><select id="g-call" name="course_call_id"><option value="">All calls open in the period</option>@foreach($calls as $call)<option value="{{ $call->id }}" @selected((int) old('course_call_id') === $call->id)>{{ $call->title }}</option>@endforeach</select><small class="mr-muted">Choosing one call reports on all its applications, whatever the dates.</small></div>
</div>
<div class="eh-modal-footer"><button type="button" class="btn btn-outline" data-modal-close>Cancel</button><button class="btn btn-primary"><i class="fas fa-wand-magic-sparkles"></i> Generate</button></div>
</form></div></div>

<script>
(() => {
    const type = document.getElementById('g-type');
    const hidden = document.getElementById('g-period-date');
    const sync = () => {
        const unit = type.selectedOptions[0]?.dataset.periodic || 'range';
        document.querySelectorAll('#generateReport [data-when]').forEach(el => el.hidden = el.dataset.when !== unit);
        document.querySelectorAll('#generateReport [data-when-type]').forEach(el => el.hidden = el.dataset.whenType !== type.value);
        const input = document.querySelector(`#generateReport [data-when="${unit}"] [data-period-input]`);
        hidden.value = input ? (unit === 'month' ? input.value + '-01' : input.value) : '';
    };
    type.addEventListener('change', sync);
    document.querySelectorAll('#generateReport [data-period-input]').forEach(el => el.addEventListener('change', sync));
    document.querySelectorAll('[data-report-type]').forEach(btn => btn.addEventListener('click', () => { type.value = btn.dataset.reportType; sync(); }));
    sync();
})();
</script>
@endsection
