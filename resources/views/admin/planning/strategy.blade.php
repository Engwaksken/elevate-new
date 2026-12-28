@extends('layouts.admin')
@section('title','Strategic plan | ElevateHer360')
@section('content')
@php
    $num = fn ($n) => $n === null ? '-' : rtrim(rtrim(number_format((float) $n, 2), '0'), '.');
    $chip = ['draft' => 'draft', 'submitted' => 'pending', 'active' => 'active', 'closed' => 'completed'];
    $editable = $canManage && $plan && in_array($plan->status, ['draft', 'active'], true);
    $me = auth()->user();
@endphp
<div class="admin-page-header"><div><span class="admin-eyebrow">Planning &amp; Performance</span><h1>{{ $plan?->title ?? 'Strategic plan' }}</h1>
    <p>@if($plan){{ $plan->start_year }} to {{ $plan->end_year }} · <span class="status-chip {{ $chip[$plan->status] }}">{{ \App\Models\StrategicPlan::STATUSES[$plan->status] }}</span>@if($plan->approver) Approved by {{ $plan->approver->name }} on {{ $plan->approved_at->format('d M Y') }}@endif @else Goals, objectives and annual targets that every work plan and KPI serves. @endif</p></div>
    <div class="admin-page-actions">
        @if($plan)<x-export-buttons />@endif
        @if($editable)<button type="button" class="btn btn-outline" data-modal-open="planEdit"><i class="fas fa-pen" aria-hidden="true"></i> Edit plan</button><button type="button" class="btn btn-primary" data-modal-open="goalNew"><i class="fas fa-plus" aria-hidden="true"></i> Add goal</button>@endif
        @if($canManage && (! $plan || in_array($plan->status, ['active', 'closed'], true)))<button type="button" class="btn {{ $plan ? 'btn-outline' : 'btn-primary' }}" data-modal-open="planNew"><i class="fas fa-plus" aria-hidden="true"></i> New strategic plan</button>@endif
    </div></div>
@include('admin.planning._nav')

@if(! $plan)
<div class="admin-panel"><div class="admin-empty"><i class="fas fa-compass" aria-hidden="true"></i><strong>No strategic plan yet</strong><span>{{ $canManage ? 'Start one, then add its goals, objectives and indicators.' : 'It will appear here once it has been approved.' }}</span></div></div>
@else
<div class="admin-stats-grid">
    <x-stat-card label="Goals" :value="$stats['goals']" icon="fa-flag" />
    <x-stat-card label="Objectives" :value="$stats['objectives']" icon="fa-bullseye" :hint="$stats['started'].' with progress in '.$year" />
    <x-stat-card label="Average progress {{ $year }}" :value="$stats['progress'] === null ? 'No data' : $stats['progress'].'%'" icon="fa-chart-line" hint="From organizational deliverables" />
    <x-stat-card label="Indicator targets met" :value="$stats['met'].' of '.$stats['measured']" icon="fa-circle-check" :hint="$stats['indicators'] - $stats['measured'].' without a verified result'" />
</div>

@if($plan->status === 'draft' && $plan->review_comment)<div class="admin-panel" role="status"><strong>Returned for changes:</strong> {{ $plan->review_comment }}</div>@endif
@if(($plan->status === 'draft' && $canManage) || ($plan->status === 'submitted' && $canApprove))
<div class="admin-panel"><form method="POST" action="{{ route('admin.planning.strategy.step', $plan) }}" class="pl-decide">@csrf
    @if($plan->status === 'draft')<span>Submit the plan when every goal has its objectives. Somebody else approves it.</span><button name="step" value="submit" class="btn btn-primary"><i class="fas fa-paper-plane" aria-hidden="true"></i> Submit for approval</button>
    @else<input name="comment" maxlength="2000" placeholder="Comment (required when returning)" aria-label="Comment"><button name="step" value="return" class="btn btn-outline">Return</button><button name="step" value="approve" class="btn btn-primary"><i class="fas fa-check" aria-hidden="true"></i> Approve plan</button>@endif
</form></div>
@endif

