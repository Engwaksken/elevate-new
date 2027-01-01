@extends('layouts.admin')
@section('title','My Concept Notes | ElevateHer360')
@section('content')
<div class="admin-page-header">
    <div><span class="admin-eyebrow">Self-service</span><h1>My Concept Notes</h1><p>Write concept notes in the WITU format, submit them for approval, then raise a requisition from the approved budget.</p></div>
    <div class="admin-page-actions"><a class="btn btn-primary" href="{{ route('staff.concept-notes.create') }}" data-record-modal-link><i class="fas fa-plus" aria-hidden="true"></i> New concept note</a></div>
</div>
@if($errors->any() && ! $dialog)<div class="alert alert-danger" role="alert">@foreach($errors->all() as $e)<div>{{ $e }}</div>@endforeach</div>@endif
<div class="admin-stats-grid">
    <x-stat-card label="Concept notes" :value="$stats['total']" icon="fa-file-lines" hint="Written by you" />
    <x-stat-card label="To finish" :value="$stats['draft'] + $stats['returned']" icon="fa-pen" :hint="$stats['returned'] ? $stats['returned'].' returned for changes' : ($stats['draft'] ? 'Drafts not submitted' : 'Nothing to finish')" :tone="$stats['returned'] ? 'warning' : null" />
    <x-stat-card label="Awaiting approval" :value="$stats['waiting']" icon="fa-hourglass-half" :hint="$stats['waiting'] ? 'With the approvers' : 'Nothing waiting'" :tone="$stats['waiting'] ? 'info' : null" />
    <x-stat-card label="Approved" :value="$stats['approved']" icon="fa-circle-check" :hint="$stats['approved_value']->map(fn ($total, $currency) => $currency.' '.number_format((float) $total, 0))->implode(', ') ?: 'None yet'" :tone="$stats['approved'] ? 'success' : null" />
    @if($stats['rejected'])<x-stat-card label="Rejected" :value="$stats['rejected']" icon="fa-circle-xmark" hint="Not going ahead" tone="danger" />@endif
</div>
<div class="admin-panel">
<div class="admin-table-wrap"><table class="admin-table">
<thead><tr><th>Concept note</th><th>Activity</th><th>Budget</th><th>Status</th><th class="table-actions"></th></tr></thead>
<tbody>
@forelse($notes as $note)
    <tr>
        <td><strong>{{ $note->title }}</strong><small class="admin-cell-hint">{{ $note->reference_number }}{{ $note->subtitle() ? ' · '.$note->subtitle() : '' }}</small></td>
        <td>{{ $note->activity ? trim(($note->activity->activity_code ? $note->activity->activity_code.' ' : '').$note->activity->title) : '-' }}</td>
        <td>{{ $note->currency }} {{ number_format((float) $note->total_amount, 0) }}</td>
        <td><span class="status-chip {{ ['draft' => 'draft', 'submitted' => 'pending', 'approved' => 'approved', 'returned' => 'rejected', 'rejected' => 'rejected', 'reviewed' => 'pending', 'finance_reviewed' => 'pending', 'finance_approved' => 'pending'][$note->status] ?? $note->status }}">{{ $note->statusLabel() }}</span>
            @if(in_array($note->status, ['returned', 'rejected'], true) && ($answer = $note->approvalActions->whereIn('action', ['returned', 'rejected'])->where('stage', '!=', 'department')->last()))<small class="admin-cell-hint">{{ $answer->actor_name }}: {{ $answer->comments }}</small>@endif
            @if($note->review_notes)<small class="admin-cell-hint">{{ $note->review_notes }}</small>@endif
            @foreach($note->requisitions as $r)<small class="admin-cell-hint">{{ $r->requisition_number }} · {{ \App\Models\FinanceRequisition::STATUS_LABELS[$r->status] ?? $r->status }}</small>@endforeach</td>
        <td class="table-actions"><div class="action-group">
            <a class="btn-icon" href="{{ route('staff.concept-notes.pdf', $note) }}" title="PDF" aria-label="PDF of {{ $note->reference_number }}"><i class="fas fa-file-pdf" aria-hidden="true"></i></a>
            <a class="btn btn-outline btn-sm" href="{{ route('staff.concept-notes.show', $note) }}" data-record-modal-link>View</a>
            @if($note->isEditable())<a class="btn btn-outline btn-sm" href="{{ route('staff.concept-notes.edit', $note) }}" data-record-modal-link>Edit</a>@endif
            @if($note->status === 'approved')<button type="button" class="btn btn-primary btn-sm" data-modal-open="cnReq{{ $note->id }}">Raise requisition</button>@endif
            @if($note->status === 'draft')<form method="POST" action="{{ route('staff.concept-notes.destroy', $note) }}" onsubmit="return confirm('Delete this draft?')">@csrf @method('DELETE')<button class="btn-icon danger" title="Delete" aria-label="Delete {{ $note->reference_number }}"><i class="fas fa-trash" aria-hidden="true"></i></button></form>@endif
        </div></td>
    </tr>
@empty
    <tr><td colspan="5"><div class="admin-empty">No concept notes yet.</div></td></tr>
@endforelse
</tbody></table></div>
<div class="admin-pagination">{{ $notes->links() }}</div>
</div>

