@extends('layouts.admin')
@section('title','Office care | ElevateHer360')
@section('content')
@include('admin.dashboard._tabs')
<div class="admin-page-header"><div><span class="admin-eyebrow">Office care</span><h1>Today, {{ now()->format('l d F') }}</h1><p>{{ $manages ? 'The cleaning checklist, rooms to set up and supplies running low. You set the weekly schedule below.' : 'Your cleaning list for today, the rooms to set up and the supplies running low.' }}</p></div>
<div class="admin-page-actions"><a href="{{ route('admin.operations.records.index', ['kind' => 'admin']) }}" class="btn btn-outline"><i class="fas fa-screwdriver-wrench" aria-hidden="true"></i> Report a repair or need</a></div></div>
@if($errors->any())<div class="alert alert-danger" role="alert">{{ $errors->first() }}</div>@endif
<div class="admin-stats-grid compact">
    <x-stat-card label="Cleaning done today" :value="$progress['done'].' of '.$progress['total']" icon="fa-broom" :tone="$progress['total'] && $progress['done'] >= $progress['total'] ? 'success' : ($progress['total'] ? 'warning' : null)" />
    <x-stat-card label="Rooms booked today" :value="$rooms->count()" icon="fa-door-open" :hint="$tomorrow ? $tomorrow.' tomorrow' : null" />
    <x-stat-card label="Visitors expected today" :value="$visitors" icon="fa-address-card" />
    <x-stat-card label="Supplies running low" :value="$supplies->count()" icon="fa-pump-soap" :tone="$supplies->count() ? 'danger' : 'success'" />
    <x-stat-card label="Done in the last 7 days" :value="$week['expected'] ? round($week['done'] / $week['expected'] * 100).'%' : '-'" icon="fa-chart-simple" :hint="$week['done'].' of '.$week['expected'].' jobs'" />
</div>

<section class="admin-panel executive-section">
    <div class="admin-panel-head"><div><h2>Cleaning checklist</h2><p>Tick each job when it is done. If you cannot do one, skip it and say why.</p></div></div>
    <ul class="oc-list">
    @forelse($today as $t)
        @php $c = $checks[$t->id] ?? null; @endphp
        <li class="oc-item {{ $c ? 'is-'.$c->status : '' }}">
            <div class="oc-text"><strong>{{ $t->task }}</strong><span>{{ $t->area }}@if($manages && $t->assignee) · {{ $t->assignee->name }}@endif</span>@if($t->instructions)<small>{{ $t->instructions }}</small>@endif
                @if($c)<small class="oc-mark">{{ $c->status === 'done' ? 'Done' : 'Skipped' }} by {{ $c->doer?->name ?? 'someone' }} at {{ $c->updated_at->format('H:i') }}{{ $c->note ? ': '.$c->note : '' }}</small>@endif</div>
            <div class="oc-actions">
            @if($c)
                <form method="POST" action="{{ route('admin.office-care.check', $t) }}">@csrf<input type="hidden" name="status" value="undo"><button class="btn btn-outline btn-sm">Undo</button></form>
            @else
                <form method="POST" action="{{ route('admin.office-care.check', $t) }}">@csrf<input type="hidden" name="status" value="done"><button class="btn btn-primary"><i class="fas fa-check" aria-hidden="true"></i> Done</button></form>
                <details class="oc-skip"><summary class="btn btn-outline btn-sm">Skip</summary>
                    <form method="POST" action="{{ route('admin.office-care.check', $t) }}">@csrf<input type="hidden" name="status" value="skipped"><input name="note" maxlength="500" required placeholder="Why? e.g. no detergent" aria-label="Why it was skipped"><button class="btn btn-outline btn-sm">Save</button></form>
                </details>
            @endif
            </div>
        </li>
    @empty
        <li class="admin-empty">{{ $manages ? 'Nothing is scheduled for today. Add tasks to the schedule below.' : 'Nothing on your list today.' }}</li>
    @endforelse
    </ul>
</section>

<div class="od-split">
    <section class="admin-panel">
        <div class="admin-panel-head"><div><h2>Rooms to set up today</h2><p>Clean and arrange each room before its meeting starts.</p></div></div>
        <ul>@forelse($rooms as $b)<li><span><strong>{{ $b->starts_at->format('H:i') }} to {{ $b->ends_at->format('H:i') }}</strong><small class="admin-cell-hint">{{ $b->room ? \App\Models\RoomBooking::roomName($b->room) : 'Room' }}{{ $b->booker ? ' · booked by '.$b->booker->name : '' }}</small></span><strong>{{ $b->people ? $b->people.' people' : '' }}</strong></li>@empty<li>No rooms booked today.</li>@endforelse</ul>
    </section>
    <section class="admin-panel">
        <div class="admin-panel-head"><div><h2>Supplies running low</h2><p>Tell the stores or your supervisor before they run out.</p></div></div>
        <ul>@forelse($supplies as $s)<li><span>{{ $s->name }}<small class="admin-cell-hint">{{ $s->category }}</small></span><strong style="color:#b42318">{{ \App\Models\StockItem::quantity($s->balance ?? 0) }} {{ $s->unit }} left</strong></li>@empty<li>Nothing is running low.</li>@endforelse</ul>
    </section>