<div class="admin-panel"><form method="GET" class="admin-toolbar" data-auto-filter>
    @if($plans->count() > 1)<select name="plan" aria-label="Strategic plan">@foreach($plans as $p)<option value="{{ $p->id }}" @selected($p->id === $plan->id)>{{ $p->title }} ({{ $p->start_year }} to {{ $p->end_year }})</option>@endforeach</select>@else<input type="hidden" name="plan" value="{{ $plan->id }}">@endif
    <select name="year" aria-label="Year">@foreach($plan->years() as $y)<option @selected($y === $year)>{{ $y }}</option>@endforeach</select>
    <button class="btn btn-primary btn-sm">Show</button>
</form>@if($plan->description)<p class="pl-text">{{ $plan->description }}</p>@endif</div>

@forelse($plan->goals as $goal)
<section class="admin-panel pl-goal">
    <div class="pl-head"><div><h2>{{ $goal->code ? 'Goal '.$goal->code.': ' : 'Goal: ' }}{{ $goal->title }}</h2><div class="pl-meta"><span>Responsible: {{ $goal->responsible?->name ?? 'not set' }}</span><span>{{ $goal->objectives->count() }} {{ Str::plural('objective', $goal->objectives->count()) }}</span></div></div>
    @if($editable)<div class="pl-actions"><button type="button" class="btn btn-outline btn-sm" data-modal-open="objNew{{ $goal->id }}">Add objective</button><button type="button" class="btn btn-outline btn-sm" data-modal-open="goal{{ $goal->id }}">Edit<span class="sr-only"> {{ $goal->title }}</span></button><button type="button" class="btn btn-outline btn-sm" data-modal-open="goalDel{{ $goal->id }}">Remove<span class="sr-only"> {{ $goal->title }}</span></button></div>@endif</div>
    @if($goal->description)<p class="pl-text">{{ $goal->description }}</p>@endif
    @forelse($goal->objectives as $objective)
    @php $row = $rows[$objective->id]; @endphp
    <article class="pl-objective" id="objective-{{ $objective->id }}">
        <div class="pl-head"><div><h3>{{ $objective->label() }}</h3>
            <div class="pl-meta"><span>Responsible: {{ $objective->responsible?->name ?? 'not set' }}</span><span>{{ $row['deliverables']->count() }} organizational {{ Str::plural('deliverable', $row['deliverables']->count()) }} in {{ $year }}</span></div></div>
            <div><strong>{{ $row['progress'] === null ? 'No work planned yet' : $row['progress'].'%' }}</strong>@if($row['progress'] !== null)<span class="pl-bar"><span style="width:{{ $row['progress'] }}%"></span></span>@endif</div></div>
        @if($objective->description)<p class="pl-text">{{ $objective->description }}</p>@endif
        @if($row['indicators']->isNotEmpty())
        <div class="admin-table-wrap" style="margin-top:10px"><table class="admin-table"><thead><tr><th>Indicator</th><th>Baseline</th><th>Target {{ $year }}</th><th>Verified result</th><th>Achieved</th>@if($plan->status !== 'closed')<th class="table-actions">Actions</th>@endif</tr></thead><tbody>
        @foreach($row['indicators'] as $i)
            @php $ind = $i['indicator']; $reports = $plan->status === 'active' && ($canManage || $me->hasPermission('indicators.manage') || in_array($me->id, [(int) $ind->responsible_user_id, (int) $objective->responsible_user_id], true)); $toVerify = $canVerify ? $ind->results->where('verification_status', 'submitted')->where('entered_by', '!=', $me->id) : collect(); @endphp
            <tr><td><strong>{{ $ind->name }}</strong><small class="admin-cell-hint">{{ $ind->unit_of_measure }}</small></td><td>{{ $num($ind->baseline_numeric) }}</td><td>{{ $num($i['target']?->target_numeric) }}</td>
            <td>{{ $num($i['actual']) }}@if($i['pending'])<small class="admin-cell-hint">A newer result waits for verification</small>@endif</td><td>{{ $i['percent'] === null ? 'No data' : $i['percent'].'%' }}</td>
            @if($plan->status !== 'closed')<td class="table-actions"><div class="action-group">
                @if($reports)<button type="button" class="btn btn-outline btn-sm" data-modal-open="result{{ $ind->id }}">Record result</button>@endif
                @if($editable)<button type="button" class="btn btn-outline btn-sm" data-modal-open="target{{ $ind->id }}">Set annual target</button><button type="button" class="btn btn-outline btn-sm" data-modal-open="indDel{{ $ind->id }}">Remove from plan</button>@endif
                @foreach($toVerify as $r)<form method="POST" action="{{ route('admin.indicator-results.verify', $r) }}">@csrf<button class="btn btn-outline btn-sm">Verify {{ $num($r->actual_numeric) }} ({{ $r->reporting_period }})</button></form>@endforeach
            </div></td>@endif</tr>
        @endforeach</tbody></table></div>
        @else<p class="pl-text">No indicators yet.</p>@endif
        @if($row['deliverables']->isNotEmpty())
        <details style="margin-top:10px"><summary><strong>Organizational deliverables</strong></summary><ul class="pl-diff">@foreach($row['deliverables'] as $d)<li>{{ $d->label() }} · {{ $d->department?->name ?? 'No department' }} · {{ $num($d->progress_percent) }}%</li>@endforeach</ul></details>
        @endif
        @if($editable)<div class="pl-actions" style="margin-top:10px"><button type="button" class="btn btn-outline btn-sm" data-modal-open="indNew{{ $objective->id }}">Add indicator</button><button type="button" class="btn btn-outline btn-sm" data-modal-open="obj{{ $objective->id }}">Edit<span class="sr-only"> {{ $objective->title }}</span></button><button type="button" class="btn btn-outline btn-sm" data-modal-open="objDel{{ $objective->id }}">Remove<span class="sr-only"> {{ $objective->title }}</span></button></div>@endif
    </article>
    @empty<p class="pl-text">No objectives yet.</p>@endforelse
