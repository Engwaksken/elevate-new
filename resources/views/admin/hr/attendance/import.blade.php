@extends('layouts.admin')
@section('title','Clock file | ElevateHer360 Administration')
@section('content')
@php $fields = \App\Services\Attendance\AttendanceImporter::FIELDS; $formats = \App\Services\Attendance\AttendanceImporter::DATE_FORMATS; @endphp
<div class="admin-page-header"><div><span class="admin-eyebrow"><a href="{{ route('admin.hr.attendance.imports') }}">Clock files</a></span><h1>{{ $import->file_name }}</h1><p>{{ $matching ? 'Step 1 of 2: say what each column is.' : ($import->status === 'preview' ? 'Step 2 of 2: check the rows, then import.' : 'Imported on '.$import->committed_at?->format('d M Y H:i').'.') }}</p></div>
<div class="admin-page-actions">@if(! $matching)<x-export-buttons />@endif
    @if($import->status !== 'imported')<form method="POST" action="{{ route('admin.hr.attendance.imports.destroy', $import) }}">@csrf @method('DELETE')<button class="btn btn-outline">Drop file</button></form>@endif
    @if(! $matching && $import->status === 'preview')<a class="btn btn-outline" href="{{ route('admin.hr.attendance.imports.show', ['import' => $import, 'columns' => 1]) }}">Change columns</a>@if($import->rows_accepted)<form method="POST" action="{{ route('admin.hr.attendance.imports.commit', $import) }}">@csrf<button class="btn btn-primary">Import {{ number_format($import->rows_accepted) }} row(s)</button></form>@endif @endif
</div></div>
@include('admin.hr.attendance._nav')
@if($matching)
@php $chosen = $import->mapping['columns'] ?? $outline['suggested']; $format = old('date_format', $import->mapping['date_format'] ?? (count($outline['formats']) === 1 ? $outline['formats'][0] : '')); @endphp
<div class="admin-panel"><form method="POST" action="{{ route('admin.hr.attendance.imports.preview', $import) }}">@csrf
    @if($outline['timecard'])<p>This is an NGTeco timecard report with {{ number_format($outline['count']) }} row(s) of clock times. The columns below are already filled in, so you can go straight to Check rows.</p>
    @else<p>{{ number_format($outline['count']) }} row(s). Choose either one date and time column, or a date with a time, or a date with the first clock-in and last clock-out.</p>@endif
    <div class="modal-grid">
    @foreach($fields as $field => $label)<div class="form-group"><label for="map-{{ $field }}">{{ $label }}{{ $field === 'device_user_id' ? ' *' : '' }}</label><select id="map-{{ $field }}" name="mapping[{{ $field }}]"><option value="">Not in the file</option>@foreach($outline['headings'] as $i => $heading)<option value="{{ $i }}" @selected((string) old('mapping.'.$field, $chosen[$field] ?? '') === (string) $i)>{{ $heading !== '' ? \Illuminate\Support\Str::limit($heading, 60) : 'Column '.($i + 1) }}</option>@endforeach</select>
        @if(isset($outline['suggested'][$field]) && $outline['sample'])<small class="form-hint">For example {{ \Illuminate\Support\Str::limit(collect($outline['sample'])->pluck($field)->filter()->first(), 40) }}</small>@endif</div>@endforeach
    <div class="form-group"><label for="date-format">How dates are written *</label><select id="date-format" name="date_format" required><option value="">Choose</option>@foreach($formats as $k => $example)<option value="{{ $k }}" @selected($format === $k)>{{ $example }}</option>@endforeach</select>
        @if(count($outline['formats']) > 1)<small class="form-hint">Dates such as {{ $outline['dates'][0] ?? '' }} can be read in more than one way. Check with the device.</small>@endif</div>
    <div class="form-group"><label for="timezone">Time zone of the device *</label><select id="timezone" name="timezone" required>@foreach(array_unique([config('app.timezone'), 'Africa/Kampala', 'UTC']) as $zone)<option @selected(old('timezone', $import->mapping['timezone'] ?? config('app.timezone')) === $zone)>{{ $zone }}</option>@endforeach</select></div>
    </div><button class="btn btn-primary">Check rows</button></form></div>
@else
<div class="admin-stats-grid compact">@foreach(['New' => $import->rows_accepted, 'Duplicate' => $import->rows_duplicate, 'Not usable' => $import->rows_rejected, 'New, number not matched' => $import->rows_unmatched] as $label => $n)<div class="admin-stat"><span class="admin-stat-icon"><i class="fas fa-table-list" aria-hidden="true"></i></span><div><small>{{ $label }}</small><strong>{{ number_format($n) }}</strong></div></div>@endforeach</div>
<div class="admin-panel"><form method="GET" class="admin-toolbar" data-auto-filter><select name="rows" aria-label="Rows"><option value="">All rows</option>@foreach(['ready' => 'New', 'duplicate' => 'Duplicate', 'rejected' => 'Not usable'] as $k => $label)<option value="{{ $k }}" @selected(request('rows') === $k)>{{ $label }}</option>@endforeach</select><button class="btn btn-primary btn-sm">Apply</button></form>
<div class="admin-table-wrap"><table class="admin-table"><thead><tr><th>Row</th><th>Number</th><th>Name in the file</th><th>Clock times</th><th>Result</th></tr></thead><tbody>
@forelse($rows as $r)<tr><td>{{ $r->row_number }}</td><td>{{ $r->device_user_id ?? '-' }}@if($r->status === 'ready' && ! in_array($r->device_user_id, $known, true))<small class="admin-cell-hint">Not matched yet</small>@endif</td><td>{{ $r->person_name }}</td><td>{{ collect($r->punches)->map(fn ($p) => \Carbon\Carbon::parse($p['at'])->format('d M Y H:i').($p['direction'] ? ' '.$p['direction'] : ''))->implode(', ') ?: implode(' | ', $r->source) }}</td>
<td><span class="status-chip {{ ['ready' => 'approved', 'rejected' => 'rejected'][$r->status] ?? 'draft' }}">{{ ['ready' => 'New', 'duplicate' => 'Duplicate', 'rejected' => 'Not usable'][$r->status] }}</span>@if($r->message)<small class="admin-cell-hint">{{ $r->message }}</small>@endif</td></tr>@empty<tr><td colspan="5"><div class="admin-empty">No rows.</div></td></tr>@endforelse
</tbody></table></div><div class="admin-pagination">{{ $rows->links() }}</div></div>
@endif
@endsection
