@extends('layouts.admin')
@section('title','My weekly report | ElevateHer360')
@section('content')
@php
    $n = fn ($v) => $v === null ? '-' : rtrim(rtrim(number_format((float) $v, 2), '0'), '.');
    $statuses = \App\Services\WeeklyReportService::TASK_STATUSES;
    $future = $monday->isFuture();
    $friday = \App\Models\WeeklyReport::friday($monday);
    $f = fn ($name) => old('week') === $monday->toDateString() ? old($name) : $report->$name;
@endphp
<div class="admin-page-header"><div><span class="admin-eyebrow">People &amp; Performance</span><h1>My weekly report</h1><p>Your week's tasks are listed for you. Plan the hours and deliverables at the start of the week, add what was achieved, and submit by the end of Friday.</p></div>
<div class="admin-page-actions">@if($report->exists && ! $report->isEditable())<x-export-buttons :formats="[]"><a href="{{ route('staff.weekly.pdf', $report) }}"><i class="fas fa-file-pdf" aria-hidden="true"></i> Export PDF</a></x-export-buttons>@endif @if($report->isEditable())<button type="button" class="btn btn-primary" data-modal-open="addActivity"><i class="fas fa-plus" aria-hidden="true"></i> Add activity</button>@endif</div></div>
@include('staff.weekly._nav')
<div class="admin-panel pl-head"><div><span class="status-chip {{ ['accepted' => 'approved', 'submitted' => 'pending', 'returned' => 'cancelled'][$report->status] ?? 'draft' }}">{{ \App\Models\WeeklyReport::STATUSES[$report->status] }}</span> Due {{ $friday->format('l d M') }} · Reviewed by {{ $reviewers ?: 'nobody yet. Ask HR to set your supervisor.' }}
@if($report->review_comment)<p class="pl-text"><strong>{{ $report->reviewer?->name }}:</strong> {{ $report->review_comment }}</p>@endif</div>
@if($report->status === 'submitted')<form method="POST" action="{{ route('staff.weekly.withdraw', $report) }}">@csrf<button class="btn btn-outline btn-sm">Take back to change</button></form>@endif</div>

@if($targets->isNotEmpty())
<div class="admin-panel"><h2 style="font-size:1.02rem;margin-top:0">My targets for {{ $friday->format('F Y') }}</h2><div class="admin-table-wrap"><table class="admin-table"><thead><tr><th>KPI</th><th>This month</th><th>This quarter</th><th>Overall</th></tr></thead><tbody>
@foreach($targets as $row)@php $o = $row['overview']; $pair = fn ($p) => $p === null || ($p['target'] === null && $p['achieved'] === null) ? 'No target' : $n($p['achieved'] ?? 0).' of '.$n($p['target']); @endphp
<tr><td><strong>{{ $row['kpi']->title }}</strong><small class="admin-cell-hint">{{ $row['kpi']->unit }}</small></td><td>{{ $pair($o['month']) }}</td><td>{{ $pair($o['quarter']) }}</td><td>{{ $n($o['achieved']) }} of {{ $n($o['target']) }}@if($o['percent'] !== null)<span class="pl-bar"><span style="width:{{ $o['percent'] }}%"></span></span>@endif</td></tr>@endforeach
</tbody></table></div><p class="pl-text">Only results in accepted reports are counted here.</p></div>
@endif

@if(! $report->isEditable())
@include('staff.weekly._items', ['items' => $rows])
@else
<form method="POST" action="{{ route('staff.weekly.save') }}" enctype="multipart/form-data">@csrf @method('PUT')<input type="hidden" name="week" value="{{ $monday->toDateString() }}">
<div class="admin-panel"><div class="form-group"><label for="wr-priorities">Priorities for the week</label><textarea id="wr-priorities" name="priorities" rows="2">{{ $f('priorities') }}</textarea></div></div>
<div class="admin-panel"><h2 style="font-size:1.02rem;margin-top:0">Activities</h2>
@forelse($rows as $item)
@php
    $task = $item->task; $mine = $task && (int) $task->assigned_to === auth()->id(); $id = $item->task_id; $kpi = $task?->staffKpi ?? $item->staffKpi;
    $v = fn ($name) => old('week') === $monday->toDateString() ? old("items.$id.$name") : $item->$name;
    $countable = $kpi && $kpi->status === 'approved' && $kpi->target_value !== null;