</section>
@empty<div class="admin-panel"><div class="admin-empty"><strong>No goals yet</strong></div></div>@endforelse
@if($plan->status === 'active' && \App\Support\PlanningAccess::approves($me))<form method="POST" action="{{ route('admin.planning.strategy.step', $plan) }}" data-delete-form data-confirm="Close this strategic plan? It stays on record but takes no more changes.">@csrf<button name="step" value="close" class="btn btn-outline btn-sm">Close this strategic plan</button><input type="hidden" name="step" value="close"></form>@endif

@if($editable)
@include('admin.planning._item-modal', ['id' => 'goalNew', 'heading' => 'Add goal', 'action' => route('admin.planning.strategy.goals.store', $plan), 'item' => null])
@foreach($plan->goals as $goal)
    @include('admin.planning._item-modal', ['id' => 'goal'.$goal->id, 'heading' => 'Edit goal', 'action' => route('admin.planning.strategy.goals.update', $goal), 'item' => $goal])
    @include('admin.planning._remove-modal', ['id' => 'goalDel'.$goal->id, 'what' => $goal->title, 'action' => route('admin.planning.strategy.goals.destroy', $goal), 'note' => 'The goal is archived. Its objectives have to be removed first.'])
    @include('admin.planning._item-modal', ['id' => 'objNew'.$goal->id, 'heading' => 'Add objective', 'action' => route('admin.planning.strategy.objectives.store', $goal), 'item' => null])
    @foreach($goal->objectives as $objective)
        @include('admin.planning._item-modal', ['id' => 'obj'.$objective->id, 'heading' => 'Edit objective', 'action' => route('admin.planning.strategy.objectives.update', $objective), 'item' => $objective])
        @include('admin.planning._remove-modal', ['id' => 'objDel'.$objective->id, 'what' => $objective->title, 'action' => route('admin.planning.strategy.objectives.destroy', $objective), 'note' => 'The objective is archived and can no longer be linked to work plans or KPIs.'])
        @php $id = 'indNew'.$objective->id; $failed = $errors->any() && old('form_id') === $id; @endphp
        <div class="eh-modal" id="{{ $id }}" aria-hidden="true" role="dialog" aria-modal="true" aria-labelledby="{{ $id }}-h" @if($failed) data-modal-autoopen @endif><div class="eh-modal-dialog"><form method="POST" action="{{ route('admin.planning.strategy.indicators.store', $objective) }}">@csrf<input type="hidden" name="form_id" value="{{ $id }}">
        <div class="eh-modal-header"><div><h2 id="{{ $id }}-h">Add indicator</h2><p>{{ $objective->title }}</p></div><button type="button" class="eh-modal-close" data-modal-close aria-label="Close"><i class="fas fa-xmark"></i></button></div>
        <div class="eh-modal-body">@if($failed)<div class="icm-notice" role="alert"><span>{{ $errors->first() }}</span></div>@endif<div class="modal-grid">
            @if($freeIndicators->isNotEmpty())<div class="form-group full"><label for="{{ $id }}-old">Use an indicator MEAL already keeps</label><select id="{{ $id }}-old" name="indicator_id"><option value="">No, add a new one below</option>@foreach($freeIndicators as $f)<option value="{{ $f->id }}" @selected($failed && (int) old('indicator_id') === $f->id)>{{ trim($f->code.' '.$f->name) }}</option>@endforeach</select><small class="form-hint">Results verified in MEAL then count here without being entered again.</small></div>@endif
            <div class="form-group full"><label for="{{ $id }}-name">New indicator</label><input id="{{ $id }}-name" name="name" maxlength="255" value="{{ $failed ? old('name') : '' }}" placeholder="e.g. Women placed in decent work"></div>
            <div class="form-group"><label for="{{ $id }}-unit">Unit</label><input id="{{ $id }}-unit" name="unit_of_measure" maxlength="100" value="{{ $failed ? old('unit_of_measure') : '' }}" placeholder="e.g. women"></div>
            <div class="form-group"><label for="{{ $id }}-base">Baseline</label><input id="{{ $id }}-base" type="number" step="any" name="baseline_numeric" value="{{ $failed ? old('baseline_numeric') : '' }}"></div>
            <div class="form-group full"><label for="{{ $id }}-who">Responsible person</label><select id="{{ $id }}-who" name="responsible_user_id"><option value="">Not set</option>@foreach($staff as $s)<option value="{{ $s->id }}" @selected($failed && (int) old('responsible_user_id') === $s->id)>{{ $s->name }}</option>@endforeach</select></div>
            @foreach($plan->years() as $y)<div class="form-group"><label for="{{ $id }}-{{ $y }}">Target {{ $y }}</label><input id="{{ $id }}-{{ $y }}" type="number" step="any" min="0" name="targets[{{ $y }}]" value="{{ $failed ? old('targets.'.$y) : '' }}"></div>@endforeach
            @if($locked)@include('admin.planning._reason', ['prefix' => $id])@endif
        </div></div><div class="eh-modal-footer"><button type="button" class="btn btn-outline" data-modal-close>Cancel</button><button class="btn btn-primary">{{ $locked ? 'Send for approval' : 'Add indicator' }}</button></div></form></div></div>
        @foreach($objective->indicators as $ind)
        @include('admin.planning._remove-modal', ['id' => 'indDel'.$ind->id, 'what' => $ind->name, 'action' => route('admin.planning.strategy.indicators.destroy', $ind), 'note' => 'It leaves the strategic plan. MEAL keeps the indicator and its results.'])
        <div class="eh-modal" id="target{{ $ind->id }}" aria-hidden="true" role="dialog" aria-modal="true" aria-labelledby="target{{ $ind->id }}-h"><div class="eh-modal-dialog eh-modal-sm"><form method="POST" action="{{ route('admin.planning.strategy.targets.store', $ind) }}">@csrf
        <div class="eh-modal-header"><div><h2 id="target{{ $ind->id }}-h">Annual target</h2><p>{{ $ind->name }}</p></div><button type="button" class="eh-modal-close" data-modal-close aria-label="Close"><i class="fas fa-xmark"></i></button></div>
        <div class="eh-modal-body"><div class="modal-grid"><div class="form-group"><label for="ty{{ $ind->id }}">Year</label><select id="ty{{ $ind->id }}" name="year">@foreach($plan->years() as $y)<option @selected($y === $year)>{{ $y }}</option>@endforeach</select></div><div class="form-group"><label for="tv{{ $ind->id }}">Target *</label><input id="tv{{ $ind->id }}" type="number" step="any" min="0" name="target_numeric" required></div>
        @if($locked)@include('admin.planning._reason', ['prefix' => 't'.$ind->id])@endif</div></div>
        <div class="eh-modal-footer"><button type="button" class="btn btn-outline" data-modal-close>Cancel</button><button class="btn btn-primary">{{ $locked ? 'Send for approval' : 'Save' }}</button></div></form></div></div>
        @endforeach
    @endforeach
