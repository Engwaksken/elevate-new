@extends('layouts.admin')
@section('title','GL Codes | ElevateHer360 Administration')
@section('content')
@php
    $bulkRoute = route('admin.gl-accounts.bulk-destroy');
    $bulkTableId = 'glAccountsTable';
@endphp
<div class="admin-page-header">
    <div><span class="admin-eyebrow">Finance</span><h1>GL Codes</h1><p>General ledger codes staff pick from on requisitions. Upload your chart of accounts or add codes one by one.</p></div>
    <div class="admin-page-actions"><x-export-buttons /><button type="button" class="btn btn-outline" data-modal-open="importGlModal"><i class="fas fa-file-arrow-up" aria-hidden="true"></i> Bulk upload</button><button type="button" class="btn btn-primary" data-modal-open="glCreate"><i class="fas fa-plus" aria-hidden="true"></i> Add GL Code</button></div>
</div>
@include('partials.import-errors')

<div class="admin-stats-grid compact">
@foreach([['total','GL codes','fa-book'],['active','Active','fa-circle-check'],['inactive','Inactive','fa-circle-pause']] as [$key,$label,$icon])
<div class="admin-stat"><span class="admin-stat-icon"><i class="fas {{ $icon }}" aria-hidden="true"></i></span><div><small>{{ $label }}</small><strong>{{ number_format($stats[$key] ?? 0) }}</strong></div></div>
@endforeach
</div>

<div class="admin-panel">
<form method="GET" class="admin-toolbar" role="search" data-auto-filter>
    <div class="search-box"><i class="fas fa-magnifying-glass" aria-hidden="true"></i><input name="search" value="{{ request('search') }}" placeholder="Search code, name or category..." aria-label="Search GL codes"></div>
    <select name="status" aria-label="Status"><option value="">All statuses</option><option value="active" @selected(request('status')==='active')>Active</option><option value="inactive" @selected(request('status')==='inactive')>Inactive</option></select>
    <select name="per_page" aria-label="Rows per page">@foreach([10,20,25,50,100] as $n)<option value="{{ $n }}" @selected((int)request('per_page',25)===$n)>{{ $n }}/page</option>@endforeach</select>
    <button class="btn btn-primary btn-sm">Apply</button><a href="{{ route('admin.gl-accounts.index') }}" class="btn btn-outline btn-sm">Reset</a>
</form>

@include('partials.admin-bulk-bar', ['bulkRoute' => $bulkRoute, 'bulkTableId' => $bulkTableId])
<div class="admin-table-wrap"><table class="admin-table" id="{{ $bulkTableId }}">
<thead><tr><th style="width:34px"><input type="checkbox" data-select-all data-bulk-target="#{{ $bulkTableId }}-bar" aria-label="Select all"></th><th>Code</th><th>Account name</th><th>Category</th><th>Used by</th><th>Status</th><th class="table-actions">Actions</th></tr></thead>
<tbody>
@forelse($records as $gl)
<tr>
    <td>@if($gl->usage_count > 0)<input type="checkbox" disabled aria-label="{{ $gl->code }} is in use and cannot be deleted" title="In use - cannot be deleted">@else<input type="checkbox" data-row-select value="{{ $gl->id }}" aria-label="Select {{ $gl->code }}">@endif</td>
    <td><strong>{{ $gl->code }}</strong></td>
    <td>{{ $gl->name }}@if($gl->description)<small class="admin-cell-hint">{{ \Illuminate\Support\Str::limit($gl->description, 80) }}</small>@endif</td>
    <td>{{ $gl->category ?: '-' }}</td>
    <td>{{ $gl->usage_count ? number_format($gl->usage_count).' budget line(s) / requisition(s)' : 'Not used yet' }}</td>
    <td><span class="status-chip {{ $gl->is_active ? 'active' : 'inactive' }}">{{ $gl->is_active ? 'Active' : 'Inactive' }}</span></td>
    <td class="table-actions"><div class="action-group">
        <button class="btn-icon" type="button" data-modal-open="gl{{ $gl->id }}" aria-label="Edit {{ $gl->code }}" title="Edit"><i class="fas fa-pen" aria-hidden="true"></i></button>
        <form method="POST" action="{{ route('admin.gl-accounts.toggle', $gl) }}">@csrf @method('PATCH')
            <button class="btn-icon" type="submit" aria-label="{{ $gl->is_active ? 'Deactivate' : 'Activate' }} {{ $gl->code }}" title="{{ $gl->is_active ? 'Deactivate' : 'Activate' }}"><i class="fas {{ $gl->is_active ? 'fa-circle-pause' : 'fa-circle-play' }}" aria-hidden="true"></i></button>
        </form>
        @if($gl->usage_count > 0)
        <button class="btn-icon danger" type="button" disabled aria-label="{{ $gl->code }} is in use and cannot be deleted" title="Used on budget lines or requisitions - deactivate instead"><i class="fas fa-trash" aria-hidden="true"></i></button>
        @else
        <form method="POST" action="{{ route('admin.gl-accounts.destroy', $gl) }}" onsubmit="return confirm('Delete GL code {{ addslashes($gl->code) }}?')">@csrf @method('DELETE')<button class="btn-icon danger" type="submit" aria-label="Delete {{ $gl->code }}" title="Delete"><i class="fas fa-trash" aria-hidden="true"></i></button></form>
        @endif
    </div></td>
