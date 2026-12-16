@extends('layouts.admin')
@section('title','Staff Exits | ElevateHer360 Administration')
@section('content')
@php
    $formStatus = function ($exit) {
        $form = $exit->exitForm;
        if (! $form) return null;
        $signer = $form->recipients->first();
        return match (true) {
            $form->status === 'completed' => ['Signed and returned', 'approved'],
            $form->status === 'declined' => ['Declined', 'rejected'],
            $form->status === 'cancelled' => ['Cancelled', 'cancelled'],
            (bool) $signer?->viewed_at => ['Opened, not signed', 'in_progress'],
            default => ['Waiting for signature', 'pending'],
        };
    };
@endphp
<style>
.ex-route{list-style:none;margin:0;padding:0;display:flex;flex-direction:column;gap:6px}
.ex-route li{display:flex;align-items:center;gap:10px;padding:8px 10px;border:1px solid var(--ad-border,#e4e7ec);border-radius:8px;background:#fff}
.ex-route li.is-off{opacity:.5}
.ex-route .ex-num{width:24px;height:24px;border-radius:50%;background:#800000;color:#fff;font-size:.75rem;font-weight:700;display:inline-flex;align-items:center;justify-content:center;flex:none}
.ex-route li.is-off .ex-num{background:#98a2b3}
.ex-route label{display:flex;align-items:center;gap:8px;flex:1;margin:0;font-weight:600;cursor:pointer}
.ex-route label input{width:auto!important;margin:0}
.ex-route small{color:var(--ad-muted,#667085);font-weight:400}
.ex-route .ex-move{border:1px solid var(--ad-border,#d0d5dd);background:#fff;border-radius:6px;width:28px!important;height:28px;padding:0!important;cursor:pointer}
.ex-route li.ex-final{background:#fdf6f6;border-style:dashed}
.ex-steps{display:flex;flex-wrap:wrap;gap:4px;margin-top:4px}
.ex-steps span{font-size:.7rem;padding:2px 7px;border-radius:999px;background:#f2f4f7;color:#475467}
.ex-steps span.done{background:#ecfdf3;color:#067647}
.ex-steps span.now{background:#fffaeb;color:#b54708;font-weight:700}
.ex-steps span.held{background:#fef3f2;color:#b42318;font-weight:700}
.ex-check{display:flex;align-items:flex-start;gap:8px;font-weight:500;margin:0}
.ex-check input{width:auto!important;margin-top:3px}
</style>

<div class="admin-page-header"><div><span class="admin-eyebrow">Human Resources</span><h1>Staff Exits</h1><p>Start an exit, send the exit form for signature and follow the clearance from department to department, then the Programs Lead.</p></div><div class="admin-page-actions"><x-export-buttons /><button type="button" class="btn btn-outline" data-modal-open="exitTemplateModal"><i class="fas fa-file-pdf"></i> Exit form template</button><button type="button" class="btn btn-primary" data-modal-open="createExitModal"><i class="fas fa-plus"></i> Start Exit</button></div></div>
@include('admin.hr.partials.nav')
@if($errors->any())<div class="alert alert-danger" role="alert">{{ $errors->first() }}</div>@endif
@if(session('error'))<div class="alert alert-danger" role="alert">{{ session('error') }}</div>@endif

<div class="admin-stats-grid compact">@foreach([['total','Total Exits','fa-door-open'],['initiated','Initiated','fa-clock'],['exiting','Employees Exiting','fa-person-walking-arrow-right'],['completed','Completed','fa-circle-check']] as [$key,$label,$icon])<div class="admin-stat"><span class="admin-stat-icon"><i class="fas {{ $icon }}"></i></span><div><small>{{ $label }}</small><strong>{{ number_format($stats[$key] ?? 0) }}</strong></div></div>@endforeach</div>

<div class="admin-panel">
<form method="GET" class="admin-toolbar" data-auto-filter><select name="status" aria-label="Status"><option value="">All statuses</option>@foreach(['initiated','completed'] as $s)<option value="{{ $s }}" @selected(request('status')===$s)>{{ ucfirst($s) }}</option>@endforeach</select><button class="btn btn-outline">Filter</button></form>
<div class="admin-table-wrap"><table class="admin-table"><thead><tr><th>Employee</th><th>Exit Type</th><th>Last Working Day</th><th>Clearance route</th><th>Exit form</th><th>Status</th><th class="table-actions">Actions</th></tr></thead><tbody>
@forelse($exits as $exit)
@php $current = $exit->status !== 'completed' ? $exit->currentClearance() : null; @endphp
@php $form = $formStatus($exit); @endphp
<tr>
<td><strong>{{ data_get($exit,'employee.user.name','-') }}</strong>@if($exit->handover)<small class="admin-cell-hint">Handover: {{ $exit->handover->name }}</small>@endif</td>
<td>{{ ucfirst(str_replace('_',' ',$exit->exit_type)) }}</td>
<td>{{ optional($exit->last_working_date)->format('d M Y') ?: '-' }}</td>
<td>
    <strong>{{ $exit->clearances->where('status','cleared')->count() }}/{{ $exit->clearances->count() }}</strong>
    @if($current)<small class="admin-cell-hint">Now with {{ $current->clearance_area }}@if($current->responsible) ({{ $current->responsible->name }})@else (no head set)@endif{{ $current->status === 'blocked' ? ' · on hold' : '' }}</small>@endif
    <div class="ex-steps">@foreach($exit->clearances as $c)<span class="{{ $c->status === 'cleared' ? 'done' : ($c->status === 'blocked' ? 'held' : ($current && $current->id === $c->id ? 'now' : '')) }}" title="{{ $c->status === 'cleared' ? 'Signed by '.($c->signed_name ?: 'HR').' '.optional($c->cleared_at)->format('d M Y') : ($c->remarks ?: '') }}">{{ $c->clearance_area }}</span>@endforeach</div>
</td>
<td>@if($form)<span class="status-chip {{ $form[1] }}">{{ $form[0] }}</span>@if((int) $exit->exitForm->sender_id === (int) auth()->id())<small class="admin-cell-hint"><a href="{{ route('staff.signatures.show', $exit->exitForm) }}">Open</a></small>@endif @else<span class="admin-cell-hint">Not sent</span>@endif</td>
<td><span class="status-chip {{ $exit->status }}">{{ ucfirst(str_replace('_',' ',$exit->status)) }}</span></td>
<td class="table-actions"><div class="action-group">
@if($exit->status!=='completed')
    @if($current)<button type="button" class="btn-icon" data-modal-open="clearance{{ $exit->id }}" title="Sign current clearance" aria-label="Sign current clearance"><i class="fas fa-signature"></i></button>@endif
    <button type="button" class="btn-icon" data-modal-open="exitForm{{ $exit->id }}" title="{{ $form ? 'Send exit form again' : 'Send exit form' }}" aria-label="Send exit form"><i class="fas fa-file-signature"></i></button>
    <button type="button" class="btn-icon" data-modal-open="complete{{ $exit->id }}" title="Complete exit" aria-label="Complete exit"><i class="fas fa-check-double"></i></button>
@endif
</div></td></tr>
@empty<tr><td colspan="7"><div class="admin-empty">No staff exit records found.</div></td></tr>@endforelse
</tbody></table></div><div class="admin-pagination">{{ $exits->links() }}</div></div>

{{-- Start exit --}}
<div class="eh-modal" id="createExitModal" aria-hidden="true" @if($errors->hasAny(['employee_id','last_working_date','programs_lead_user_id','departments','exit_form'])) data-modal-autoopen @endif><div class="eh-modal-dialog eh-modal-lg"><div class="eh-modal-header"><div><h2>Start Staff Exit</h2><p>Set the exit details, the clearance route and the exit form.</p></div><button type="button" class="eh-modal-close" data-modal-close aria-label="Close"><i class="fas fa-xmark"></i></button></div>
<form method="POST" action="{{ route('admin.hr.exits.store') }}" enctype="multipart/form-data">@csrf
<div class="eh-modal-body">
<x-form-tabs id="exit-create" label="Exit details" :tabs="['details' => ['label' => 'Exit details', 'icon' => 'fa-door-open', 'fields' => ['employee_id','exit_type','last_working_date']], 'route' => ['label' => 'Clearance route', 'icon' => 'fa-route', 'fields' => ['departments','programs_lead_user_id']], 'form' => ['label' => 'Exit form', 'icon' => 'fa-file-signature', 'fields' => ['exit_form']]]">
<x-form-tab name="details"><div class="modal-grid">
<div class="form-group"><label for="ex-emp">Employee *</label><select id="ex-emp" name="employee_id" required><option value="">Select employee</option>@foreach($employees as $e)<option value="{{ $e->id }}" @selected((int) old('employee_id') === $e->id)>{{ data_get($e,'user.name','Employee') }}</option>@endforeach</select></div>
<div class="form-group"><label for="ex-type">Exit Type *</label><select id="ex-type" name="exit_type">@foreach(['resignation','end_of_contract','termination','retirement','transfer','new_organisation','other'] as $x)<option value="{{ $x }}" @selected(old('exit_type') === $x)>{{ ucfirst(str_replace('_',' ',$x)) }}</option>@endforeach</select></div>
<div class="form-group"><label for="ex-notice">Notice Date</label><input id="ex-notice" type="date" name="notice_date" value="{{ old('notice_date') }}"></div>
<div class="form-group"><label for="ex-last">Last Working Date *</label><input id="ex-last" type="date" name="last_working_date" value="{{ old('last_working_date') }}" required></div>
<div class="form-group"><label for="ex-hand">Handover To</label><select id="ex-hand" name="handover_user_id"><option value="">None</option>@foreach($users as $u)<option value="{{ $u->id }}" @selected((int) old('handover_user_id') === $u->id)>{{ $u->name }}</option>@endforeach</select></div>
<div class="form-group"><label for="ex-org">Destination Organisation</label><input id="ex-org" name="destination_organisation" value="{{ old('destination_organisation') }}"></div>
<div class="form-group"><label for="ex-role">New Role</label><input id="ex-role" name="new_role" value="{{ old('new_role') }}"></div>
<div class="form-group"><label for="ex-dept">Destination Department</label><input id="ex-dept" name="destination_sector" value="{{ old('destination_sector') }}"></div>
<div class="form-group full"><label for="ex-reason">Reason</label><textarea id="ex-reason" name="reason">{{ old('reason') }}</textarea></div>
</div></x-form-tab>
<x-form-tab name="route">
<p class="admin-cell-hint" style="margin:0 0 10px">Each ticked department signs in this order: its head is notified when it's their turn, signs, and the clearance moves to the next. The Programs Lead signs last. Use the arrows to change the order.</p>
<ol class="ex-route" data-exit-route>
@foreach($departments as $d)
    <li data-route-item>
        <span class="ex-num" data-route-num>{{ $loop->iteration }}</span>
        <label><input type="checkbox" name="departments[]" value="{{ $d->id }}" @checked(! $errors->any() || in_array($d->id, old('departments', [])))> {{ $d->name }} <small>{{ $d->head ? '· Head: '.$d->head->name : '· No head set (HR will be asked to sign)' }}</small></label>
        <button type="button" class="ex-move" data-route-up aria-label="Move {{ $d->name }} up"><i class="fas fa-arrow-up"></i></button>
        <button type="button" class="ex-move" data-route-down aria-label="Move {{ $d->name }} down"><i class="fas fa-arrow-down"></i></button>
    </li>
@endforeach
    <li class="ex-final">
        <span class="ex-num">✓</span>
        <label for="ex-lead" style="flex:none">Programs Lead (final sign-off) *</label>
        <select id="ex-lead" name="programs_lead_user_id" required style="flex:1">
            <option value="">Select the Programs Lead</option>
            @foreach($programsLeads as $u)<option value="{{ $u->id }}" @selected((int) old('programs_lead_user_id', $programsLeads->first()?->id) === $u->id)>{{ $u->name }}</option>@endforeach
            @if($programsLeads->isNotEmpty())<option disabled>──────────</option>@endif
            @foreach($users->whereNotIn('id', $programsLeads->pluck('id')) as $u)<option value="{{ $u->id }}" @selected((int) old('programs_lead_user_id') === $u->id)>{{ $u->name }}</option>@endforeach
        </select>
    </li>
</ol>
@if($departments->isEmpty())<p class="admin-cell-hint">No departments yet, so only the Programs Lead will sign.</p>@endif
</x-form-tab>
<x-form-tab name="form"><div class="modal-grid">
<div class="form-group full">
    <label class="ex-check"><input type="checkbox" name="send_exit_form" value="1" @checked(old('send_exit_form', $exitTemplate ? '1' : null))> <span>Send the exit form to the employee to sign<small style="display:block;color:#667085">They get it on their dashboard, as a notification and by email. When they sign, it comes back to you.</small></span></label>
</div>
<div class="form-group full"><label for="ex-form">Exit form (PDF)</label><input id="ex-form" type="file" name="exit_form" accept=".pdf,application/pdf">
<small class="form-hint">@if($exitTemplate)Leave empty to use the saved template ({{ $exitTemplate['name'] }}).@else No template saved yet: attach the exit form here, or save a template with "Exit form template".@endif</small></div>
</div></x-form-tab>
</x-form-tabs>
</div><div class="eh-modal-footer"><button type="button" class="btn btn-outline" data-modal-close>Cancel</button><button class="btn btn-primary">Start Exit</button></div></form></div></div>

{{-- Exit form template --}}
<div class="eh-modal" id="exitTemplateModal" aria-hidden="true" @if($errors->has('template')) data-modal-autoopen @endif><div class="eh-modal-dialog"><div class="eh-modal-header"><div><h2>Exit form template</h2><p>The PDF staff receive to complete and sign when you start their exit.</p></div><button type="button" class="eh-modal-close" data-modal-close aria-label="Close"><i class="fas fa-xmark"></i></button></div>
<div class="eh-modal-body">
@if($exitTemplate)
    <p style="margin:0 0 12px"><i class="fas fa-file-pdf" style="color:#b42318"></i> <a href="{{ route('admin.hr.exits.template') }}" target="_blank" rel="noopener"><strong>{{ $exitTemplate['name'] }}</strong></a> <small class="admin-cell-hint" style="display:inline">uploaded {{ \Carbon\Carbon::parse($exitTemplate['uploaded_at'])->format('d M Y') }}</small></p>
    <form method="POST" action="{{ route('admin.hr.exits.template.destroy') }}" onsubmit="return confirm('Remove the exit form template?')" style="margin-bottom:16px">@csrf @method('DELETE')<button class="btn btn-outline btn-sm"><i class="fas fa-trash"></i> Remove template</button></form>
@else
    <p class="admin-cell-hint" style="margin:0 0 12px">No template saved yet.</p>
@endif
<form method="POST" action="{{ route('admin.hr.exits.template.store') }}" enctype="multipart/form-data" id="exitTemplateForm">@csrf
    <div class="form-group"><label for="ex-template">{{ $exitTemplate ? 'Replace with' : 'Upload' }} (PDF, up to 20 MB) *</label><input id="ex-template" type="file" name="template" accept=".pdf,application/pdf" required></div>
</form>
</div>
<div class="eh-modal-footer"><button type="button" class="btn btn-outline" data-modal-close>Close</button><button class="btn btn-primary" form="exitTemplateForm"><i class="fas fa-upload"></i> Save template</button></div></div></div>

@foreach($exits as $exit)
@if($exit->status!=='completed')
@php $current = $exit->currentClearance(); @endphp
@if($current)
<div class="eh-modal" id="clearance{{ $exit->id }}" aria-hidden="true"><div class="eh-modal-dialog"><div class="eh-modal-header"><div><h2>Sign clearance for {{ $current->clearance_area }}</h2><p>{{ data_get($exit,'employee.user.name','Employee') }}</p></div><button type="button" class="eh-modal-close" data-modal-close aria-label="Close"><i class="fas fa-xmark"></i></button></div>
<form method="POST" action="{{ route('admin.hr.exits.clear',$exit) }}">@csrf<input type="hidden" name="clearance_id" value="{{ $current->id }}">
<div class="eh-modal-body">
<p style="margin-top:0">It is {{ $current->clearance_area }}'s turn{{ $current->responsible ? ' ('.$current->responsible->name.')' : '' }}. Normally they sign from their <em>Exit Clearances</em> page. Sign here only on their behalf: it is recorded as signed by you for HR.</p>
@if($current->status === 'blocked')<div class="alert alert-danger" role="alert">On hold: {{ $current->remarks }}</div>@endif
<div class="form-group"><label for="cl-r{{ $exit->id }}">Remarks</label><textarea id="cl-r{{ $exit->id }}" name="remarks" maxlength="2000"></textarea></div>
</div><div class="eh-modal-footer"><button type="button" class="btn btn-outline" data-modal-close>Cancel</button><button class="btn btn-primary">Sign and pass on</button></div></form></div></div>
@endif

<div class="eh-modal" id="exitForm{{ $exit->id }}" aria-hidden="true"><div class="eh-modal-dialog"><div class="eh-modal-header"><div><h2>Send exit form</h2><p>{{ data_get($exit,'employee.user.name','Employee') }}</p></div><button type="button" class="eh-modal-close" data-modal-close aria-label="Close"><i class="fas fa-xmark"></i></button></div>
<form method="POST" action="{{ route('admin.hr.exits.exit-form',$exit) }}" enctype="multipart/form-data">@csrf
<div class="eh-modal-body">
@if($exit->exitForm)<p style="margin-top:0">An exit form was already sent ({{ $formStatus($exit)[0] }}). Sending again creates a new request.</p>@endif
<div class="form-group"><label for="ef-{{ $exit->id }}">Exit form (PDF)</label><input id="ef-{{ $exit->id }}" type="file" name="exit_form" accept=".pdf,application/pdf"><small class="form-hint">{{ $exitTemplate ? 'Leave empty to send the saved template.' : 'Attach the exit form to send.' }}</small></div>
</div><div class="eh-modal-footer"><button type="button" class="btn btn-outline" data-modal-close>Cancel</button><button class="btn btn-primary"><i class="fas fa-paper-plane"></i> Send to sign</button></div></form></div></div>

<div class="eh-modal" id="complete{{ $exit->id }}" aria-hidden="true"><div class="eh-modal-dialog eh-modal-sm"><div class="eh-modal-header"><div><h2>Complete Staff Exit?</h2><p>{{ data_get($exit,'employee.user.name','Employee') }}</p></div><button type="button" class="eh-modal-close" data-modal-close aria-label="Close"><i class="fas fa-xmark"></i></button></div>
<form method="POST" action="{{ route('admin.hr.exits.complete',$exit) }}">@csrf<div class="eh-modal-body">
@if($outstanding = $clearanceService->outstanding($exit))
<p style="margin-top:0"><strong>This exit cannot be completed yet.</strong> Still to sign:</p>
<ul style="margin:0 0 12px;padding-left:20px">@foreach($outstanding as $item)<li>{{ $item }}</li>@endforeach</ul>
@if($current)<p style="margin:0">They sign in this order. If someone cannot sign, close this and use <i class="fas fa-signature" aria-hidden="true"></i> <strong>Sign current clearance</strong> to sign on their behalf.</p>@endif
@else
<p style="margin-top:0">All clearances are signed. Completing the exit emails the employee and switches off their account.</p>
@endif
</div><div class="eh-modal-footer"><button type="button" class="btn btn-outline" data-modal-close>{{ $outstanding ? 'Close' : 'Cancel' }}</button>@unless($outstanding)<button class="btn btn-danger">Complete Exit</button>@endunless</div></form></div></div>
@endif
@endforeach

<script>
document.querySelectorAll('[data-exit-route]').forEach((list) => {
    const renumber = () => {
        let n = 0;
        list.querySelectorAll('[data-route-item]').forEach((li) => {
            const on = li.querySelector('input[type=checkbox]').checked;
            li.classList.toggle('is-off', !on);
            li.querySelector('[data-route-num]').textContent = on ? ++n : '–';
        });
    };
    list.addEventListener('click', (e) => {
        const li = e.target.closest('[data-route-item]');
        if (!li) return;
        if (e.target.closest('[data-route-up]') && li.previousElementSibling?.matches('[data-route-item]')) li.parentNode.insertBefore(li, li.previousElementSibling);
        if (e.target.closest('[data-route-down]') && li.nextElementSibling?.matches('[data-route-item]')) li.parentNode.insertBefore(li.nextElementSibling, li);
        renumber();
    });
    list.addEventListener('change', renumber);
    renumber();
});
</script>
@endsection
