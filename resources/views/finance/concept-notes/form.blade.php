{{-- Write or change a concept note: a dialog over My Concept Notes (see partials/record-modal-host). Its script is on that page. --}}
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
    $cnExamples = [
        'background' => 'e.g. WITU runs digital skills classes for young women in Kampala. Learners have asked to see how technology businesses work in practice.',
        'rationale' => 'e.g. Learners finish the class without having met an employer. The visit fills that gap before placements start.',
        'purpose' => 'e.g. To give 40 learners first-hand experience of a technology workplace.',
        'objectives' => "e.g. Introduce 40 learners to three technology employers\nAgree internship places with at least two of them",
        'questions' => 'e.g. Which skills do employers look for first?',
        'approach' => 'e.g. Group work: learners visit in groups of ten, each with a mentor',
        'outputs' => "e.g. A visit report with photos\nA list of internship contacts",
        'contribution' => 'e.g. Two programme officers will lead the groups and write the report.',
        'duration' => 'e.g. Four days, 13 to 16 October, with one travel day each way by hired van.',
        'considerations' => 'e.g. Safety: parents sign consent forms for learners under 18',
    ];
    $cnTabList = collect($cnTabs)->map(fn ($t, $k) => ['label' => $t['label'], 'icon' => $t['icon'], 'fields' => $cnTabFields[$k]])->all();
