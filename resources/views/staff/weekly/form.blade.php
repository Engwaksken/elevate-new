{{-- Write my report of one week: a dialog over My weekly report (see partials/record-modal-host).
     "Add activity" is a form of its own; its fields name it, because a form cannot sit inside another. --}}
@php
    $statuses = \App\Services\WeeklyReportService::TASK_STATUSES;
    $future = $monday->isFuture();
    $friday = \App\Models\WeeklyReport::friday($monday);
    $typed = old('week') === $monday->toDateString();
    $f = fn ($name) => $typed ? old($name) : $report->$name;
    $tabs = array_filter([
        'activities' => ['label' => 'Activities ('.$items->count().')', 'icon' => 'fa-list-check', 'fields' => ['report', 'items', 'items.*']],
        'notes' => ['label' => $future ? 'Priorities' : 'Priorities and challenges', 'icon' => 'fa-comment-dots', 'fields' => ['priorities', 'challenges', 'solutions', 'support_needed']],
        'add' => ['label' => 'Add activity', 'icon' => 'fa-plus', 'fields' => ['title', 'kpi', 'start_date', 'due_date']],
        'targets' => $targets->isNotEmpty() ? ['label' => 'My targets', 'icon' => 'fa-bullseye'] : null,
    ]);
@endphp
<div class="eh-modal is-open is-wide" id="recordModal" data-record-modal data-record-modal-keep role="dialog" aria-modal="true" aria-labelledby="recordModalTitle"><div class="eh-modal-dialog eh-modal-lg" tabindex="-1">
<div class="eh-modal-header"><div><h2 id="recordModalTitle">{{ $future ? 'Plan for' : 'Report for' }} {{ $report->range() }}</h2><p>{{ \App\Models\WeeklyReport::STATUSES[$report->status] }}. Due {{ $friday->format('l d M') }}. Reviewed by {{ $reviewers ?: 'nobody yet. Ask HR to set your supervisor.' }}</p></div><button type="button" class="eh-modal-close" data-modal-close aria-label="Close"><i class="fas fa-xmark" aria-hidden="true"></i></button></div>
<form method="POST" action="{{ route('staff.weekly.save') }}" enctype="multipart/form-data">@csrf @method('PUT')<input type="hidden" name="week" value="{{ $monday->toDateString() }}">
<div class="eh-modal-body">
@include('partials.record-modal-messages')
@if($report->review_comment)<div class="record-modal-message is-error"><strong>{{ $report->reviewer?->name ?? 'Your supervisor' }}:</strong> {{ $report->review_comment }}</div>@endif
<x-form-tabs id="weekly-form" label="Weekly report" :tabs="$tabs">
<x-form-tab name="activities">
@forelse($items as $item)
@php
    $task = $item->task; $mine = $task && (int) $task->assigned_to === auth()->id(); $id = $item->task_id; $kpi = $task?->staffKpi ?? $item->staffKpi;
    $v = fn ($name) => $typed ? old("items.$id.$name") : $item->$name;
    $countable = $kpi && $kpi->status === 'approved' && $kpi->target_value !== null;