</tr>
@empty
<tr><td colspan="7"><div class="admin-empty">No GL codes yet. Use “Bulk upload” for your chart of accounts, or “Add GL Code”.</div></td></tr>
@endforelse
</tbody></table></div>
<div class="admin-pagination">{{ $records->links() }}</div>
</div>

<datalist id="glCategories">@foreach($categories as $c)<option value="{{ $c }}">@endforeach</datalist>
@foreach(collect([null])->concat($records) as $gl)
@php
    $mid = $gl ? 'gl'.$gl->id : 'glCreate';
    $useOld = old('_modal') === $mid;
    $val = fn (string $f) => $useOld ? old($f) : $gl?->{$f};
    $active = $useOld ? (bool) old('is_active') : ($gl ? $gl->is_active : true);
@endphp
<div class="eh-modal" id="{{ $mid }}" aria-hidden="true" role="dialog" aria-modal="true" aria-labelledby="{{ $mid }}-title" @if($useOld && $errors->any()) data-modal-autoopen @endif><div class="eh-modal-dialog">
<div class="eh-modal-header"><div><h2 id="{{ $mid }}-title">{{ $gl ? 'Edit GL code' : 'Add GL code' }}</h2><p>Active codes appear on requisition forms.</p></div><button type="button" class="eh-modal-close" data-modal-close aria-label="Close"><i class="fas fa-xmark" aria-hidden="true"></i></button></div>
<form method="POST" action="{{ $gl ? route('admin.gl-accounts.update', $gl) : route('admin.gl-accounts.store') }}">@csrf @if($gl) @method('PUT') @endif
<input type="hidden" name="_modal" value="{{ $mid }}">
<div class="eh-modal-body">
@if($useOld && $errors->any())<div class="icm-notice" role="alert"><span><i class="fas fa-triangle-exclamation" aria-hidden="true"></i> {{ $errors->first() }}</span></div>@endif
<div class="modal-grid">
    <div class="form-group"><label for="{{ $mid }}-code">Code *</label><input id="{{ $mid }}-code" name="code" value="{{ $val('code') }}" maxlength="50" required placeholder="e.g. 5010">@if($gl && $gl->usage_count)<small class="form-hint">Requisitions already issued keep the old code.</small>@endif</div>
    <div class="form-group"><label for="{{ $mid }}-name">Account name *</label><input id="{{ $mid }}-name" name="name" value="{{ $val('name') }}" maxlength="190" required placeholder="e.g. Travel and transport"></div>
    <div class="form-group"><label for="{{ $mid }}-category">Category</label><input id="{{ $mid }}-category" name="category" value="{{ $val('category') }}" maxlength="100" list="glCategories" placeholder="e.g. Programme costs"><small class="form-hint">Groups codes in the dropdown.</small></div>
    <div class="form-group"><label class="modal-check"><input type="checkbox" name="is_active" value="1" @checked($active)><span>Active - show on requisitions</span></label></div>
    <div class="form-group full"><label for="{{ $mid }}-desc">Description</label><textarea id="{{ $mid }}-desc" name="description" rows="2" maxlength="2000">{{ $val('description') }}</textarea></div>
</div></div>
<div class="eh-modal-footer"><button type="button" class="btn btn-outline" data-modal-close>Cancel</button><button class="btn btn-primary">{{ $gl ? 'Save Changes' : 'Add GL Code' }}</button></div>
</form></div></div>
@endforeach

@include('partials.bulk-upload-modal', [
    'id' => 'importGlModal', 'title' => 'Bulk upload GL codes', 'noun' => 'GL codes',
    'action' => route('admin.gl-accounts.import'), 'template' => route('admin.gl-accounts.import-template'),
    'columns' => \App\Services\Finance\GlAccountImporter::columns(),
    'notes' => 'Codes already on the list are reported and nothing is saved, so you can fix the file and upload again.',
])
@endsection
