@extends('layouts.admin')
@section('title', $report->title.' | ElevateHer360 Administration')
@section('content')
<style>
.mr-muted{color:#667085;font-size:.85rem}
.mr-cards{display:grid;grid-template-columns:repeat(auto-fill,minmax(180px,1fr));gap:10px}
.mr-card{border:1px solid var(--ad-border,#e4e7ec);border-radius:10px;padding:12px;background:#fff}
.mr-card small{display:block;color:#667085;font-size:.75rem;text-transform:uppercase;letter-spacing:.03em}
.mr-card strong{display:block;font-size:1.4rem;margin-top:2px}
.mr-card span{color:#667085;font-size:.78rem}
.mr-story{border-left:3px solid #b42318;padding:4px 0 4px 14px;margin:12px 0}
.mr-story h3{margin:0 0 2px;font-size:1rem}
.mr-story p{margin:4px 0}
.mr-story blockquote{margin:8px 0;padding:8px 12px;background:#fef3f2;border-radius:8px;font-style:italic}
.mr-narrative textarea{width:100%;min-height:90px}
.mr-narrative-read p{white-space:pre-line;margin:0 0 12px}
</style>

<div class="admin-page-header">
    <div><span class="admin-eyebrow"><a href="{{ route('admin.meal.reports.index') }}">MEAL Reports</a> · {{ $report->typeLabel() }}</span><h1>{{ $report->title }}</h1>
        <p>{{ $report->period_start?->format('d M Y') }} – {{ $report->period_end?->format('d M Y') }}.
           Figures taken {{ $report->generated_at?->format('d M Y H:i') }}{{ $report->auto_generated ? ' automatically' : ($report->generator ? ' by '.$report->generator->name : '') }}.
           <span class="status-chip {{ $report->status }}">{{ ucfirst($report->status) }}</span>
           @if($report->isApproved()) Approved by {{ $report->approver?->name ?? '—' }} on {{ $report->approved_at?->format('d M Y') }}.@endif</p></div>
    <div class="admin-page-actions">
        <a href="{{ route('admin.meal.reports.pdf', $report) }}" class="btn btn-outline"><i class="fas fa-file-pdf"></i> Download PDF</a>
        @unless($report->isApproved())
            <form method="POST" action="{{ route('admin.meal.reports.regenerate', $report) }}">@csrf<button class="btn btn-outline"><i class="fas fa-rotate"></i> Refresh figures</button></form>
            @if($canManage)<form method="POST" action="{{ route('admin.meal.reports.approve', $report) }}">@csrf<button class="btn btn-primary"><i class="fas fa-check"></i> Approve</button></form>@endif
        @else
            @if($canManage)<form method="POST" action="{{ route('admin.meal.reports.reopen', $report) }}">@csrf<button class="btn btn-outline"><i class="fas fa-lock-open"></i> Reopen</button></form>@endif
        @endunless
    </div>
</div>

<section class="admin-panel">
    <h2 style="font-size:1.05rem;margin:0 0 10px">Narrative</h2>
    @if($report->isApproved())
        <div class="mr-narrative-read">
            @foreach(\App\Models\MealReport::NARRATIVE as $key => $label)
                @if(filled($report->narrative[$key] ?? null))<h3 style="font-size:.95rem;margin:0 0 4px">{{ $label }}</h3><p>{{ $report->narrative[$key] }}</p>@endif
            @endforeach
            @if(! collect($report->narrative ?? [])->filter()->count())<p class="mr-muted">No narrative was written.</p>@endif
        </div>
    @else
        <form method="POST" action="{{ route('admin.meal.reports.update', $report) }}" class="mr-narrative">@csrf @method('PUT')
            <p class="mr-muted" style="margin-top:0">Explain the figures for readers: what went well, what didn't and what happens next. This is saved with the report and printed in the PDF.</p>
            @foreach(\App\Models\MealReport::NARRATIVE as $key => $label)
                <div class="form-group"><label for="n-{{ $key }}">{{ $label }}</label><textarea id="n-{{ $key }}" name="narrative[{{ $key }}]">{{ old("narrative.$key", $report->narrative[$key] ?? '') }}</textarea></div>
            @endforeach
            <button class="btn btn-primary"><i class="fas fa-floppy-disk"></i> Save narrative</button>
        </form>
    @endif
</section>

@include('admin.me.reports.partials.sections', ['sections' => $report->data['sections'] ?? []])

@if($canManage)
<section class="admin-panel" style="text-align:right">
    <form method="POST" action="{{ route('admin.meal.reports.destroy', $report) }}" onsubmit="return confirm('Delete this report?')">@csrf @method('DELETE')<button class="btn btn-outline btn-sm"><i class="fas fa-trash"></i> Delete report</button></form>
</section>
@endif
@endsection
