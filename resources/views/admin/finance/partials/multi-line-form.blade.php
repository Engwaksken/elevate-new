{{-- Several budget lines at once. $mid = modal id; $activity = fixed activity or null to choose one from $activityOptions. --}}
@php
    $mlOld = old('_ml') === $mid;
    $mlRows = $mlOld ? array_values(old('lines', [])) : [];
    $mlRows = array_pad($mlRows, max(3, count($mlRows)), []);
    $mlCurrency = $mlOld ? old('currency') : ($activity?->currency ?: 'UGX');
@endphp
<div class="eh-modal" id="{{ $mid }}" aria-hidden="true"><div class="eh-modal-dialog eh-modal-xl">
<div class="eh-modal-header"><div><h2>Add budget lines</h2><p>{{ $activity ? $activity->title : 'Cost an activity line by line. Rows left empty are skipped.' }}</p></div><button type="button" class="eh-modal-close" data-modal-close aria-label="Close"><i class="fas fa-xmark" aria-hidden="true"></i></button></div>
<form method="POST" action="{{ route('admin.finance.budget-lines.store-many') }}" data-multi-line>@csrf
<input type="hidden" name="_ml" value="{{ $mid }}">
<div class="eh-modal-body">
    <div class="modal-grid">
        @if($activity)
            <input type="hidden" name="activity_id" value="{{ $activity->id }}">
        @else
            <div class="form-group full"><label for="{{ $mid }}-activity">Activity *</label>
                <select id="{{ $mid }}-activity" name="activity_id" required>
                    <option value="">Choose an activity...</option>
                    @foreach($activityOptions->groupBy(fn ($a) => $a->workplan?->title ?? 'No workplan') as $plan => $options)
                        <optgroup label="{{ $plan }}">@foreach($options as $option)<option value="{{ $option->id }}" data-currency="{{ $option->currency ?: 'UGX' }}" @selected($mlOld && (int) old('activity_id') === $option->id)>{{ trim($option->activity_code.' '.$option->title) }}</option>@endforeach</optgroup>
                    @endforeach
                </select>
            </div>
        @endif
        <div class="form-group"><label for="{{ $mid }}-cur">Currency *</label><input id="{{ $mid }}-cur" name="currency" value="{{ $mlCurrency }}" maxlength="3" required data-ml-currency></div>
        <div class="form-group"><label for="{{ $mid }}-fs">Funding source</label><x-list-select id="{{ $mid }}-fs" name="funding_source" :options="$fundingSourceOptions" :selected="$mlOld ? old('funding_source') : $activity?->funding_source" placeholder="Select funding source" /></div>
    </div>
    <div class="table-responsive" style="margin-top:10px">
    <table class="admin-table ml-table">
        <thead><tr><th style="width:80px">Code</th><th style="width:150px">GL code</th><th>Description *</th><th style="width:150px">Category</th><th style="width:90px">Unit</th><th style="width:80px">Qty</th><th style="width:120px">Unit cost *</th><th style="width:70px">Freq.</th><th class="bl-num" style="width:110px">Amount</th><th style="width:36px"></th></tr></thead>
        <tbody data-ml-rows>
        @foreach($mlRows as $i => $row)
            <tr data-ml-row>
                <td><input name="lines[{{ $i }}][code]" value="{{ $row['code'] ?? '' }}" maxlength="50" aria-label="Code"></td>
                <td>@include('finance.partials.gl-select', ['name' => 'lines['.$i.'][gl_code]', 'selected' => $row['gl_code'] ?? null, 'label' => 'GL code', 'placeholder' => '-'])</td>
                <td><input name="lines[{{ $i }}][description]" value="{{ $row['description'] ?? '' }}" maxlength="255" aria-label="Description"></td>
                <td><select name="lines[{{ $i }}][category]" aria-label="Category"><option value="">-</option>@foreach(\App\Models\BudgetLine::CATEGORIES as $c)<option @selected(($row['category'] ?? null) === $c)>{{ $c }}</option>@endforeach</select></td>
                <td><input name="lines[{{ $i }}][unit]" value="{{ $row['unit'] ?? '' }}" maxlength="50" aria-label="Unit"></td>
                <td><input type="number" step="any" min="0" name="lines[{{ $i }}][quantity]" value="{{ $row['quantity'] ?? 1 }}" data-q aria-label="Quantity"></td>
                <td><input type="number" step="any" min="0" name="lines[{{ $i }}][unit_cost]" value="{{ $row['unit_cost'] ?? '' }}" data-c aria-label="Unit cost"></td>
                <td><input type="number" step="any" min="0" name="lines[{{ $i }}][frequency]" value="{{ $row['frequency'] ?? 1 }}" data-f aria-label="Frequency"></td>
                <td class="bl-num" data-ml-amount>0</td>
                <td><button type="button" class="btn-icon" data-ml-remove aria-label="Remove row" title="Remove"><i class="fas fa-xmark" aria-hidden="true"></i></button></td>
            </tr>
        @endforeach
        </tbody>
        <tfoot><tr><td colspan="8"><button type="button" class="btn btn-outline btn-sm" data-ml-add><i class="fas fa-plus" aria-hidden="true"></i> Add row</button></td><td class="bl-num"><strong data-ml-total>0</strong></td><td></td></tr></tfoot>
    </table>
    </div>
</div>
<div class="eh-modal-footer"><button type="button" class="btn btn-outline" data-modal-close>Cancel</button><button class="btn btn-primary"><i class="fas fa-check" aria-hidden="true"></i> Save lines</button></div>
</form></div></div>
