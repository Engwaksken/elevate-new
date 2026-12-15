@extends('layouts.admin')
@section('title', 'Open in '.$app.' | ElevateHer360')
@section('content')
<div class="admin-page-header">
    <div><span class="admin-eyebrow">Document libraries</span><h1>Opening in {{ $app }}</h1><p>{{ $file->name }}</p></div>
</div>
<div class="admin-panel" style="max-width:760px">
    <p style="font-size:1.05rem"><i class="fas fa-laptop-file" aria-hidden="true"></i> <strong>{{ $file->name }}</strong> is opening in {{ $app }} on this computer. If your browser asks, choose <em>Open</em>.</p>
    <p><a class="btn btn-primary" href="{{ $officeUrl }}" data-desktop-launch><i class="fas fa-up-right-from-square" aria-hidden="true"></i> Open in {{ $app }}</a></p>
    <ul style="line-height:1.8">
        <li>Edit as usual and press <strong>Save</strong> (Ctrl+S). The file is saved straight back to the library; there is nothing to upload.</li>
        <li>Saves become new versions in <em>Version history</em> (saves a few minutes apart are kept as one version).</li>
        <li>While you have it open, others see it as locked for editing. Close the file in {{ $app }} when you finish.</li>
        <li>This private link works for {{ $hours }} hours and only for you. After that, open the file again from the library.</li>
    </ul>
    <details style="margin-top:12px"><summary>Nothing happened, or using LibreOffice or a Mac?</summary>
        <p style="margin-top:8px">You need Microsoft Office (Word, Excel, PowerPoint) installed on this computer. On a phone or tablet, use <em>Download</em> and <em>Upload new version</em> instead.</p>
        <p>In LibreOffice or Office, you can also choose <strong>File &rarr; Open</strong> and paste this address:</p>
        <div style="display:flex;gap:8px"><input type="text" readonly value="{{ $davUrl }}" id="dav-url" style="flex:1" aria-label="File address"><button type="button" class="btn btn-outline" data-copy="#dav-url"><i class="fas fa-copy" aria-hidden="true"></i> Copy</button></div>
        <p class="form-hint">Keep this address private: anyone with it can edit this file until it expires.</p>
    </details>
    <p style="margin-top:16px"><a href="{{ route('staff.documents.library', ['department' => $file->department_id, 'folder' => $file->folder_id]) }}"><i class="fas fa-arrow-left" aria-hidden="true"></i> Back to the library</a></p>
</div>
<script>
(() => {
    const link = document.querySelector('[data-desktop-launch]');
    setTimeout(() => { window.location.href = link.href; }, 400);
    document.querySelector('[data-copy]')?.addEventListener('click', (e) => {
        const input = document.querySelector(e.currentTarget.dataset.copy);
        input.select();
        navigator.clipboard?.writeText(input.value);
        e.currentTarget.innerHTML = '<i class="fas fa-check" aria-hidden="true"></i> Copied';
    });
})();
</script>
@endsection
