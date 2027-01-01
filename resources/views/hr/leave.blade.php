@extends(auth()->user()?->isStaff() ? 'layouts.admin' : 'layouts.app')
@section('title','My Leave | ElevateHer360')
@section('content')
@php
    $statusLabels = ['draft' => 'Draft', 'pending' => 'Awaiting supervisor', 'submitted' => 'Awaiting supervisor', 'supervisor_approved' => 'Awaiting HR', 'hr_approved' => 'Approved', 'rejected' => 'Rejected', 'cancelled' => 'Cancelled'];
@endphp

<div class="admin-page-header">
<div>
    <span class="admin-eyebrow">Self-service</span>
    <h1>My Leave</h1>
    <p>Request time off and follow each request through supervisor and HR approval.</p>
</div>
<div class="admin-page-actions">
    @if(auth()->user()->isStaff() && ! \App\Support\OperationsAccess::boardOnly(auth()->user()))<a href="{{ route('hr.leave-calendar') }}" class="btn btn-outline"><i class="fas fa-calendar-week"></i> Leave calendar</a>@endif
    @if($employee)<x-export-buttons />@endif
    @if($employee)<button type="button" class="btn btn-primary" data-modal-open="leave-new"><i class="fas fa-plus"></i> Request leave</button>@endif
</div>
</div>

@if(! $employee)
<div class="admin-panel">
    <div class="admin-empty"><i class="fas fa-id-badge"></i><strong>Your staff record isn’t set up yet</strong><span>Leave is tracked against your HR employee record. Please ask HR to add you under Employees, then you can request leave here.</span></div>
</div>
@else

@php
    $dayText = fn (float $n) => rtrim(rtrim(number_format($n, 1), '0'), '.').' '.($n == 1.0 ? 'day' : 'days');
    $next = $stats['next'];
    $onLeave = $next && $next->start_date->lte(today());
@endphp
<div class="admin-stats-grid">
    @if($stats['main'])<x-stat-card :label="$stats['main']->name.' left'" :value="$dayText($stats['left'])" icon="fa-umbrella-beach" :hint="'In '.now()->year" :tone="$stats['left'] <= 0 ? 'danger' : 'success'" />@endif
    <x-stat-card label="Awaiting approval" :value="$stats['pending']" icon="fa-hourglass-half" :hint="$stats['pending'] ? $dayText($stats['pending_days']).' requested' : 'Nothing waiting'" :tone="$stats['pending'] ? 'warning' : null" />
    <x-stat-card label="Approved this year" :value="$stats['approved']" icon="fa-circle-check" :hint="\Illuminate\Support\Str::plural('request', $stats['approved'])" />
    <x-stat-card label="Leave days this year" :value="$dayText($stats['days'])" icon="fa-calendar-check" :hint="$dayText($stats['started_days']).' used · '.$dayText($stats['days'] - $stats['started_days']).' still to come'" />
    <x-stat-card :label="$onLeave ? 'On leave until' : 'Next leave'" :value="$next ? ($onLeave ? $next->end_date : $next->start_date)->format('d M Y') : 'None'" icon="fa-plane-departure" :hint="$next ? ($next->leaveType?->name ?? 'Leave').' · '.$dayText((float) $next->days_requested) : 'No approved leave ahead'" tone="info" />
    <x-stat-card label="Not approved this year" :value="$stats['rejected']" icon="fa-circle-xmark" :hint="$stats['rejected'] ? 'See the notes on each request' : 'None rejected'" :tone="$stats['rejected'] ? 'danger' : null" />
</div>

