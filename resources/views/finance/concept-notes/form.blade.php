@extends('layouts.admin')
@section('title',($note->exists ? 'Edit '.$note->reference_number : 'New concept note').' | ElevateHer360')
@section('content')
@php
    $schedule = old('schedule', $note->exists ? $note->scheduleItems->map(fn ($r) => ['date' => $r->date?->format('Y-m-d'), 'activity' => $r->activity, 'location' => $r->location, 'focus' => $r->focus])->all() : []);
    $budget = old('budget', $note->exists ? $note->budgetItems->map(fn ($r) => ['item' => $r->item, 'days' => (float) $r->days, 'rate' => (float) $r->rate, 'quantity' => (float) $r->quantity, 'remarks' => $r->remarks])->all() : []);
    $schedule = $schedule ?: [['date' => null, 'activity' => '', 'location' => '', 'focus' => '']];
    $budget = $budget ?: [['item' => '', 'days' => 1, 'rate' => '', 'quantity' => 1, 'remarks' => '']];
    // Tabs group the WITU sections; the printed note keeps its own order.
    $cnTabs = [
        'basics' => ['label' => 'Basics', 'icon' => 'fa-circle-info', 'sections' => []],
        'background' => ['label' => 'Background', 'icon' => 'fa-book-open', 'sections' => ['background', 'rationale', 'purpose']],
        'objectives' => ['label' => 'Objectives & Outputs', 'icon' => 'fa-bullseye', 'sections' => ['objectives', 'questions', 'outputs', 'contribution']],
        'activities' => ['label' => 'Activities', 'icon' => 'fa-calendar-days', 'sections' => ['schedule', 'approach', 'duration']],
        'budget' => ['label' => 'Budget', 'icon' => 'fa-coins', 'sections' => ['budget', 'considerations']],
    ];
    $cnTabFields = ['basics' => ['title', 'location', 'activity_id', 'start_date', 'end_date', 'currency']];
    foreach ($cnTabs as $tabKey => $tab) {
        foreach ($tab['sections'] as $section) {
            $cnTabFields[$tabKey][] = 'sections.'.$section;
        }
    }
    $cnTabFields['activities'] = array_merge($cnTabFields['activities'], ['schedule', 'schedule.*', 'schedule.*.date', 'schedule.*.activity', 'schedule.*.location', 'schedule.*.focus']);
    $cnTabFields['budget'] = array_merge($cnTabFields['budget'], ['budget', 'budget.*', 'budget.*.item', 'budget.*.days', 'budget.*.rate', 'budget.*.quantity', 'budget.*.remarks']);
    $cnTabList = collect($cnTabs)->map(fn ($t, $k) => ['label' => $t['label'], 'icon' => $t['icon'], 'fields' => $cnTabFields[$k]])->all();