@endforeach
@endif
@if($plan->status === 'active')@foreach($rows as $row)@foreach($row['indicators'] as $i)
@php $ind = $i['indicator']; @endphp
@if($canManage || $me->hasPermission('indicators.manage') || in_array($me->id, [(int) $ind->responsible_user_id, (int) $row['objective']->responsible_user_id], true))
<div class="eh-modal" id="result{{ $ind->id }}" aria-hidden="true" role="dialog" aria-modal="true" aria-labelledby="result{{ $ind->id }}-h"><div class="eh-modal-dialog eh-modal-sm"><form method="POST" action="{{ route('admin.planning.strategy.results.store', $ind) }}">@csrf
<div class="eh-modal-header"><div><h2 id="result{{ $ind->id }}-h">Record result</h2><p>{{ $ind->name }}</p></div><button type="button" class="eh-modal-close" data-modal-close aria-label="Close"><i class="fas fa-xmark"></i></button></div>
<div class="eh-modal-body"><div class="modal-grid"><div class="form-group"><label for="ry{{ $ind->id }}">Year</label><select id="ry{{ $ind->id }}" name="year">@foreach($plan->years() as $y)<option @selected($y === $year)>{{ $y }}</option>@endforeach</select></div>
<div class="form-group"><label for="rv{{ $ind->id }}">Result *</label><input id="rv{{ $ind->id }}" type="number" step="any" name="actual_numeric" required><small class="form-hint">The total for the year so far.</small></div>
<div class="form-group full"><label for="re{{ $ind->id }}">Evidence *</label><textarea id="re{{ $ind->id }}" name="evidence_note" rows="3" required placeholder="Where this figure comes from"></textarea></div></div></div>
<div class="eh-modal-footer"><button type="button" class="btn btn-outline" data-modal-close>Cancel</button><button class="btn btn-primary">Send for verification</button></div></form></div></div>
@endif
@endforeach @endforeach @endif
@endif

