{{-- Upload a monday.com export. Expects $action. --}}
@php $importErrors = $errors->getBag('mondayImport'); @endphp
<div class="eh-modal" id="monday-import" aria-hidden="true" role="dialog" aria-modal="true" aria-labelledby="monday-import-title" @if($importErrors->any()) data-modal-autoopen @endif>
<div class="eh-modal-dialog">
<form method="POST" action="{{ $action }}" enctype="multipart/form-data">
    @csrf
    <div class="eh-modal-header">
        <div><h2 id="monday-import-title">Import from monday.com</h2><p>You can check everything before any task is added.</p></div>
        <button type="button" class="eh-modal-close" data-modal-close aria-label="Close"><i class="fas fa-xmark" aria-hidden="true"></i></button>
    </div>
    <div class="eh-modal-body">
        @if($importErrors->any())<div class="icm-notice" role="alert"><span><i class="fas fa-triangle-exclamation" aria-hidden="true"></i> {{ $importErrors->first() }}</span></div>@endif
        <ol style="margin:0 0 14px;padding-left:20px;font-size:.85rem;color:#475467;line-height:1.6">
            <li>In monday.com, open the board and its menu (the three dots).</li>
            <li>Choose the option to export the board to Excel.</li>
            <li>Upload that file here.</li>
        </ol>
        <div class="form-group"><label for="monday-file">Exported file *</label><input id="monday-file" type="file" name="file" required accept=".xlsx,.xls,.csv"><small class="form-hint">Excel or CSV, up to 10 MB and {{ number_format(\App\Services\Tasks\MondayExportReader::MAX_TASKS) }} tasks.</small></div>
    </div>
    <div class="eh-modal-footer">
        <button type="button" class="btn btn-outline" data-modal-close>Cancel</button>
        <button class="btn btn-primary">Continue</button>
    </div>
</form>
</div>
</div>