@endphp
<div class="eh-modal is-open is-wide" id="recordModal" data-record-modal data-record-modal-keep role="dialog" aria-modal="true" aria-labelledby="recordModalTitle"><div class="eh-modal-dialog eh-modal-lg" tabindex="-1">
<div class="eh-modal-header"><div><h2 id="recordModalTitle">{{ $note->exists ? 'Edit '.$note->reference_number : 'New concept note' }}</h2><p>Written in the WITU format. Empty sections are left out of the printed note and the rest are numbered in order.</p></div><button type="button" class="eh-modal-close" data-modal-close aria-label="Close"><i class="fas fa-xmark" aria-hidden="true"></i></button></div>
<form method="POST" action="{{ $note->exists ? route('staff.concept-notes.update', $note) : route('staff.concept-notes.store') }}" data-cn-form>@csrf @if($note->exists) @method('PUT') @endif
<div class="eh-modal-body">
@include('partials.record-modal-messages')
@if($note->status === 'returned' && $note->review_notes)<div class="alert alert-warning" role="status"><strong>Returned by {{ $note->reviewer?->name }}:</strong> {{ $note->review_notes }}</div>@endif
<x-form-tabs id="concept-note-tabs" label="Concept note sections" :tabs="$cnTabList">
<x-form-tab name="basics">
    <div class="modal-grid">
        <div class="form-group full"><label for="cn-title">Title *</label><input id="cn-title" name="title" value="{{ old('title', $note->title) }}" required maxlength="255" placeholder="e.g. WITU Participation in the 10X Learning Visit"><small class="form-hint">This is the heading of the printed note.</small></div>
        <div class="form-group"><label for="cn-location">Location</label><input id="cn-location" name="location" value="{{ old('location', $note->location) }}" maxlength="190" placeholder="e.g. Western Uganda"><small class="form-hint">Where the activity takes place.</small></div>
        <div class="form-group"><label for="cn-activity">Workplan activity</label><select id="cn-activity" name="activity_id"><option value="">Not linked</option>@foreach($activities as $a)<option value="{{ $a->id }}" @selected((int) old('activity_id', $note->activity_id) === $a->id)>{{ $a->activity_code ? $a->activity_code.' · ' : '' }}{{ $a->title }}</option>@endforeach</select><small class="form-hint">Lets finance add this budget to the activity.</small></div>
        <div class="form-group"><label for="cn-start">Start date</label><input id="cn-start" type="date" name="start_date" value="{{ old('start_date', $note->start_date?->format('Y-m-d')) }}"><small class="form-hint">First day of the activity, travel included.</small></div>
        <div class="form-group"><label for="cn-end">End date</label><input id="cn-end" type="date" name="end_date" value="{{ old('end_date', $note->end_date?->format('Y-m-d')) }}"><small class="form-hint">Same as the start date for a one-day activity.</small></div>
        <div class="form-group"><label for="cn-currency">Currency *</label><input id="cn-currency" name="currency" value="{{ old('currency', $note->currency ?: 'UGX') }}" maxlength="3" required placeholder="e.g. UGX"><small class="form-hint">Three letters, such as UGX or USD.</small></div>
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
                <div class="cn-grid cn-sched cn-head"><span>Date</span><span>Activity</span><span>Location</span><span>Focus</span><span></span></div>
                <div data-rows="schedule">
                    @foreach(array_values($schedule) as $i => $row)
                    <div class="cn-grid cn-sched" data-row style="margin-top:4px">
                        <label class="cn-cell"><span>Date</span><input type="date" name="schedule[{{ $i }}][date]" value="{{ $row['date'] ?? '' }}" aria-label="Date"></label>
                        <label class="cn-cell"><span>Activity</span><input name="schedule[{{ $i }}][activity]" value="{{ $row['activity'] ?? '' }}" aria-label="Activity" maxlength="255" placeholder="e.g. Visit to a software company"></label>
                        <label class="cn-cell"><span>Location</span><input name="schedule[{{ $i }}][location]" value="{{ $row['location'] ?? '' }}" aria-label="Location" maxlength="190" placeholder="e.g. Fort Portal"></label>
                        <label class="cn-cell"><span>Focus</span><textarea name="schedule[{{ $i }}][focus]" rows="2" aria-label="Focus" placeholder="e.g. How the team works and what it looks for in interns">{{ $row['focus'] ?? '' }}</textarea></label>
                        <button type="button" class="btn-icon danger" data-remove-row aria-label="Remove row"><i class="fas fa-xmark" aria-hidden="true"></i></button>
                    </div>
                    @endforeach
                </div>
                <button type="button" class="btn btn-outline btn-sm" data-add-row="schedule" style="margin-top:6px"><i class="fas fa-plus" aria-hidden="true"></i> Add day / activity</button>
            @elseif($style === 'budget')
                <textarea name="sections[{{ $key }}]" rows="2" placeholder="{{ $hint }}" aria-label="Budget note">{{ old('sections.'.$key, $note->sections[$key] ?? '') }}</textarea>
                <div class="cn-grid cn-budget cn-head"><span>Item</span><span>Days</span><span>Rate</span><span>Quantity</span><span>Amount</span><span>Remarks</span><span></span></div>
                <div data-rows="budget">
                    @foreach(array_values($budget) as $i => $row)
                    <div class="cn-grid cn-budget" data-row style="margin-top:4px">
                        <label class="cn-cell"><span>Item</span><input name="budget[{{ $i }}][item]" value="{{ $row['item'] ?? '' }}" aria-label="Item" placeholder="e.g. Full day per diem (M&E Officer)"></label>
                        <label class="cn-cell"><span>Days</span><input type="number" step="any" min="0" name="budget[{{ $i }}][days]" value="{{ $row['days'] ?? 1 }}" aria-label="Days" placeholder="e.g. 2" data-b></label>
                        <label class="cn-cell"><span>Rate</span><input type="number" step="any" min="0" name="budget[{{ $i }}][rate]" value="{{ $row['rate'] ?? '' }}" aria-label="Rate" placeholder="e.g. 50000" data-b></label>
                        <label class="cn-cell"><span>Quantity</span><input type="number" step="any" min="0" name="budget[{{ $i }}][quantity]" value="{{ $row['quantity'] ?? 1 }}" aria-label="Quantity" placeholder="e.g. 10" data-b></label>
                        <span data-amount style="text-align:right;padding-top:8px">0</span>
                        <label class="cn-cell"><span>Remarks</span><input name="budget[{{ $i }}][remarks]" value="{{ $row['remarks'] ?? '' }}" aria-label="Remarks" placeholder="e.g. 13–15 October"></label>
                        <button type="button" class="btn-icon danger" data-remove-row aria-label="Remove row"><i class="fas fa-xmark" aria-hidden="true"></i></button>
                    </div>
                    @endforeach
                </div>
                <p style="display:flex;justify-content:space-between;margin-top:6px"><button type="button" class="btn btn-outline btn-sm" data-add-row="budget"><i class="fas fa-plus" aria-hidden="true"></i> Add budget item</button><strong>Total: <span data-budget-total>0</span></strong></p>
                <p class="form-hint">Amount = days × rate × quantity.</p>
            @else
                <p class="form-hint">{{ $hint }}</p>
                <textarea name="sections[{{ $key }}]" rows="{{ in_array($style, ['list', 'bullets'], true) ? 5 : 4 }}" aria-label="{{ $heading }}" placeholder="{{ $cnExamples[$key] ?? '' }}">{{ old('sections.'.$key, $note->sections[$key] ?? '') }}</textarea>
            @endif
        </div>
    @endforeach
    </x-form-tab>
    @endforeach
</x-form-tabs>
</div>
<div class="eh-modal-footer">
    @if($note->exists)<a class="btn btn-outline" style="margin-right:auto" href="{{ route('staff.concept-notes.pdf', $note) }}"><i class="fas fa-file-pdf" aria-hidden="true"></i> PDF</a>@endif
    <button type="button" class="btn btn-outline" data-modal-close>Cancel</button>
    <button class="btn btn-outline" name="action" value="draft">Save draft</button>
    <button class="btn btn-primary" name="action" value="submit" onclick="return confirm('Submit this concept note for approval? You cannot edit it unless it is returned.')"><i class="fas fa-paper-plane" aria-hidden="true"></i> Submit for approval</button>
</div>
</form>
</div></div>