@if($canManage)@foreach(array_filter(['planNew' => null, 'planEdit' => $editable ? $plan : false], fn ($p) => $p !== false) as $id => $p)
@php $failed = $errors->any() && old('form_id') === $id; $v = fn ($f, $default = '') => $failed ? old($f) : ($p?->getAttribute($f) ?? $default); @endphp
<div class="eh-modal" id="{{ $id }}" aria-hidden="true" role="dialog" aria-modal="true" aria-labelledby="{{ $id }}-h" @if($failed) data-modal-autoopen @endif><div class="eh-modal-dialog"><form method="POST" action="{{ $p ? route('admin.planning.strategy.update', $p) : route('admin.planning.strategy.store') }}">@csrf @if($p) @method('PUT') @endif<input type="hidden" name="form_id" value="{{ $id }}">
<div class="eh-modal-header"><div><h2 id="{{ $id }}-h">{{ $p ? 'Edit strategic plan' : 'New strategic plan' }}</h2></div><button type="button" class="eh-modal-close" data-modal-close aria-label="Close"><i class="fas fa-xmark"></i></button></div>
<div class="eh-modal-body">@if($failed)<div class="icm-notice" role="alert"><span>{{ $errors->first() }}</span></div>@endif<div class="modal-grid">
<div class="form-group full"><label for="{{ $id }}-t">Title *</label><input id="{{ $id }}-t" name="title" maxlength="255" required value="{{ $v('title', 'WITU Strategic Plan 2027-2029') }}"></div>
<div class="form-group"><label for="{{ $id }}-s">First year *</label><input id="{{ $id }}-s" type="number" name="start_year" min="2020" max="2100" required value="{{ $v('start_year', 2027) }}"></div>
<div class="form-group"><label for="{{ $id }}-e">Last year *</label><input id="{{ $id }}-e" type="number" name="end_year" min="2020" max="2109" required value="{{ $v('end_year', 2029) }}"></div>
<div class="form-group full"><label for="{{ $id }}-d">Vision or summary</label><textarea id="{{ $id }}-d" name="description" rows="3">{{ $v('description') }}</textarea></div>
@if($p && $locked)@include('admin.planning._reason', ['prefix' => $id])@endif
</div></div><div class="eh-modal-footer"><button type="button" class="btn btn-outline" data-modal-close>Cancel</button><button class="btn btn-primary">{{ $p && $locked ? 'Send for approval' : 'Save' }}</button></div></form></div></div>
@endforeach @endif
@endsection