@endphp
<style>
.cn-grid{display:grid;gap:6px;align-items:start}
.cn-sched{grid-template-columns:140px 1.2fr 1fr 2fr 34px}
.cn-budget{grid-template-columns:2.2fr 80px 130px 80px 120px 1.2fr 34px}
@media(max-width:900px){.cn-sched,.cn-budget{grid-template-columns:1fr}}
.cn-section{border-top:1px solid var(--ad-border,#e4e7ec);padding-top:12px;margin-top:12px}
.form-tabs__panels .cn-section:first-child{border-top:0;padding-top:0;margin-top:0}
.cn-section h3{margin:0 0 2px;font-size:1rem;color:#4a6fa5}
.cn-section textarea{width:100%}
</style>
<div class="admin-page-header">
    <div><span class="admin-eyebrow"><a href="{{ route('staff.concept-notes.index') }}">My Concept Notes</a></span><h1>{{ $note->exists ? $note->reference_number : 'New concept note' }}</h1><p>Written in the WITU concept note format. Empty sections are left out of the printed note and the rest are numbered in order.</p></div>
    @if($note->exists)<div class="admin-page-actions"><x-export-buttons :formats="[]"><a href="{{ route('staff.concept-notes.pdf', $note) }}"><i class="fas fa-file-pdf" aria-hidden="true"></i> Export PDF</a></x-export-buttons></div>@endif
</div>
@if($errors->any())<div class="alert alert-danger" role="alert">@foreach($errors->all() as $e)<div>{{ $e }}</div>@endforeach</div>@endif
@if($note->status === 'returned' && $note->review_notes)<div class="alert alert-warning" role="status"><strong>Returned by {{ $note->reviewer?->name }}:</strong> {{ $note->review_notes }}</div>@endif

<form method="POST" action="{{ $note->exists ? route('staff.concept-notes.update', $note) : route('staff.concept-notes.store') }}" data-cn-form>@csrf @if($note->exists) @method('PUT') @endif
<div class="admin-panel">
<x-form-tabs id="concept-note-tabs" label="Concept note sections" :tabs="$cnTabList">
<x-form-tab name="basics">
    <div class="modal-grid">
        <div class="form-group full"><label for="cn-title">Title *</label><input id="cn-title" name="title" value="{{ old('title', $note->title) }}" required maxlength="255" placeholder="e.g. WITU Participation in the 10X Learning Visit"></div>
        <div class="form-group"><label for="cn-location">Location</label><input id="cn-location" name="location" value="{{ old('location', $note->location) }}" maxlength="190" placeholder="e.g. Western Uganda"></div>
        <div class="form-group"><label for="cn-activity">Workplan activity</label><select id="cn-activity" name="activity_id"><option value="">Not linked</option>@foreach($activities as $a)<option value="{{ $a->id }}" @selected((int) old('activity_id', $note->activity_id) === $a->id)>{{ $a->activity_code ? $a->activity_code.' · ' : '' }}{{ $a->title }}</option>@endforeach</select><small class="form-hint">Lets finance add this budget to the activity.</small></div>
        <div class="form-group"><label for="cn-start">Start date</label><input id="cn-start" type="date" name="start_date" value="{{ old('start_date', $note->start_date?->format('Y-m-d')) }}"></div>
        <div class="form-group"><label for="cn-end">End date</label><input id="cn-end" type="date" name="end_date" value="{{ old('end_date', $note->end_date?->format('Y-m-d')) }}"></div>
        <div class="form-group"><label for="cn-currency">Currency *</label><input id="cn-currency" name="currency" value="{{ old('currency', $note->currency ?: 'UGX') }}" maxlength="3" required></div>
    </div>
    <p class="form-hint">Fill in the other tabs in any order. Empty sections are left out of the printed note.</p>
</x-form-tab>

    @foreach(collect($cnTabs)->except('basics') as $tabKey => $tab)
    <x-form-tab :name="$tabKey">
    @foreach(collect(\App\Models\ConceptNote::SECTIONS)->only($tab['sections']) as $key => [$heading, $hint, $style])
        <div class="cn-section">
            <h3>{{ $heading }}</h3>
            @if($style === 'schedule')
                <p class="form-hint">Day-by-day plan. Leave the activity blank to drop a row.</p>
                <div class="cn-grid cn-sched" style="font-weight:600;font-size:.85rem"><span>Date</span><span>Activity</span><span>Location</span><span>Focus</span><span></span></div>
                <div data-rows="schedule">
                    @foreach(array_values($schedule) as $i => $row)
                    <div class="cn-grid cn-sched" data-row style="margin-top:4px">
                        <input type="date" name="schedule[{{ $i }}][date]" value="{{ $row['date'] ?? '' }}" aria-label="Date">
                        <input name="schedule[{{ $i }}][activity]" value="{{ $row['activity'] ?? '' }}" aria-label="Activity">
                        <input name="schedule[{{ $i }}][location]" value="{{ $row['location'] ?? '' }}" aria-label="Location">
                        <textarea name="schedule[{{ $i }}][focus]" rows="2" aria-label="Focus">{{ $row['focus'] ?? '' }}</textarea>
                        <button type="button" class="btn-icon danger" data-remove-row aria-label="Remove row"><i class="fas fa-xmark" aria-hidden="true"></i></button>
                    </div>
                    @endforeach
                </div>
                <button type="button" class="btn btn-outline btn-sm" data-add-row="schedule" style="margin-top:6px"><i class="fas fa-plus" aria-hidden="true"></i> Add day / activity</button>
            @elseif($style === 'budget')
                <textarea name="sections[{{ $key }}]" rows="2" placeholder="{{ $hint }}" aria-label="Budget note">{{ old('sections.'.$key, $note->sections[$key] ?? '') }}</textarea>
                <div class="cn-grid cn-budget" style="font-weight:600;font-size:.85rem;margin-top:8px"><span>Item</span><span>Days</span><span>Rate</span><span>Quantity</span><span>Amount</span><span>Remarks</span><span></span></div>
                <div data-rows="budget">
                    @foreach(array_values($budget) as $i => $row)
                    <div class="cn-grid cn-budget" data-row style="margin-top:4px">
                        <input name="budget[{{ $i }}][item]" value="{{ $row['item'] ?? '' }}" aria-label="Item" placeholder="e.g. Full day per diem (M&E Officer)">
                        <input type="number" step="any" min="0" name="budget[{{ $i }}][days]" value="{{ $row['days'] ?? 1 }}" aria-label="Days" data-b>
                        <input type="number" step="any" min="0" name="budget[{{ $i }}][rate]" value="{{ $row['rate'] ?? '' }}" aria-label="Rate" data-b>
                        <input type="number" step="any" min="0" name="budget[{{ $i }}][quantity]" value="{{ $row['quantity'] ?? 1 }}" aria-label="Quantity" data-b>
                        <span data-amount style="text-align:right;padding-top:8px">0</span>
                        <input name="budget[{{ $i }}][remarks]" value="{{ $row['remarks'] ?? '' }}" aria-label="Remarks" placeholder="e.g. 13–15 October">
                        <button type="button" class="btn-icon danger" data-remove-row aria-label="Remove row"><i class="fas fa-xmark" aria-hidden="true"></i></button>
                    </div>
                    @endforeach
                </div>
                <p style="display:flex;justify-content:space-between;margin-top:6px"><button type="button" class="btn btn-outline btn-sm" data-add-row="budget"><i class="fas fa-plus" aria-hidden="true"></i> Add budget item</button><strong>Total: <span data-budget-total>0</span></strong></p>
                <p class="form-hint">Amount = days × rate × quantity.</p>
            @else
                <p class="form-hint">{{ $hint }}</p>
                <textarea name="sections[{{ $key }}]" rows="{{ in_array($style, ['list', 'bullets'], true) ? 5 : 4 }}" aria-label="{{ $heading }}">{{ old('sections.'.$key, $note->sections[$key] ?? '') }}</textarea>
            @endif
        </div>
    @endforeach
    </x-form-tab>
    @endforeach
</x-form-tabs>

    <div style="display:flex;gap:8px;justify-content:flex-end;margin-top:16px">
        <a class="btn btn-outline" href="{{ route('staff.concept-notes.index') }}">Cancel</a>
        <button class="btn btn-outline" name="action" value="draft">Save draft</button>
        <button class="btn btn-primary" name="action" value="submit" onclick="return confirm('Submit this concept note for approval? You cannot edit it unless it is returned.')"><i class="fas fa-paper-plane" aria-hidden="true"></i> Submit for approval</button>
    </div>
</div>
</form>
<script>
document.addEventListener('DOMContentLoaded', function () {
    const form = document.querySelector('[data-cn-form]');
    const total = () => {
        let t = 0;
        form.querySelectorAll('[data-rows="budget"] [data-row]').forEach(r => { const v = [...r.querySelectorAll('[data-b]')].map(i => parseFloat(i.value) || 0); const a = v[0] * v[1] * v[2]; r.querySelector('[data-amount]').textContent = a.toLocaleString(); t += a; });
        form.querySelector('[data-budget-total]').textContent = t.toLocaleString();
    };
    form.addEventListener('click', e => {
        const add = e.target.closest('[data-add-row]');
        if (add) {
            const box = form.querySelector('[data-rows="' + add.dataset.addRow + '"]');
            const row = box.lastElementChild.cloneNode(true); const next = box.children.length;
            row.querySelectorAll('input,textarea').forEach(i => { i.name = i.name.replace(/\[\d+\]/, '[' + next + ']'); i.value = /\[(days|quantity)\]$/.test(i.name) ? 1 : ''; });
            box.appendChild(row); total();
        }
        const rm = e.target.closest('[data-remove-row]');
        if (rm) { const box = rm.closest('[data-rows]'); if (box.children.length > 1) { rm.closest('[data-row]').remove(); } else { rm.closest('[data-row]').querySelectorAll('input,textarea').forEach(i => { if (i.type !== 'number') i.value = ''; }); } total(); }
    });
    form.addEventListener('input', total); total();
});
</script>
@endsection