@endphp
@if(! $mine)<div class="wr-item"><strong>{{ $item->title }}</strong><p class="pl-text">{{ $item->achievement }}</p></div>
@else
<div class="wr-item" @if($v('left_out')) data-out @endif>
<div class="pl-head"><div><strong>{{ $task->title }}</strong><div class="pl-meta"><span>{{ $kpi ? 'KPI: '.$kpi->title : 'Not linked to a KPI' }}</span>@if($task->due_date)<span>Due {{ $task->whenLabel('due') }}</span>@endif</div></div>
<label class="wr-out"><input type="hidden" name="items[{{ $id }}][left_out]" value="0"><input type="checkbox" name="items[{{ $id }}][left_out]" value="1" @checked($v('left_out')) onchange="this.closest('.wr-item').toggleAttribute('data-out', this.checked)"> Leave out of the report</label></div>
<div class="modal-grid" style="margin-top:10px">
<div class="form-group"><label for="wi{{ $id }}-d">Expected deliverable</label><input id="wi{{ $id }}-d" name="items[{{ $id }}][deliverable]" maxlength="500" value="{{ $v('deliverable') }}" placeholder="e.g. Three signed job offers"><small class="form-hint">What should be ready at the end.</small></div>
<div class="form-group"><label for="wi{{ $id }}-h">Estimated hours</label><input id="wi{{ $id }}-h" type="number" step="0.25" min="0" max="80" name="items[{{ $id }}][estimated_hours]" value="{{ $v('estimated_hours') === null ? '' : (float) $v('estimated_hours') }}" placeholder="e.g. 6"></div>
@unless($future)
<div class="form-group full"><label for="wi{{ $id }}-a">What was achieved, or why it was not done</label><textarea id="wi{{ $id }}-a" name="items[{{ $id }}][achievement]" rows="2" placeholder="e.g. Met five employers; three agreed to take trainees">{{ $v('achievement') }}</textarea><small class="form-hint">Needed before you can submit.</small></div>
<div class="form-group"><label for="wi{{ $id }}-s">Status</label><select id="wi{{ $id }}-s" name="items[{{ $id }}][task_status]">@php $now = old("items.$id.task_status", \App\Services\WeeklyReportService::shownStatus($task->status)); @endphp @foreach($statuses as $key => $label)<option value="{{ $key }}" @selected($now === $key)>{{ $label }}</option>@endforeach</select></div>
@if($countable)<div class="form-group"><label for="wi{{ $id }}-n">{{ $kpi->target_type === 'level' ? 'Latest figure' : 'Result this week' }}{{ $kpi->unit ? ' ('.$kpi->unit.')' : '' }}</label><input id="wi{{ $id }}-n" type="number" step="any" min="0" name="items[{{ $id }}][achieved_value]" value="{{ $v('achieved_value') === null ? '' : (float) $v('achieved_value') }}" placeholder="e.g. 10"><small class="form-hint">Counts towards your KPI once the report is accepted. Add evidence for it.</small></div>@endif
<div class="form-group"><label for="wi{{ $id }}-e">Evidence</label><input id="wi{{ $id }}-e" name="items[{{ $id }}][evidence]" maxlength="5000" value="{{ $v('evidence') }}" placeholder="Link, or where it can be found"></div>
<div class="form-group"><label for="wi{{ $id }}-f">Evidence files</label><x-many-files :name="'items['.$id.'][file]'" :id="'wi'.$id.'-f'" accept=".pdf,.jpg,.jpeg,.png,.doc,.docx,.xls,.xlsx,.csv" /><small class="form-hint">You can choose several, up to 10 MB each.@if($item->evidence_path) New files replace the attached ones.@endif</small>@if($item->evidence_path)<small class="form-hint">Attached: <a href="{{ route('staff.weekly.evidence', $item) }}">{{ $item->evidence_name }}</a>@include('partials.more-files', ['record' => $item, 'url' => route('staff.weekly.evidence', $item)])</small>@endif</div>
@endunless
</div></div>
@endif
@empty<div class="admin-empty"><strong>No tasks for this week yet</strong><span>Use the Add activity tab to start your plan.</span></div>@endforelse
</x-form-tab>
<x-form-tab name="notes"><div class="modal-grid">
<div class="form-group full"><label for="wr-priorities">Priorities for the week</label><textarea id="wr-priorities" name="priorities" rows="2" placeholder="e.g. Close the Gulu placements and send the donor report">{{ $f('priorities') }}</textarea><small class="form-hint">The two or three things that matter most.</small></div>
@unless($future)@foreach(['challenges' => ['Challenges', 'e.g. Two employers postponed their interviews'], 'solutions' => ['Solutions tried or proposed', 'e.g. Moved the interviews online'], 'support_needed' => ['Support needed from my supervisor', 'e.g. An introduction to the district office']] as $name => [$label, $example])<div class="form-group full"><label for="wr-{{ $name }}">{{ $label }}</label><textarea id="wr-{{ $name }}" name="{{ $name }}" rows="2" placeholder="{{ $example }}">{{ $f($name) }}</textarea></div>@endforeach @endunless
</div></x-form-tab>
<x-form-tab name="add">
<p class="pl-text" style="margin:0 0 12px">It is also added to My Tasks. Save your report first if you have typed anything.</p>
<div class="modal-grid"><div class="form-group full"><label for="aa-t">Activity *</label><input id="aa-t" form="weekly-add" name="title" maxlength="190" required value="{{ old('title') }}" placeholder="e.g. Visit employers in Gulu"></div>
<div class="form-group full"><label for="aa-k">KPI</label><select id="aa-k" form="weekly-add" name="kpi"><option value="">Not linked</option>@foreach($linkable as $k)<option value="{{ $k['key'] }}" @selected(old('kpi') === $k['key'])>{{ $k['kra'] }}: {{ $k['title'] }}</option>@endforeach</select><small class="form-hint">Choose the KPI this work helps you reach.</small></div>
<div class="form-group"><label for="aa-s">Start</label><input id="aa-s" form="weekly-add" type="date" name="start_date" value="{{ old('start_date', $monday->toDateString()) }}"></div>
<div class="form-group"><label for="aa-d">Due *</label><input id="aa-d" form="weekly-add" type="date" name="due_date" value="{{ old('due_date', $friday->toDateString()) }}" required></div></div>
<button class="btn btn-primary" form="weekly-add" style="margin-top:14px"><i class="fas fa-plus" aria-hidden="true"></i> Add activity</button>
</x-form-tab>
@if($targets->isNotEmpty())<x-form-tab name="targets">@include('staff.weekly._targets')</x-form-tab>@endif
</x-form-tabs>
</div>
<div class="eh-modal-footer"><button type="button" class="btn btn-outline" data-modal-close>Close</button><button class="btn {{ $future ? 'btn-primary' : 'btn-outline' }}"><i class="fas fa-floppy-disk" aria-hidden="true"></i> {{ $future ? 'Save plan' : 'Save' }}</button>@unless($future)<button name="submit" value="1" class="btn btn-primary"><i class="fas fa-paper-plane" aria-hidden="true"></i> Submit report</button>@endunless</div>
</form>
<form id="weekly-add" method="POST" action="{{ route('staff.tasks.store') }}">@csrf<input type="hidden" name="priority" value="medium"></form>
</div></div>
