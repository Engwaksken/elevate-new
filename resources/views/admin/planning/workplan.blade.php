@extends('layouts.admin')
@section('title',$plan->title.' | ElevateHer360')
@section('content')
@php
    $num = fn ($n) => $n === null ? '-' : rtrim(rtrim(number_format((float) $n, 2), '0'), '.');
    $organization = $plan->level === 'organization';
    $running = $plan->isRunning();
    $live = $plan->activities->where('status', '!=', 'cancelled');
    $spent = fn ($a) => $a->budgetLines->sum(fn ($l) => ($positions[$l->id]['spent'] ?? 0) + ($positions[$l->id]['committed'] ?? 0));
@endphp
<div class="admin-page-header"><div><span class="admin-eyebrow"><a href="{{ route('admin.planning.workplans.index', ['year' => $plan->financial_year]) }}">Work plans {{ $plan->financial_year }}</a></span><h1>{{ $plan->title }}</h1>
<p><span class="status-chip {{ $plan->status }}">{{ \App\Http\Controllers\Admin\Planning\PlanningWorkplanController::statusLabel($plan) }}</span> {{ $organization ? 'Prepared by '.($plan->creator?->name ?? 'nobody on record') : 'Lead: '.($plan->department?->head?->name ?? 'not set') }}@if($plan->approver) · Approved by {{ $plan->approver->name }} on {{ $plan->approved_at->format('d M Y') }}@endif</p></div>
<div class="admin-page-actions"><x-export-buttons />@if($canEdit)<button type="button" class="btn btn-primary" data-modal-open="delNew"><i class="fas fa-plus" aria-hidden="true"></i> Add deliverable</button>@endif</div></div>
@include('admin.planning._nav')
<div class="admin-stats-grid">
    <x-stat-card label="Deliverables" :value="$live->count()" icon="fa-list-check" :hint="$live->where('status', 'completed')->count().' completed'" />
    <x-stat-card label="Progress" :value="number_format((float) $plan->progress_percent).'%'" icon="fa-chart-line" />
    <x-stat-card label="Overdue" :value="$late->count()" icon="fa-triangle-exclamation" :tone="$late->count() ? 'danger' : 'success'" />
    @if($money)@foreach($live->groupBy(fn ($a) => $a->currency ?: 'UGX') as $currency => $group)<x-stat-card label="Budget ({{ $currency }})" :value="\App\Support\FinanceAccess::compact($group->sum('budget'))" icon="fa-coins" />@endforeach @endif
