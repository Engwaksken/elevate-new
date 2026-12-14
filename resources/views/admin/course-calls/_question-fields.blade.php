{{-- Fields for one application question. Expects $question (or null), $bag (error bag), $types, $prefix. --}}
@php
    $fresh = $bag->any();
    $val = fn ($field, $default = null) => $fresh ? old($field, $default) : $default;
    $type = $val('question_type', $question?->question_type ?? 'short_text');
@endphp
<div class="cq-grid">
    <div class="form-group"><label for="{{ $prefix }}-text">Question *</label>
        <input id="{{ $prefix }}-text" name="question_text" required maxlength="1000" value="{{ $val('question_text', $question?->question_text) }}" placeholder="e.g. Why do you want to join this course?">
        @if($bag->has('question_text'))<small class="form-error">{{ $bag->first('question_text') }}</small>@endif</div>
    <div class="form-group"><label for="{{ $prefix }}-type">Answer type *</label>
        <select id="{{ $prefix }}-type" name="question_type">@foreach($types as $key => $label)<option value="{{ $key }}" @selected($type === $key)>{{ $label }}</option>@endforeach</select></div>
</div>
<div class="form-group" data-options><label for="{{ $prefix }}-options">Choices (one per line) *</label>
    <textarea id="{{ $prefix }}-options" name="options_text" rows="4" placeholder="Kampala&#10;Gulu&#10;Mbarara">{{ $val('options_text', implode("\n", $question?->options ?? [])) }}</textarea>
    @if($bag->has('options_text'))<small class="form-error">{{ $bag->first('options_text') }}</small>@endif</div>
<label style="display:flex;gap:8px;align-items:center;margin-bottom:12px"><input type="hidden" name="is_required" value="0"><input type="checkbox" name="is_required" value="1" @checked($val('is_required', $question?->is_required ?? true))> Applicants must answer this question</label>
