<div class="form-group"><label for="bl-import-workplan">Workplan</label>
    <select id="bl-import-workplan" name="workplan_id"><option value="">Any workplan</option>@foreach($workplans as $workplan)<option value="{{ $workplan->id }}">{{ $workplan->title }}</option>@endforeach</select>
    <small class="form-hint">Choose one when the same activity code is used in more than one workplan.</small>
</div>