<div class="lv-layout">
<section class="admin-panel">
    <div class="lv-head"><h2>My requests</h2></div>
    <div class="lv-list">
    @forelse($requests as $leave)
        <article class="lv-card lv-{{ $leave->status }}">
            <div class="lv-card-top">
                <strong>{{ $leave->leaveType?->name ?? 'Leave' }}</strong>
                <span class="status-chip {{ $leave->status }}">{{ $statusLabels[$leave->status] ?? ucfirst(str_replace('_', ' ', $leave->status)) }}</span>
            </div>
            <div class="lv-dates"><i class="fas fa-calendar-days"></i> {{ $leave->start_date->format('D d M Y') }} @if(! $leave->start_date->isSameDay($leave->end_date)) – {{ $leave->end_date->format('D d M Y') }} @endif <span>· {{ rtrim(rtrim(number_format((float) $leave->days_requested, 1), '0'), '.') }} {{ \Illuminate\Support\Str::plural('day', (float) $leave->days_requested) }}</span></div>
            @if($leave->reason)<p class="lv-reason">{{ $leave->reason }}</p>@endif
            @if($leave->attachment_path)<a class="lv-doc" href="{{ route('hr.leave.attachment', $leave) }}" target="_blank" rel="noopener"><i class="fas fa-paperclip"></i> Supporting document</a>@include('partials.more-files', ['record' => $leave, 'url' => route('hr.leave.attachment', $leave)])@endif
            @if($leave->decision_notes)<p class="lv-note"><i class="fas fa-comment-dots"></i> {{ $leave->decision_notes }}</p>@endif
            <ol class="lv-steps" aria-label="Approval progress">
                @php $step = ['pending' => 1, 'submitted' => 1, 'supervisor_approved' => 2, 'hr_approved' => 3][$leave->status] ?? 0; @endphp
                <li class="{{ $step >= 1 ? 'done' : '' }}">Submitted</li>
                <li class="{{ $step >= 2 ? 'done' : ($step === 1 ? 'current' : '') }}">Supervisor</li>
                <li class="{{ $step >= 3 ? 'done' : ($step === 2 ? 'current' : '') }}">HR</li>
            </ol>
            @if($leave->hasCancellationRequest())
                <p class="lv-note lv-note-info"><i class="fas fa-rotate-left"></i> You asked HR to cancel this leave {{ $leave->cancellation_requested_at->diffForHumans() }}. It stays approved until HR responds.</p>
            @endif
            @if($leave->isEditableByEmployee() || $leave->isWithdrawableByEmployee() || $leave->canRequestCancellation())
            <div class="lv-actions">
                @if($leave->isEditableByEmployee())
                    <button type="button" class="btn btn-outline btn-sm" data-modal-open="leave-edit-{{ $leave->id }}"><i class="fas fa-pen"></i> Edit</button>
                @endif
                @if($leave->isWithdrawableByEmployee())
                    <button type="button" class="btn btn-outline btn-sm lv-danger" data-modal-open="leave-cancel-{{ $leave->id }}"><i class="fas fa-ban"></i> Cancel request</button>
                @elseif($leave->canRequestCancellation())
                    <button type="button" class="btn btn-outline btn-sm lv-danger" data-modal-open="leave-cancel-{{ $leave->id }}"><i class="fas fa-rotate-left"></i> Request cancellation</button>
                @endif
            </div>
            @endif
        </article>
    @empty
        <div class="admin-empty"><i class="fas fa-umbrella-beach"></i><strong>No leave requests yet</strong><span>Use “Request leave” to apply for time off.</span></div>
    @endforelse
    </div>
    <div class="admin-pagination">{{ $requests->links() }}</div>
</section>

<aside class="admin-panel">
    <div class="lv-head"><h2>Days left in {{ now()->year }}</h2></div>
    @forelse($leaveTypes as $type)
        <div class="lv-balance"><span>{{ $type->name }}</span><strong>{{ ($balances[$type->id] ?? null) === null ? 'No set limit' : rtrim(rtrim(number_format($balances[$type->id], 1), '0'), '.') }}</strong></div>
    @empty
        <p class="lv-muted">No leave types have been set up yet. Please contact HR.</p>
    @endforelse
    @if($genderNotice)<p class="lv-muted"><i class="fas fa-circle-info" aria-hidden="true"></i> {{ $genderNotice }}</p>@endif
    <p class="lv-muted">Pending requests count against these days until they’re decided.</p>
</aside>
</div>

