@extends('layouts.admin')
@section('title','My Purchase Requests | ElevateHer360')
@section('content')
@php
    $stages = ['submitted' => 'Submitted', 'manager_approved' => 'Manager', 'finance_approved' => 'Finance', 'procurement_review' => 'Procurement', 'approved' => 'Approved'];
    $stageKeys = array_keys($stages);
    $openCreate = $errors->any() && ! $dialog;
@endphp

<div class="admin-page-header">
<div>
    <span class="admin-eyebrow">Self-service</span>
    <h1>My Purchase Requests</h1>
    <p>Request items or services you need for your work and follow each request through approval.</p>
</div>
<div class="admin-page-actions">
    <x-export-buttons :url="route('staff.purchase-requests.index')" :params="\Illuminate\Support\Arr::except(request()->query(), ['page', 'export', 'export_columns', 'modal'])" />
    <button type="button" class="btn btn-primary" data-modal-open="spr-new"><i class="fas fa-plus"></i> New request</button>
</div>
</div>

<div class="admin-stats-grid compact">
@foreach([['draft','Drafts','fa-pen'],['pending','Awaiting approval','fa-hourglass-half'],['approved','Approved','fa-circle-check'],['rejected','Rejected','fa-circle-xmark']] as [$key,$label,$icon])
<div class="admin-stat"><span class="admin-stat-icon"><i class="fas {{ $icon }}"></i></span><div><small>{{ $label }}</small><strong>{{ number_format($stats[$key]) }}</strong></div></div>
@endforeach
</div>

<div class="admin-panel">
<form method="GET" action="{{ route('staff.purchase-requests.index') }}" class="admin-toolbar" data-auto-filter>
    <div class="search-box"><i class="fas fa-magnifying-glass"></i><input name="search" value="{{ request('search') }}" placeholder="Search request number, item or justification..." aria-label="Search requests"></div>
    <select name="status" aria-label="Status"><option value="">All statuses</option>@foreach(\App\Http\Controllers\Staff\StaffPurchaseRequestController::STATUSES as $s)<option value="{{ $s }}" @selected(request('status')===$s)>{{ ucfirst(str_replace('_',' ',$s)) }}</option>@endforeach</select>
    <button class="btn btn-primary btn-sm">Apply</button>
    <a href="{{ route('staff.purchase-requests.index') }}" class="btn btn-outline btn-sm">Reset</a>
</form>

<div class="spr-list">
@forelse($requests as $pr)
    @php
        // Requests that need the Executive Director go through different steps.
        $prStages = $pr->usesAuthorization() ? ['submitted' => 'Submitted', 'finance_reviewed' => 'Accountant', 'finance_approved' => 'Finance', 'approved' => 'Executive Director'] : $stages;
        $prStatus = $pr->usesAuthorization() ? (['manager_approved' => 'submitted', 'procurement_review' => 'submitted', 'sourcing' => 'approved'][$pr->status] ?? $pr->status) : $pr->status;
        $reached = array_search($prStatus, array_keys($prStages), true);
    @endphp
    <article class="spr-card spr-{{ $pr->status }}">
        <header class="spr-card-head">
            <div>
                <strong>{{ $pr->request_number }}</strong>
                <span class="status-chip {{ $pr->status }}">{{ $pr->statusLabel() }}</span>
            </div>
            <div class="spr-total">{{ $pr->currency ?: 'UGX' }} {{ number_format((float)$pr->estimated_total,2) }}</div>
        </header>
        <p class="spr-items">{{ $pr->items->pluck('item_name')->take(4)->implode(', ') }}@if($pr->items->count() > 4) +{{ $pr->items->count() - 4 }} more @endif</p>
        @if($pr->justification)<p class="spr-why">{{ \Illuminate\Support\Str::limit($pr->justification, 140) }}</p>@endif
        <div class="spr-meta">
            <span><i class="fas fa-calendar-plus"></i> Raised {{ $pr->created_at->format('d M Y') }}</span>
            @if($pr->required_date)<span><i class="fas fa-calendar-day"></i> Needed by {{ $pr->required_date->format('d M Y') }}</span>@endif
            @if($pr->department)<span><i class="fas fa-building"></i> {{ $pr->department }}</span>@endif
        </div>

        @if($pr->status !== 'draft' && $pr->status !== 'rejected')
        <ol class="spr-steps" aria-label="Approval progress">
            @foreach($prStages as $key => $label)
                @php $i = $loop->index; $state = $reached === false ? (in_array($pr->status, ['ordered','received'], true) ? 'done' : '') : ($i < $reached ? 'done' : ($i === $reached ? 'current' : '')); @endphp
                <li class="{{ $state }}">{{ $label }}</li>
            @endforeach
        </ol>
        @endif

        @php $lastDecision = $pr->approvals->sortByDesc('acted_at')->first(); @endphp
        @if($lastDecision && ($lastDecision->comments || in_array($lastDecision->decision, ['rejected','returned'], true)))
            <p class="spr-note"><i class="fas fa-comment-dots"></i> <strong>{{ ucfirst($lastDecision->approval_stage) }} · {{ ucfirst($lastDecision->decision) }}</strong>@if($lastDecision->user) by {{ $lastDecision->user->name }}@endif{{ $lastDecision->comments ? ': '.$lastDecision->comments : '' }}</p>
        @endif

        @if($pr->approvalActions->isNotEmpty())
        @php $answer = $pr->approvalActions->whereIn('action', ['returned', 'rejected'])->last(); @endphp
        @if($answer && in_array($pr->status, ['draft', 'rejected'], true) && $answer->stage !== 'department')<p class="spr-note"><strong>{{ $answer->label() }}</strong> by {{ $answer->actor_name }}: {{ $answer->comments }}</p>@endif
        @endif
        <div class="spr-actions">
            <a class="btn btn-outline btn-sm" href="{{ route('staff.purchase-requests.show', $pr) }}" data-record-modal-link><i class="fas fa-eye" aria-hidden="true"></i> View</a>
            @if($pr->status === 'draft')
            @if($pr->approvalActions->isEmpty())<form method="POST" action="{{ route('staff.purchase-requests.destroy', $pr) }}" data-delete-form data-confirm="Delete draft {{ $pr->request_number }}?">@csrf @method('DELETE')<button class="btn btn-outline btn-sm"><i class="fas fa-trash"></i> Delete</button></form>@endif
            <a class="btn btn-outline btn-sm" href="{{ route('staff.purchase-requests.edit', $pr) }}" data-record-modal-link><i class="fas fa-pen" aria-hidden="true"></i> Edit</a>
            <form method="POST" action="{{ route('staff.purchase-requests.submit', $pr) }}">@csrf<button class="btn btn-primary btn-sm"><i class="fas fa-paper-plane"></i> Submit for approval</button></form>
            @endif
        </div>
    </article>