@endphp
@if(! $mine)<div class="wr-item"><strong>{{ $item->title }}</strong><p class="pl-text">{{ $item->achievement }}</p></div>
@else
<div class="wr-item" @if($v('left_out')) data-out @endif>
<div class="pl-head"><div><strong>{{ $task->title }}</strong><div class="pl-meta"><span>{{ $kpi ? 'KPI: '.$kpi->title : 'Not linked to a KPI' }}</span>@if($task->due_date)<span>Due {{ $task->whenLabel('due') }}</span>@endif</div></div>
<label style="display:flex;gap:6px;align-items:center;font-size:.8rem"><input type="hidden" name="items[{{ $id }}][left_out]" value="0"><input type="checkbox" style="width:auto" name="items[{{ $id }}][left_out]" value="1" @checked($v('left_out')) onchange="this.closest('.wr-item').toggleAttribute('data-out', this.checked)"> Leave out of the report</label></div>
<div class="modal-grid" style="margin-top:10px">
<div class="form-group"><label for="wi{{ $id }}-d">Expected deliverable</label><input id="wi{{ $id }}-d" name="items[{{ $id }}][deliverable]" maxlength="500" value="{{ $v('deliverable') }}"></div>
<div class="form-group"><label for="wi{{ $id }}-h">Estimated hours</label><input id="wi{{ $id }}-h" type="number" step="0.25" min="0" max="80" name="items[{{ $id }}][estimated_hours]" value="{{ $v('estimated_hours') === null ? '' : (float) $v('estimated_hours') }}"></div>
@unless($future)
<div class="form-group full"><label for="wi{{ $id }}-a">What was achieved, or why it was not done</label><textarea id="wi{{ $id }}-a" name="items[{{ $id }}][achievement]" rows="2">{{ $v('achievement') }}</textarea></div>
<div class="form-group"><label for="wi{{ $id }}-s">Status</label><select id="wi{{ $id }}-s" name="items[{{ $id }}][task_status]">@php $now = old("items.$id.task_status", \App\Services\WeeklyReportService::shownStatus($task->status)); @endphp @foreach($statuses as $key => $label)<option value="{{ $key }}" @selected($now === $key)>{{ $label }}</option>@endforeach</select></div>
@if($countable)<div class="form-group"><label for="wi{{ $id }}-n">{{ $kpi->target_type === 'level' ? 'Latest figure' : 'Result this week' }}{{ $kpi->unit ? ' ('.$kpi->unit.')' : '' }}</label><input id="wi{{ $id }}-n" type="number" step="any" min="0" name="items[{{ $id }}][achieved_value]" value="{{ $v('achieved_value') === null ? '' : (float) $v('achieved_value') }}"></div>@endif
<div class="form-group"><label for="wi{{ $id }}-e">Evidence</label><input id="wi{{ $id }}-e" name="items[{{ $id }}][evidence]" maxlength="5000" value="{{ $v('evidence') }}" placeholder="Link, or where it can be found"></div>
<div class="form-group"><label for="wi{{ $id }}-f">Evidence files</label><x-many-files :name="'items['.$id.'][file]'" :id="'wi'.$id.'-f'" accept=".pdf,.jpg,.jpeg,.png,.doc,.docx,.xls,.xlsx,.csv" /><small class="form-hint">You can choose several, up to 10 MB each.@if($item->evidence_path) New files replace the attached ones.@endif</small>@if($item->evidence_path)<small class="form-hint">Attached: <a href="{{ route('staff.weekly.evidence', $item) }}">{{ $item->evidence_name }}</a>@include('partials.more-files', ['record' => $item, 'url' => route('staff.weekly.evidence', $item)])</small>@endif</div>
@endunless
</div></div>
@endif
@empty<div class="admin-empty"><strong>No tasks for this week yet</strong><span>Add an activity to start your plan.</span></div>@endforelse
</div>
@unless($future)
<div class="admin-panel"><div class="modal-grid">@foreach(['challenges' => 'Challenges', 'solutions' => 'Solutions tried or proposed', 'support_needed' => 'Support needed from my supervisor'] as $name => $label)<div class="form-group full"><label for="wr-{{ $name }}">{{ $label }}</label><textarea id="wr-{{ $name }}" name="{{ $name }}" rows="2">{{ $f($name) }}</textarea></div>@endforeach</div></div>
@endunless
<div class="admin-panel pl-actions"><button class="btn {{ $future ? 'btn-primary' : 'btn-outline' }}"><i class="fas fa-floppy-disk" aria-hidden="true"></i> {{ $future ? 'Save plan' : 'Save' }}</button>@unless($future)<button name="submit" value="1" class="btn btn-primary"><i class="fas fa-paper-plane" aria-hidden="true"></i> Submit report</button>@endunless</div>
</form>
<div class="eh-modal" id="addActivity" aria-hidden="true" role="dialog" aria-modal="true" aria-labelledby="addActivity-h"><div class="eh-modal-dialog"><form method="POST" action="{{ route('staff.tasks.store') }}">@csrf<input type="hidden" name="priority" value="medium">
<div class="eh-modal-header"><div><h2 id="addActivity-h">Add activity</h2><p>It is also added to My Tasks. Save your report first if you have typed anything.</p></div><button type="button" class="eh-modal-close" data-modal-close aria-label="Close"><i class="fas fa-xmark"></i></button></div>
<div class="eh-modal-body"><div class="modal-grid"><div class="form-group full"><label for="aa-t">Activity *</label><input id="aa-t" name="title" maxlength="190" required></div>
<div class="form-group full"><label for="aa-k">KPI</label><select id="aa-k" name="kpi"><option value="">Not linked</option>@foreach($linkable as $k)<option value="{{ $k['key'] }}">{{ $k['kra'] }}: {{ $k['title'] }}</option>@endforeach</select></div>
<div class="form-group"><label for="aa-s">Start</label><input id="aa-s" type="date" name="start_date" value="{{ $monday->toDateString() }}"></div><div class="form-group"><label for="aa-d">Due *</label><input id="aa-d" type="date" name="due_date" value="{{ $friday->toDateString() }}" required></div></div></div>
<div class="eh-modal-footer"><button type="button" class="btn btn-outline" data-modal-close>Cancel</button><button class="btn btn-primary">Add activity</button></div></form></div></div>
@endif
@if($history->isNotEmpty())<details class="admin-panel"><summary><strong>My recent reports</strong></summary><ul class="pl-diff">@foreach($history as $h)<li><a href="{{ route('staff.weekly.index', ['week' => $h->week_start->toDateString()]) }}">{{ $h->range() }}</a> · {{ \App\Models\WeeklyReport::STATUSES[$h->status] }}</li>@endforeach</ul></details>@endif
@endsection