{{-- Request leave --}}
<div class="eh-modal" id="leave-new" aria-hidden="true" role="dialog" aria-modal="true" aria-labelledby="leave-new-title" @if($errors->any() && ! old('leave_id')) data-modal-autoopen @endif>
<div class="eh-modal-dialog">
<form method="POST" action="{{ route('hr.leave.store') }}" enctype="multipart/form-data" data-leave-form>
    @csrf
    <div class="eh-modal-header">
        <div><h2 id="leave-new-title">Request leave</h2><p>Your supervisor reviews it first, then HR gives final approval.</p></div>
        <button type="button" class="eh-modal-close" data-modal-close aria-label="Close"><i class="fas fa-xmark"></i></button>
    </div>
    <div class="eh-modal-body">
        @if($errors->any() && ! old('leave_id'))<div class="icm-notice" role="alert"><span><i class="fas fa-triangle-exclamation"></i> {{ $errors->first() }}</span></div>@endif
        @if($leaveTypes->isEmpty())<div class="icm-notice" role="alert"><span><i class="fas fa-circle-info"></i> No leave types have been set up yet, so leave can't be requested. Please ask HR to add them.</span></div>@endif
        <div class="modal-grid">
            <div class="form-group full"><label for="leave-type">Leave type *</label>
                <select id="leave-type" name="leave_type_id" required data-leave-type>
                    @foreach($leaveTypes as $type)<option value="{{ $type->id }}" data-needs-doc="{{ $type->requires_attachment ? 1 : 0 }}" @selected((int) old('leave_type_id') === $type->id)>{{ $type->name }} ({{ ($balances[$type->id] ?? null) === null ? 'no set limit' : rtrim(rtrim(number_format($balances[$type->id], 1), '0'), '.').' days left' }})</option>@endforeach
                </select>
            </div>
            <div class="form-group"><label for="leave-start">First day *</label><input id="leave-start" type="date" name="start_date" value="{{ old('start_date') }}" min="{{ today()->toDateString() }}" required></div>
            <div class="form-group"><label for="leave-end">Last day *</label><input id="leave-end" type="date" name="end_date" value="{{ old('end_date') }}" min="{{ today()->toDateString() }}" required></div>
            <div class="form-group full"><label for="leave-reason">Reason</label><textarea id="leave-reason" name="reason" rows="3" maxlength="2000" placeholder="e.g. Family event out of town">{{ old('reason') }}</textarea><small class="form-hint">Your supervisor and HR read this.</small></div>
            <div class="form-group full" data-leave-doc style="display:none">
                <label for="leave-doc">Supporting document *</label>
                <x-many-files name="attachment" id="leave-doc" accept=".pdf,.jpg,.jpeg,.png,.doc,.docx" />
                <small class="form-hint">This leave type needs a supporting document, such as a medical certificate or letter. You can choose several files: PDF, Word or image, up to 10 MB each.</small>
            </div>
        </div>
        <p class="lv-muted">Non-working days and public holidays aren’t counted as leave days.</p>
    </div>
    <div class="eh-modal-footer">
        <button type="button" class="btn btn-outline" data-modal-close>Cancel</button>
        <button class="btn btn-primary" @disabled($leaveTypes->isEmpty())><i class="fas fa-paper-plane"></i> Submit request</button>
    </div>