@empty
    <div class="admin-empty"><i class="fas fa-cart-shopping"></i><strong>No purchase requests yet</strong><span>Use “New request” to ask for items or services you need.</span></div>
@endforelse
</div>
<div class="admin-pagination">{{ $requests->links() }}</div>
</div>

{{-- New request --}}
<div class="eh-modal" id="spr-new" aria-hidden="true" role="dialog" aria-modal="true" aria-labelledby="spr-new-title" @if($openCreate) data-modal-autoopen @endif>
<div class="eh-modal-dialog eh-modal-lg">
<form method="POST" action="{{ route('staff.purchase-requests.store') }}">
    @csrf
    <div class="eh-modal-header">
        <div><h2 id="spr-new-title">New purchase request</h2><p>List what you need. It goes to your manager, finance and procurement for approval.</p></div>
        <button type="button" class="eh-modal-close" data-modal-close aria-label="Close"><i class="fas fa-xmark"></i></button>
    </div>
    <div class="eh-modal-body">
        @if($openCreate)@include('partials.record-modal-messages')@endif
        @include('staff.purchase-requests._fields', ['prefix' => 'spr', 'purchaseRequest' => null, 'useOld' => $openCreate])
    </div>
    <div class="eh-modal-footer">
        <button type="button" class="btn btn-outline" data-modal-close>Cancel</button>
        <button class="btn btn-outline" name="submit_now" value="0"><i class="fas fa-floppy-disk"></i> Save draft</button>
        <button class="btn btn-primary" name="submit_now" value="1"><i class="fas fa-paper-plane"></i> Submit for approval</button>
    </div>
</form>
</div>
</div>

