{{--
    Spreadsheet bulk upload modal.
    @include('partials.bulk-upload-modal', [
        'id' => 'importSuppliersModal', 'title' => 'Bulk upload suppliers', 'noun' => 'suppliers',
        'action' => route(...), 'template' => route(...), 'columns' => Importer::columns(),
        'notes' => 'optional extra sentence', 'extra' => 'optional extra form fields (HTML)',
    ])
--}}
@php
    $uploadRequired = collect($columns)->filter(fn ($c) => $c[0])->keys()->all();
@endphp
<div class="eh-modal" id="{{ $id }}" aria-hidden="true"><div class="eh-modal-dialog">
<div class="eh-modal-header"><div><h2>{{ $title }}</h2><p>Add many {{ $noun }} at once from a spreadsheet.</p></div><button type="button" class="eh-modal-close" data-modal-close aria-label="Close"><i class="fas fa-xmark" aria-hidden="true"></i></button></div>
<form method="POST" action="{{ $action }}" enctype="multipart/form-data">@csrf
<div class="eh-modal-body">
    <ol style="margin:0 0 12px 18px;line-height:1.7">
        <li><a href="{{ $template }}"><i class="fas fa-download" aria-hidden="true"></i> Download the template</a> and open it in Excel.</li>
        <li>Replace the example row with your {{ $noun }}, one per row. Required: <strong>{{ implode(', ', $uploadRequired) }}</strong>.</li>
        <li>Save as CSV or Excel and upload it here. Every row is checked first; nothing is saved if a row has a problem.</li>
    </ol>
    @if(! empty($notes))<p class="form-hint">{{ $notes }}</p>@endif
    <details style="margin-bottom:12px"><summary>Column guide</summary>
        <table class="admin-table" style="margin-top:6px"><tbody>
        @foreach($columns as $column => [$required, $example, $hint])
            <tr><td><code>{{ $column }}</code>{{ $required ? ' *' : '' }}</td><td>{{ $hint ?: '-' }}</td></tr>
        @endforeach
        </tbody></table>
        @if(! empty($guide))<p class="form-hint">{{ $guide }}</p>@endif
    </details>
    {!! $extra ?? '' !!}
    <div class="form-group"><label for="{{ $id }}-file">File (CSV, XLS or XLSX, up to 10 MB) *</label><input id="{{ $id }}-file" type="file" name="file" accept=".csv,.xls,.xlsx" required></div>
</div>
<div class="eh-modal-footer"><button type="button" class="btn btn-outline" data-modal-close>Cancel</button><button type="submit" class="btn btn-primary"><i class="fas fa-file-arrow-up" aria-hidden="true"></i> Upload</button></div>
</form>
</div></div>