</div>

@if($manages)
<section class="admin-panel executive-section">
    <div class="admin-panel-head" style="display:flex;justify-content:space-between;align-items:center;gap:12px;flex-wrap:wrap"><div><h2>Weekly cleaning schedule</h2><p>Jobs done in the last 7 days ({{ $weekFrom->format('d M') }} to today) against the times each was due.</p></div></div>
    <div class="admin-table-wrap"><table class="admin-table"><thead><tr><th>Task</th><th>Days</th><th>Office assistant</th><th>Last 7 days</th><th></th></tr></thead><tbody>
    @forelse($schedule as $t)
        @php $due = $t->timesDue($weekFrom, today()); $done = (int) ($weekByTask[$t->id] ?? 0); @endphp
        <tr><td><strong>{{ $t->task }}</strong><small class="admin-cell-hint">{{ $t->area }}</small></td><td>{{ $t->daysLabel() }}</td><td>{{ $t->assignee?->name ?? 'Anyone on duty' }}</td>
        <td style="{{ $due && $done < $due ? 'color:#b42318;font-weight:600' : '' }}">{{ $done }} of {{ $due }}</td>
        <td class="table-actions"><details><summary class="btn btn-outline btn-sm">Edit</summary><div style="min-width:min(560px,80vw);padding-top:10px">@include('admin.office-care._task-form', ['task' => $t])
            <form method="POST" action="{{ route('admin.office-care.tasks.toggle', $t) }}" style="margin-top:8px">@csrf<button class="btn btn-outline btn-sm">Take off the schedule</button></form></div></details></td></tr>
    @empty<tr><td colspan="5"><div class="admin-empty">No cleaning tasks yet.</div></td></tr>@endforelse
    </tbody></table></div>
    <details style="margin-top:14px" @if($schedule->isEmpty()) open @endif><summary class="btn btn-primary btn-sm"><i class="fas fa-plus" aria-hidden="true"></i> Add a cleaning task</summary><div style="padding-top:12px">@include('admin.office-care._task-form', ['task' => null])</div></details>
    @if($assistants->isEmpty())<p class="form-hint" style="margin-top:10px">Nobody has the Office Assistant role yet. Give it to your cleaners in Users, so they see this page.</p>@endif
    @if($inactive->isNotEmpty())
    <p style="margin:16px 0 6px;font-weight:600">Off the schedule</p>
    <ul style="list-style:none;padding:0;margin:0">@foreach($inactive as $t)<li style="display:flex;justify-content:space-between;gap:10px;padding:6px 0;border-bottom:1px solid #eaecf0"><span>{{ $t->task }} · {{ $t->area }}</span><form method="POST" action="{{ route('admin.office-care.tasks.toggle', $t) }}">@csrf<button class="btn btn-outline btn-sm">Put back</button></form></li>@endforeach</ul>
    @endif
</section>
@endif
<style>
.oc-list{list-style:none;margin:0;padding:0}
.oc-item{display:flex;justify-content:space-between;align-items:center;gap:14px;padding:14px 4px;border-bottom:1px solid var(--ad-border,#e4e7ec);flex-wrap:wrap}
.oc-item:last-child{border-bottom:0}
.oc-text{display:flex;flex-direction:column;gap:2px;min-width:0;flex:1 1 240px}
.oc-text span{color:#475467}
.oc-text small{color:#667085}
.oc-item.is-done .oc-text strong{text-decoration:line-through;color:#667085}
.oc-item.is-done .oc-mark{color:#05603a}
.oc-item.is-skipped .oc-mark{color:#b54708}
.oc-actions{display:flex;gap:8px;align-items:flex-start;flex-wrap:wrap}
.oc-actions .btn-primary{min-height:44px;padding-inline:20px}
.oc-skip summary{list-style:none;cursor:pointer;min-height:44px;display:inline-flex;align-items:center}
.oc-skip summary::-webkit-details-marker{display:none}
.oc-skip form{display:flex;gap:6px;margin-top:6px}
.oc-skip input{min-width:180px}
details > summary.btn{list-style:none}
details > summary.btn::-webkit-details-marker{display:none}
</style>
@include('admin.operations._style')
@endsection
