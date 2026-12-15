@if(session('import_errors'))
<div class="alert alert-danger" role="alert"><strong>Upload details</strong><ul style="margin:6px 0 0 18px">@foreach(session('import_errors') as $importError)<li>{{ $importError }}</li>@endforeach</ul></div>
@endif