@foreach($notes as $note)
    @continue($note->status !== 'approved')
    <div class="eh-modal" id="cnReq{{ $note->id }}" aria-hidden="true"><div class="eh-modal-dialog">
    <div class="eh-modal-header"><div><h2>Raise requisition</h2><p>{{ $note->reference_number }} · lines come from the concept note budget ({{ $note->currency }} {{ number_format((float) $note->total_amount, 0) }}).</p></div><button type="button" class="eh-modal-close" data-modal-close aria-label="Close"><i class="fas fa-xmark" aria-hidden="true"></i></button></div>
    <form method="POST" action="{{ route('staff.concept-notes.requisition', $note) }}">@csrf<div class="eh-modal-body"><div class="modal-grid">
        <div class="form-group full"><label for="cnr-line{{ $note->id }}">Budget line *</label>@include('finance.partials.budget-line-select', ['id' => 'cnr-line'.$note->id, 'required' => true, 'selected' => \App\Models\BudgetLine::where('activity_id', $note->activity_id)->value('id')])<small class="form-hint">Where the money comes from. Ask Finance if you do not know it.</small></div>
        <div class="form-group"><label for="cnr-type{{ $note->id }}">Type *</label><select id="cnr-type{{ $note->id }}" name="type">@foreach(\App\Models\FinanceRequisition::TYPES as $k => $label)<option value="{{ $k }}" @selected($k === 'cash_advance')>{{ $label }}</option>@endforeach</select></div>
        <div class="form-group"><label for="cnr-need{{ $note->id }}">Needed by</label><input id="cnr-need{{ $note->id }}" type="date" name="needed_by" value="{{ $note->start_date?->format('Y-m-d') }}"><small class="form-hint">The day you need the money or items.</small></div>
        @include('finance.partials.code-fields', ['prefix' => 'cnr'.$note->id])
    </div></div>
    <div class="eh-modal-footer"><button type="button" class="btn btn-outline" data-modal-close>Cancel</button><button class="btn btn-outline" name="submit_now" value="0">Save as draft</button><button class="btn btn-primary" name="submit_now" value="1">Submit</button></div></form>
    </div></div>
@endforeach
<style>
.cn-grid{display:grid;gap:6px;align-items:start}
.cn-sched{grid-template-columns:140px 1.2fr 1fr 2fr 34px}
.cn-budget{grid-template-columns:2.2fr 80px 130px 80px 120px 1.2fr 34px}
.cn-grid>*{min-width:0;width:100%}
.cn-cell{display:block;margin:0}.cn-cell>span{display:none;font-size:.75rem;font-weight:600;margin-bottom:3px}.cn-cell :is(input,textarea){width:100%}
.cn-head{font-weight:600;font-size:.85rem}
@media(max-width:900px){.cn-sched,.cn-budget{grid-template-columns:1fr}.cn-head{display:none}.cn-cell>span{display:block}.cn-grid[data-row]{border:1px solid var(--ad-border,#e4e7ec);border-radius:10px;padding:10px;margin-bottom:8px}}
.cn-section{border-top:1px solid var(--ad-border,#e4e7ec);padding-top:12px;margin-top:12px}
.form-tabs__panels .cn-section:first-child{border-top:0;padding-top:0;margin-top:0}
.cn-section h3{margin:0 0 2px;font-size:1rem;color:#4a6fa5}
.cn-section textarea{width:100%}
</style>
<script>
// Rows and totals of the concept note form. Listens on the page, because the form arrives later.
(function () {
    function total(form) {
        var sum = 0;
        form.querySelectorAll('[data-rows="budget"] [data-row]').forEach(function (row) {
            var amount = Array.from(row.querySelectorAll('[data-b]')).reduce(function (a, i) { return a * (parseFloat(i.value) || 0); }, 1);
            row.querySelector('[data-amount]').textContent = amount.toLocaleString();
            sum += amount;
        });
        form.querySelector('[data-budget-total]').textContent = sum.toLocaleString();
    }
    document.addEventListener('click', function (e) {
        var form = e.target.closest('[data-cn-form]');
        if (!form) return;
        var add = e.target.closest('[data-add-row]');
        if (add) {
            var list = form.querySelector('[data-rows="' + add.dataset.addRow + '"]');
            var row = list.lastElementChild.cloneNode(true);
            // One more than the highest number in use, so a removed row never gives two rows the same name.
            var next = 1 + Math.max.apply(null, Array.from(list.querySelectorAll('[name]')).map(function (i) { return +i.name.match(/\[(\d+)\]/)[1]; }));
            row.querySelectorAll('input,textarea').forEach(function (i) { i.name = i.name.replace(/\[\d+\]/, '[' + next + ']'); i.value = /\[(days|quantity)\]$/.test(i.name) ? 1 : ''; });
            list.appendChild(row);
            row.querySelector('input').focus();
            total(form);
        }
        var remove = e.target.closest('[data-remove-row]');
        if (remove) {
            var rows = remove.closest('[data-rows]');
            if (rows.children.length > 1) remove.closest('[data-row]').remove();
            else remove.closest('[data-row]').querySelectorAll('input,textarea').forEach(function (i) { i.value = /\[(days|quantity)\]$/.test(i.name) ? 1 : ''; });
            total(form);
        }
    });
    document.addEventListener('input', function (e) { var form = e.target.closest('[data-cn-form]'); if (form) total(form); });
    document.addEventListener('record-modal:open', function (e) { var form = e.detail.querySelector('[data-cn-form]'); if (form) total(form); });
    document.addEventListener('DOMContentLoaded', function () { document.querySelectorAll('[data-cn-form]').forEach(total); });
})();
</script>
@include('partials.record-modal-host', ['view' => $dialog, 'data' => $dialogData, 'listUrl' => $dialog ? route('staff.concept-notes.index') : null])
@endsection