</div>
@if($pending)<div class="admin-panel" role="status"><i class="fas fa-hourglass-half" aria-hidden="true"></i> {{ $pending }} {{ Str::plural('change', $pending) }} to this plan {{ $pending === 1 ? 'waits' : 'wait' }} for a decision. <a href="{{ route('admin.planning.changes.index', ['status' => 'pending']) }}">Open plan changes</a></div>@endif
@if($plan->description)<div class="admin-panel"><strong>Priorities</strong><p class="pl-text">{{ $plan->description }}</p></div>@endif
@if($plan->status === 'draft' && $canEdit)
<div class="admin-panel"><form method="POST" action="{{ route('admin.planning.workplans.submit', $plan) }}" class="pl-decide">@csrf<span>Approved by: {{ $approvers ?: 'nobody yet. Ask an administrator to check the supervisor or the planning approval permission.' }}</span><button class="btn btn-primary"><i class="fas fa-paper-plane" aria-hidden="true"></i> Submit for approval</button></form></div>
@endif
@if($canApprove)
<div class="admin-panel"><form method="POST" action="{{ route('admin.planning.workplans.decide', $plan) }}" class="pl-decide">@csrf<input name="comments" maxlength="2000" placeholder="Comment (required when returning)" aria-label="Comment"><button name="decision" value="return" class="btn btn-outline">Return</button><button name="decision" value="approve" class="btn btn-primary"><i class="fas fa-check" aria-hidden="true"></i> Approve work plan</button></form></div>
@endif
<div class="admin-panel"><div class="admin-table-wrap"><table class="admin-table"><thead><tr><th>Deliverable</th><th>{{ $organization ? 'Strategic objective' : 'Contributes to' }}</th><th>Responsible</th><th>Deadline</th><th>Target</th><th>Progress</th>@if($money)<th>Budget</th>@endif<th>Status</th>@if($canEdit || $reportable->isNotEmpty())<th class="table-actions">Actions</th>@endif</tr></thead><tbody>
@forelse($plan->activities as $a)
<tr><td><strong>{{ $a->label() }}</strong>@if($a->expected_output)<small class="admin-cell-hint">{{ Str::limit($a->expected_output, 140) }}</small>@endif<small class="admin-cell-hint">{{ $a->staff_kpis_count }} approved {{ $a->staff_kpis_count === 1 ? 'KPI' : 'KPIs' }} linked</small>@if($open = $actions[$a->id] ?? 0)<small class="admin-cell-hint"><a href="{{ route('admin.planning.actions.index', ['deliverable' => $a->id]) }}">{{ $open }} open {{ Str::plural('action', $open) }}</a></small>@endif
@if($organization && $a->contributions->isNotEmpty())<details><summary>Departmental deliverables</summary><ul class="pl-diff">@foreach($a->contributions->filter(fn ($c) => $c->status !== 'cancelled' && \App\Support\PlanningAccess::canViewPlan(auth()->user(), $c->workplan)) as $c)<li>{{ $c->workplan->department?->name }}: {{ $c->label() }} · {{ $num($c->progress_percent) }}%{{ $c->workplan->isRunning() || $c->workplan->status === 'completed' ? '' : ' (plan not approved yet)' }}</li>@endforeach</ul></details>@endif
@if($a->actual_output || $a->challenges || $a->next_action)<details><summary>Latest report</summary><p class="pl-text">{{ $a->actual_output }}</p>@if($a->challenges)<p class="pl-text"><strong>Challenges:</strong> {{ $a->challenges }}</p>@endif @if($a->next_action)<p class="pl-text"><strong>Next:</strong> {{ $a->next_action }}</p>@endif</details>@endif</td>
<td>{{ $organization ? ($a->strategicObjective?->label() ?? 'Not linked') : ($a->parent?->label() ?? 'Not linked') }}@unless($organization)@if($o = $a->objective())<small class="admin-cell-hint">Objective: {{ $o->label() }}</small>@endif @endunless</td>
<td>{{ $a->responsible?->name ?? 'Not set' }}@if($organization && $a->department)<small class="admin-cell-hint">{{ $a->department->name }}</small>@endif</td>
<td class="{{ $late->contains($a->id) ? 'pl-late' : '' }}">{{ $a->end_date?->format('d M Y') ?? '-' }}</td>
<td>@if($a->target_value !== null){{ $num($a->achieved_value ?? 0) }} of {{ $num($a->target_value) }} {{ $a->unit }}@else - @endif</td>
<td><strong>{{ number_format((float) $a->progress_percent) }}%</strong><span class="pl-bar"><span style="width:{{ min(100, (float) $a->progress_percent) }}%"></span></span>@if($calculated->contains($a->id))<small class="admin-cell-hint">From departments</small>@elseif($fromKpis->has($a->id))<small class="admin-cell-hint">{{ $num($fromKpis[$a->id]) }} from weekly reports</small>@endif</td>
@if($money)<td>{{ $a->budget === null ? '-' : ($a->currency ?: 'UGX').' '.number_format((float) $a->budget) }}@if($a->budgetLines->isNotEmpty())<small class="admin-cell-hint">Used or committed: {{ number_format($spent($a)) }}</small>@endif</td>@endif
<td><span class="status-chip {{ $late->contains($a->id) ? 'cancelled' : $a->status }}">{{ $late->contains($a->id) ? 'Overdue' : ucfirst(str_replace('_', ' ', $a->status)) }}</span></td>
@if($canEdit || $reportable->isNotEmpty())<td class="table-actions"><div class="action-group">@if($a->status !== 'cancelled')
@if($reportable->contains($a->id))<button type="button" class="btn btn-outline btn-sm" data-modal-open="rep{{ $a->id }}">Report progress</button>@endif
@if($canEdit)<button type="button" class="btn btn-outline btn-sm" data-modal-open="del{{ $a->id }}">Edit</button><button type="button" class="btn btn-outline btn-sm" data-modal-open="rem{{ $a->id }}">Remove</button>@endif @endif</div></td>@endif</tr>
@empty<tr><td colspan="9"><div class="admin-empty">No deliverables yet.</div></td></tr>@endforelse
</tbody></table></div></div>
@if($plan->approvals->isNotEmpty())<details class="admin-panel"><summary><strong>Approval history</strong></summary><ul class="pl-diff">@foreach($plan->approvals as $h)<li>{{ $h->acted_at?->format('d M Y H:i') }} · {{ ucfirst($h->action) }} by {{ $h->user?->name }}@if($h->comments): {{ $h->comments }}@endif</li>@endforeach</ul></details>@endif
@if($canClose)<form method="POST" action="{{ route('admin.planning.workplans.close', $plan) }}" data-delete-form data-confirm="Close this work plan? It stays on record but takes no more changes.">@csrf<button class="btn btn-outline btn-sm">Close this work plan</button></form>@endif