<style>
.spr-list{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:12px;margin-top:12px}
.spr-card{display:flex;flex-direction:column;gap:8px;padding:14px 16px;border:1px solid #e4e7ec;border-left:3px solid #d0d5dd;border-radius:10px;background:#fff;min-width:0}
.spr-card.spr-draft{border-left-color:#98a2b3}
.spr-card.spr-rejected{border-left-color:#d92d20}
.spr-card.spr-approved,.spr-card.spr-ordered,.spr-card.spr-received{border-left-color:#12b76a}
.spr-card-head{display:flex;justify-content:space-between;align-items:flex-start;gap:10px}
.spr-card-head>div:first-child{display:flex;flex-wrap:wrap;align-items:center;gap:8px}
.spr-total{font-weight:800;color:#172033;white-space:nowrap}
.spr-items{margin:0;color:#344054;font-size:.85rem}
.spr-why{margin:0;color:#667085;font-size:.8rem}
.spr-meta{display:flex;flex-wrap:wrap;gap:4px 14px;color:#667085;font-size:.74rem}
.spr-meta i{margin-right:3px}
.spr-steps{display:flex;margin:2px 0 0;padding:0;list-style:none;counter-reset:spr}
.spr-steps li{flex:1;position:relative;padding-top:16px;color:#98a2b3;font-size:.66rem;font-weight:700;text-align:center}
.spr-steps li::before{content:"";position:absolute;top:4px;left:50%;width:9px;height:9px;margin-left:-4.5px;border-radius:50%;background:#d0d5dd;z-index:1}
.spr-steps li::after{content:"";position:absolute;top:8px;left:-50%;width:100%;height:2px;background:#e4e7ec}
.spr-steps li:first-child::after{display:none}
.spr-steps li.done,.spr-steps li.current{color:#067647}
.spr-steps li.done::before{background:#12b76a}
.spr-steps li.done::after,.spr-steps li.current::after{background:#12b76a}
.spr-steps li.current::before{background:#fff;border:2px solid #12b76a;box-sizing:border-box}
.spr-note{margin:0;padding:6px 9px;border-radius:7px;background:#fffaeb;color:#7a2e0e;font-size:.76rem}
.spr-actions .btn{white-space:nowrap;margin:0}
.spr-actions{align-items:center;display:flex;flex-wrap:wrap;justify-content:flex-end;gap:8px;margin-top:auto}
.spr-actions form{margin:0}
.spr-items-head{display:flex;justify-content:space-between;align-items:center;margin:16px 0 8px}
.spr-items-head h3{margin:0;font-size:.95rem}
.spr-item-row{display:grid;grid-template-columns:minmax(0,2.2fr) minmax(70px,.6fr) minmax(70px,.7fr) minmax(90px,.9fr) 26px;gap:8px;align-items:end;margin-bottom:10px;padding:10px;border:1px solid #eef0f3;border-radius:9px;background:#fcfcfd}
.spr-item-row .form-group{margin:0}
.spr-item-row label{font-size:.7rem}
.spr-item-row .spr-spec{grid-column:1/-1}
.spr-remove{margin-bottom:10px}
@media(max-width:900px){.spr-list{grid-template-columns:1fr}}
@media(max-width:560px){.spr-item-row{grid-template-columns:1fr 1fr}.spr-item-row .form-group:first-child{grid-column:1/-1}.spr-remove{grid-column:2;justify-self:end;margin:0}}
</style>

<script>
// Item rows of the new and the edit form. Listens on the page, because the edit form arrives later.
(function () {
    function sync(list) { list.querySelectorAll('[data-spr-remove]').forEach(function (b) { b.hidden = list.children.length === 1; }); total(list); }
    function total(list) {
        var sum = Array.from(list.children).reduce(function (t, row) { return t + (parseFloat(row.querySelector('[name$="[quantity]"]').value) || 0) * (parseFloat(row.querySelector('[name$="[estimated_unit_cost]"]').value) || 0); }, 0);
        list.closest('form').querySelector('[data-spr-total]').textContent = sum.toLocaleString('en', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
    }
    document.addEventListener('click', function (e) {
        var remove = e.target.closest('[data-spr-remove]');
        if (remove) {
            var rows = remove.closest('[data-spr-items]');
            if (rows.children.length > 1) { remove.closest('.spr-item-row').remove(); sync(rows); }
            return;
        }
        var add = e.target.closest('[data-spr-add]');
        if (!add) return;
        var list = add.closest('form').querySelector('[data-spr-items]');
        var next = Number(list.dataset.next);
        var row = list.firstElementChild.cloneNode(true);
        row.querySelectorAll('input').forEach(function (input) {
            input.name = input.name.replace(/items\[\d+\]/, 'items[' + next + ']');
            input.value = input.name.endsWith('[quantity]') ? '1' : (input.type === 'hidden' ? '0' : '');
        });
        list.dataset.next = next + 1;
        list.appendChild(row);
        sync(list);
        row.querySelector('input').focus();
    });
    document.addEventListener('input', function (e) { var list = e.target.closest('[data-spr-items]'); if (list) total(list); });
    document.addEventListener('record-modal:open', function (e) { e.detail.querySelectorAll('[data-spr-items]').forEach(sync); });
    document.addEventListener('DOMContentLoaded', function () { document.querySelectorAll('[data-spr-items]').forEach(sync); });
})();
</script>
@include('partials.record-modal-host', ['view' => $dialog, 'data' => $dialogData, 'listUrl' => $dialog ? route('staff.purchase-requests.index') : null])
@endsection