</form>
</div>
</div>
{{-- Edit / cancel modals for each request on this page --}}
@foreach($requests as $leave)
@if($leave->isEditableByEmployee())
@php($editing = $errors->any() && (int) old('leave_id') === $leave->id)
<div class="eh-modal" id="leave-edit-{{ $leave->id }}" aria-hidden="true" role="dialog" aria-modal="true" aria-labelledby="leave-edit-title-{{ $leave->id }}" @if($editing) data-modal-autoopen @endif>
<div class="eh-modal-dialog">
<form method="POST" action="{{ route('hr.leave.update', $leave) }}" enctype="multipart/form-data" data-leave-form @if($leave->attachment_path) data-has-doc @endif>
    @csrf @method('PUT')
    <input type="hidden" name="leave_id" value="{{ $leave->id }}">
    <div class="eh-modal-header">
        <div><h2 id="leave-edit-title-{{ $leave->id }}">Edit leave request</h2><p>You can change it until your supervisor reviews it.</p></div>
        <button type="button" class="eh-modal-close" data-modal-close aria-label="Close"><i class="fas fa-xmark"></i></button>
    </div>
    <div class="eh-modal-body">
        @if($editing)<div class="icm-notice" role="alert"><span><i class="fas fa-triangle-exclamation"></i> {{ $errors->first() }}</span></div>@endif
        <div class="modal-grid">
            <div class="form-group full"><label for="le-type-{{ $leave->id }}">Leave type *</label>
                <select id="le-type-{{ $leave->id }}" name="leave_type_id" required data-leave-type>
                    @foreach($leaveTypes->contains('id', $leave->leave_type_id) || ! $leave->leaveType ? $leaveTypes : $leaveTypes->concat([$leave->leaveType]) as $type)<option value="{{ $type->id }}" data-needs-doc="{{ $type->requires_attachment ? 1 : 0 }}" @selected((int) ($editing ? old('leave_type_id') : $leave->leave_type_id) === $type->id)>{{ $type->name }}</option>@endforeach
                </select>
            </div>
            <div class="form-group"><label for="le-start-{{ $leave->id }}">First day *</label><input id="le-start-{{ $leave->id }}" type="date" name="start_date" value="{{ $editing ? old('start_date') : $leave->start_date->toDateString() }}" min="{{ today()->toDateString() }}" required></div>
            <div class="form-group"><label for="le-end-{{ $leave->id }}">Last day *</label><input id="le-end-{{ $leave->id }}" type="date" name="end_date" value="{{ $editing ? old('end_date') : $leave->end_date->toDateString() }}" min="{{ today()->toDateString() }}" required></div>
            <div class="form-group full"><label for="le-reason-{{ $leave->id }}">Reason</label><textarea id="le-reason-{{ $leave->id }}" name="reason" rows="3" maxlength="2000" placeholder="e.g. Family event out of town">{{ $editing ? old('reason') : $leave->reason }}</textarea><small class="form-hint">Your supervisor and HR read this.</small></div>
            <div class="form-group full" data-leave-doc @if(! $leave->attachment_path) style="display:none" @endif>
                <label for="le-doc-{{ $leave->id }}">Supporting document <span data-doc-star>*</span></label>
                @if($leave->attachment_path)
                    <p class="lv-doc-current"><a href="{{ route('hr.leave.attachment', $leave) }}" target="_blank" rel="noopener"><i class="fas fa-paperclip"></i> View current document</a>@include('partials.more-files', ['record' => $leave, 'url' => route('hr.leave.attachment', $leave)])
                    <label class="lv-doc-remove" data-doc-remove><input type="checkbox" name="remove_attachment" value="1"> Remove</label></p>
                @endif
                <x-many-files name="attachment" :id="'le-doc-'.$leave->id" accept=".pdf,.jpg,.jpeg,.png,.doc,.docx" />
                <small class="form-hint">{{ $leave->attachment_path ? 'New files replace all the current ones.' : 'You can choose several files: PDF, Word or image, up to 10 MB each.' }}</small>
            </div>
        </div>
        <p class="lv-muted">Non-working days and public holidays aren’t counted as leave days.</p>
    </div>
    <div class="eh-modal-footer">
        <button type="button" class="btn btn-outline" data-modal-close>Close</button>
        <button class="btn btn-primary"><i class="fas fa-floppy-disk"></i> Save changes</button>
    </div>
</form>
</div>
</div>
@endif
@if($leave->isWithdrawableByEmployee() || $leave->canRequestCancellation())
@php($withdraw = $leave->isWithdrawableByEmployee())
<div class="eh-modal" id="leave-cancel-{{ $leave->id }}" aria-hidden="true" role="dialog" aria-modal="true" aria-labelledby="leave-cancel-title-{{ $leave->id }}">
<div class="eh-modal-dialog eh-modal-sm">
<form method="POST" action="{{ route('hr.leave.cancel', $leave) }}">
    @csrf
    <div class="eh-modal-header">
        <div><h2 id="leave-cancel-title-{{ $leave->id }}">{{ $withdraw ? 'Cancel leave request' : 'Request cancellation' }}</h2><p>{{ $leave->leaveType?->name ?? 'Leave' }} · {{ $leave->start_date->format('d M') }} – {{ $leave->end_date->format('d M Y') }}</p></div>
        <button type="button" class="eh-modal-close" data-modal-close aria-label="Close"><i class="fas fa-xmark"></i></button>
    </div>
    <div class="eh-modal-body">
        <p>{{ $withdraw ? 'The request is withdrawn straight away. No days were taken from your balance.' : 'This leave is already approved, so HR has to agree. It stays approved until HR responds, and the days go back to your balance if HR accepts.' }}</p>
        <div class="form-group"><label for="lc-reason-{{ $leave->id }}">Reason {{ $withdraw ? '(optional)' : '(shared with HR)' }}</label><textarea id="lc-reason-{{ $leave->id }}" name="cancellation_reason" rows="3" maxlength="2000"></textarea></div>
    </div>
    <div class="eh-modal-footer">
        <button type="button" class="btn btn-outline" data-modal-close>Keep it</button>
        <button class="btn btn-danger">{{ $withdraw ? 'Cancel request' : 'Send to HR' }}</button>
    </div>