@if($canEdit)@foreach($plan->activities->where('status', '!=', 'cancelled')->toBase()->push(null) as $a)
@php $id = $a ? 'del'.$a->id : 'delNew'; $failed = $errors->any() && old('form_id') === $id; $v = fn ($f) => $failed ? old($f) : (($x = $a?->getAttribute($f)) instanceof \Carbon\CarbonInterface ? $x->toDateString() : (is_numeric($x) && in_array($f, ['target_value', 'budget'], true) ? (float) $x : $x)); @endphp
<div class="eh-modal" id="{{ $id }}" aria-hidden="true" role="dialog" aria-modal="true" aria-labelledby="{{ $id }}-h" @if($failed) data-modal-autoopen @endif><div class="eh-modal-dialog eh-modal-lg"><form method="POST" action="{{ $a ? route('admin.planning.deliverables.update', $a) : route('admin.planning.deliverables.store', $plan) }}">@csrf @if($a) @method('PUT') @endif<input type="hidden" name="form_id" value="{{ $id }}">
<div class="eh-modal-header"><div><h2 id="{{ $id }}-h">{{ $a ? 'Edit deliverable' : 'Add deliverable' }}</h2><p>{{ $plan->title }}</p></div><button type="button" class="eh-modal-close" data-modal-close aria-label="Close"><i class="fas fa-xmark"></i></button></div>
<div class="eh-modal-body">@if($failed)<div class="icm-notice" role="alert"><span>{{ $errors->first() }}</span></div>@endif<div class="modal-grid">
<div class="form-group full">@if($organization)<label for="{{ $id }}-link">Strategic objective *</label><select id="{{ $id }}-link" name="strategic_objective_id" required><option value="">Choose</option>@foreach($objectives as $o)<option value="{{ $o->id }}" @selected((int) $v('strategic_objective_id') === $o->id)>{{ $o->label() }}</option>@endforeach</select>@if($objectives->isEmpty())<small class="form-hint">The strategic plan has to be approved first.</small>@endif
@else<label for="{{ $id }}-link">Organizational deliverable it contributes to *</label><select id="{{ $id }}-link" name="parent_activity_id" required><option value="">Choose</option>@foreach($parents as $o)<option value="{{ $o->id }}" @selected((int) $v('parent_activity_id') === $o->id)>{{ $o->label() }}</option>@endforeach</select>@if($parents->isEmpty())<small class="form-hint">The organizational work plan for {{ $plan->financial_year }} has to be approved first.</small>@endif @endif</div>
<div class="form-group"><label for="{{ $id }}-code">Code</label><input id="{{ $id }}-code" name="activity_code" maxlength="50" value="{{ $v('activity_code') }}"></div>
<div class="form-group"><label for="{{ $id }}-who">Responsible person *</label><select id="{{ $id }}-who" name="responsible_user_id" required><option value="">Choose</option>@foreach($staff as $s)<option value="{{ $s->id }}" @selected((int) $v('responsible_user_id') === $s->id)>{{ $s->name }}</option>@endforeach</select></div>
<div class="form-group full"><label for="{{ $id }}-t">Deliverable *</label><input id="{{ $id }}-t" name="title" maxlength="190" required value="{{ $v('title') }}"></div>
@if($organization)<div class="form-group full"><label for="{{ $id }}-dep">Responsible department</label><select id="{{ $id }}-dep" name="department_id"><option value="">Not set</option>@foreach($departments as $d)<option value="{{ $d->id }}" @selected((int) $v('department_id') === $d->id)>{{ $d->name }}</option>@endforeach</select></div>@endif
<div class="form-group"><label for="{{ $id }}-s">Start</label><input id="{{ $id }}-s" type="date" name="start_date" value="{{ $v('start_date') }}"></div>
<div class="form-group"><label for="{{ $id }}-e">Deadline *</label><input id="{{ $id }}-e" type="date" name="end_date" required value="{{ $v('end_date') }}"></div>
<div class="form-group"><label for="{{ $id }}-tv">Target number</label><input id="{{ $id }}-tv" type="number" step="any" min="0" name="target_value" value="{{ $v('target_value') }}"></div>
<div class="form-group"><label for="{{ $id }}-u">Unit</label><input id="{{ $id }}-u" name="unit" maxlength="100" value="{{ $v('unit') }}" placeholder="e.g. women trained">@unless($organization)<small class="form-hint">Use the same unit as the organizational deliverable, so results can be added up.</small>@endunless</div>
<div class="form-group"><label for="{{ $id }}-b">Budget</label><input id="{{ $id }}-b" type="number" step="0.01" min="0" name="budget" value="{{ $v('budget') }}"></div>
<div class="form-group"><label for="{{ $id }}-c">Currency</label><input id="{{ $id }}-c" name="currency" maxlength="3" value="{{ $v('currency') ?: 'UGX' }}"></div>
<div class="form-group full"><label for="{{ $id }}-f">Funding source</label><select id="{{ $id }}-f" name="funding_source"><option value="">Not set</option>@foreach($fundingSources->when($v('funding_source'), fn ($c, $own) => $c->push($own)->unique()) as $f)<option @selected($v('funding_source') === $f)>{{ $f }}</option>@endforeach</select></div>
<div class="form-group full"><label for="{{ $id }}-o">Expected result and how it will be verified</label><textarea id="{{ $id }}-o" name="expected_output" rows="2">{{ $v('expected_output') }}</textarea></div>
@if($running)@include('admin.planning._reason', ['prefix' => $id, 'old' => $failed ? old('reason') : ''])@endif
</div></div><div class="eh-modal-footer"><button type="button" class="btn btn-outline" data-modal-close>Cancel</button><button class="btn btn-primary">{{ $running ? 'Send for approval' : 'Save' }}</button></div></form></div></div>
@if($a)@include('admin.planning._remove-modal', ['id' => 'rem'.$a->id, 'what' => $a->title, 'action' => route('admin.planning.deliverables.destroy', $a), 'locked' => $running, 'note' => $running ? 'Once approved, the deliverable is marked cancelled and stays on record.' : 'The deliverable is deleted from this draft.'])@endif
@endforeach @endif
@foreach($plan->activities->whereIn('id', $reportable) as $a)
@php $auto = $calculated->contains($a->id); $id = 'rep'.$a->id; $failed = $errors->any() && old('form_id') === $id; $v = fn ($f) => $failed ? old($f) : $a->getAttribute($f); @endphp
<div class="eh-modal" id="{{ $id }}" aria-hidden="true" role="dialog" aria-modal="true" aria-labelledby="{{ $id }}-h" @if($failed) data-modal-autoopen @endif><div class="eh-modal-dialog"><form method="POST" action="{{ route('admin.planning.deliverables.report', $a) }}">@csrf @method('PUT')<input type="hidden" name="form_id" value="{{ $id }}">
<div class="eh-modal-header"><div><h2 id="{{ $id }}-h">Report progress</h2><p>{{ $a->title }}</p></div><button type="button" class="eh-modal-close" data-modal-close aria-label="Close"><i class="fas fa-xmark"></i></button></div>
<div class="eh-modal-body">@if($failed)<div class="icm-notice" role="alert"><span>{{ $errors->first() }}</span></div>@endif<div class="modal-grid">
@if($auto)<p class="form-group full">Progress is worked out from the departmental deliverables. Add notes here.</p>
@else
@if((float) $a->target_value > 0)<div class="form-group"><label for="{{ $id }}-a">{{ $fromKpis->has($a->id) ? 'Other results' : 'Achieved so far, of '.$num($a->target_value).' '.$a->unit }}</label><input id="{{ $id }}-a" type="number" step="any" min="0" name="achieved_value" value="{{ ($typed = $failed ? old('achieved_value') : $a->other_achieved) === null ? '' : (float) $typed }}">@if($fromKpis->has($a->id))<small class="form-hint">Results that are not in staff KPIs. The {{ $num($fromKpis[$a->id]) }} from accepted weekly reports is added to it.</small>@endif</div>
@else<div class="form-group"><label for="{{ $id }}-p">Progress %</label><input id="{{ $id }}-p" type="number" min="0" max="100" step="any" name="progress_percent" value="{{ (float) $v('progress_percent') }}"></div>@endif
<div class="form-group"><label for="{{ $id }}-s">Status</label><select id="{{ $id }}-s" name="status">@foreach(['not_started' => 'Not started', 'in_progress' => 'In progress', 'delayed' => 'Delayed', 'completed' => 'Completed'] as $k => $l)<option value="{{ $k }}" @selected($v('status') === $k)>{{ $l }}</option>@endforeach</select></div>
@endif
@foreach(['actual_output' => 'What was achieved', 'challenges' => 'Challenges', 'next_action' => 'Next steps or solutions'] as $f => $l)<div class="form-group full"><label for="{{ $id }}-{{ $f }}">{{ $l }}</label><textarea id="{{ $id }}-{{ $f }}" name="{{ $f }}" rows="2">{{ $v($f) }}</textarea></div>@endforeach
</div></div><div class="eh-modal-footer"><button type="button" class="btn btn-outline" data-modal-close>Cancel</button><button class="btn btn-primary">Save progress</button></div></form></div></div>
@endforeach
@endsection
