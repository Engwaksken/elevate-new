{{-- Budget line picker grouped by activity. Expects $id, optional $name (budget_line_id), $selected, $required. --}}
@php
    $budgetLineOptions = \App\Models\BudgetLine::with('activity:id,title,activity_code')->orderBy('activity_id')->orderBy('code')->get()->groupBy(fn ($l) => trim(($l->activity?->activity_code ? $l->activity->activity_code.' · ' : '').($l->activity?->title ?? 'Activity')));
@endphp
<select id="{{ $id }}" name="{{ $name ?? 'budget_line_id' }}" @required($required ?? false)>
    <option value="">{{ ($required ?? false) ? 'Select budget line' : 'Not charged to a budget line' }}</option>
    @foreach($budgetLineOptions as $activity => $lines)
        <optgroup label="{{ $activity }}">
            @foreach($lines as $line)
                <option value="{{ $line->id }}" @selected((int) ($selected ?? 0) === $line->id)>{{ $line->label() }} ({{ $line->currency }} {{ number_format((float) $line->amount, 0) }})</option>
            @endforeach
        </optgroup>
    @endforeach
</select>
@if($budgetLineOptions->isEmpty())<small class="form-hint">No budget lines yet. Finance adds them per activity under Finance › Budget lines.</small>@endif