</form>
</div>
</div>
@endif
@endforeach
@endif

<style>
.lv-layout{display:grid;grid-template-columns:minmax(0,1fr) 280px;gap:14px;align-items:start}
.lv-head h2{margin:0 0 12px;font-size:1rem}
.lv-list{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:10px}
.lv-card{display:flex;flex-direction:column;gap:6px;padding:12px 14px;border:1px solid #e4e7ec;border-left:3px solid #f79009;border-radius:10px;background:#fff;min-width:0}
.lv-card.lv-hr_approved{border-left-color:#12b76a}
.lv-card.lv-rejected,.lv-card.lv-cancelled{border-left-color:#d92d20}
.lv-card-top{display:flex;justify-content:space-between;align-items:center;gap:8px}
.lv-dates{color:#344054;font-size:.8rem}
.lv-dates span{color:#667085}
.lv-dates i{margin-right:4px;color:#800000}
.lv-reason{margin:0;color:#475467;font-size:.78rem}
.lv-note{margin:0;padding:6px 9px;border-radius:7px;background:#fffaeb;color:#7a2e0e;font-size:.76rem}
.lv-steps{display:flex;margin:4px 0 0;padding:0;list-style:none}
.lv-steps li{flex:1;position:relative;padding-top:16px;color:#98a2b3;font-size:.66rem;font-weight:700;text-align:center}
.lv-steps li::before{content:"";position:absolute;top:4px;left:50%;width:9px;height:9px;margin-left:-4.5px;border-radius:50%;background:#d0d5dd;z-index:1}
.lv-steps li::after{content:"";position:absolute;top:8px;left:-50%;width:100%;height:2px;background:#e4e7ec}
.lv-steps li:first-child::after{display:none}
.lv-steps li.done,.lv-steps li.current{color:#067647}
.lv-steps li.done::before{background:#12b76a}
.lv-steps li.done::after,.lv-steps li.current::after{background:#12b76a}
.lv-steps li.current::before{background:#fff;border:2px solid #12b76a;box-sizing:border-box}
.lv-balance{display:flex;justify-content:space-between;align-items:center;padding:9px 0;border-bottom:1px dashed #eef0f3;font-size:.84rem;color:#344054}
.lv-balance strong{font-size:1rem;color:#172033}
.lv-muted{margin:10px 0 0;color:#667085;font-size:.74rem}
.lv-note-info{background:#eff8ff;color:#175cd3}
.lv-actions{display:flex;flex-wrap:wrap;gap:6px;margin-top:4px}
.lv-actions .lv-danger{color:#b42318;border-color:#fda29b}
.lv-doc{align-self:flex-start;font-size:.76rem;font-weight:600;color:#800000;text-decoration:none}
.lv-doc:hover{text-decoration:underline}
.lv-doc-current{display:flex;flex-wrap:wrap;align-items:center;gap:14px;margin:0 0 8px;font-size:.84rem}
.lv-doc-current a{color:#800000;font-weight:600}
.lv-doc-remove{display:inline-flex;align-items:center;gap:6px;margin:0!important;font-weight:500!important;color:#b42318}
.lv-doc-remove input{width:auto!important;margin:0}
@media(max-width:1100px){.lv-list{grid-template-columns:1fr}}
@media(max-width:900px){.lv-layout{grid-template-columns:1fr}}
</style>
<script>
// Show the supporting-document field only for leave types that need one.
(() => {
    const sync = (form) => {
        const select = form.querySelector('[data-leave-type]');
        const box = form.querySelector('[data-leave-doc]');
        if (!select || !box) return;
        const needs = select.selectedOptions[0]?.dataset.needsDoc === '1';
        const hasDoc = form.hasAttribute('data-has-doc');
        box.style.display = needs || hasDoc ? '' : 'none';
        const input = box.querySelector('input[type=file]');
        const remove = box.querySelector('[data-doc-remove]');
        const star = box.querySelector('[data-doc-star]');
        if (input) input.required = needs && !hasDoc;
        if (remove) remove.style.display = needs ? 'none' : '';
        if (star) star.style.display = needs ? '' : 'none';
    };
    document.querySelectorAll('[data-leave-form]').forEach((form) => {
        sync(form);
        form.querySelector('[data-leave-type]')?.addEventListener('change', () => sync(form));
    });
})();
</script>
@endsection
