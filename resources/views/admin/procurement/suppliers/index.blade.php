@extends('layouts.admin')
@section('title','Suppliers | ElevateHer360 Administration')
@section('content')
@php
    $canEdit = auth()->user()->hasAnyPermission(['procurement.create', 'procurement.approve']);
    $canPrequalify = auth()->user()->hasPermission('procurement.approve');
    $fields = [
        ['name', 'Name *', 'text', true], ['category', 'Category', 'text', false], ['registration_number', 'Registration number', 'text', false], ['tin', 'TIN', 'text', false],
        ['contact_person', 'Contact person', 'text', false], ['phone', 'Phone', 'text', false], ['email', 'Email', 'email', false], ['address', 'Address', 'text', false],
        ['bank_name', 'Bank name', 'text', false], ['bank_account_name', 'Bank account name', 'text', false],
    ];
@endphp
<div class="admin-page-header">
<div><span class="admin-eyebrow">Procurement</span><h1>Suppliers</h1><p>Add suppliers, then pre-qualify them. Only pre-qualified suppliers (approved and not expired) can submit quotations.</p></div>
<div class="admin-page-actions"><x-export-buttons>@if($canEdit)<button type="button" data-modal-open="importSuppliersModal"><i class="fas fa-file-arrow-up" aria-hidden="true"></i> Bulk upload</button>@endif</x-export-buttons>@if($canEdit)<button type="button" class="btn btn-primary" data-modal-open="createSupplierModal"><i class="fas fa-plus" aria-hidden="true"></i> New Supplier</button>@endif</div>
</div>
@include('admin.procurement.partials.nav')
@include('partials.import-errors')

<div class="admin-stats-grid compact">
@foreach([['total','Total suppliers','fa-truck-field'],['pending','Awaiting pre-qualification','fa-clock'],['approved','Pre-qualified','fa-circle-check'],['expiring','Expiring in 30 days','fa-hourglass-half'],['inactive','Suspended / inactive','fa-circle-pause']] as [$key,$label,$icon])
<div class="admin-stat"><span class="admin-stat-icon"><i class="fas {{ $icon }}" aria-hidden="true"></i></span><div><small>{{ $label }}</small><strong>{{ number_format($stats[$key] ?? 0) }}</strong></div></div>
@endforeach
</div>

<div class="admin-panel">
<form method="GET" class="admin-toolbar" data-auto-filter>
<div class="search-box"><i class="fas fa-magnifying-glass" aria-hidden="true"></i><input name="search" value="{{ request('search') }}" placeholder="Search supplier, category, TIN, contact or email..." aria-label="Search suppliers"></div>
<select name="status" aria-label="Status"><option value="">All statuses</option>@foreach(['pending' => 'Awaiting pre-qualification','approved' => 'Pre-qualified','suspended' => 'Suspended','inactive' => 'Inactive'] as $s => $label)<option value="{{ $s }}" @selected(request('status')===$s)>{{ $label }}</option>@endforeach</select>
<select name="per_page" aria-label="Rows per page">@foreach([10,20,25,50,100] as $n)<option value="{{ $n }}" @selected((int)request('per_page',20)===$n)>{{ $n }}/page</option>@endforeach</select>
<button class="btn btn-primary btn-sm">Apply</button><a href="{{ route('admin.procurement.suppliers.index') }}" class="btn btn-outline btn-sm">Reset</a>
</form>

@php
$bulkRoute = route('admin.procurement.suppliers.bulk-destroy');
$bulkTableId = 'suppliersTable';
@endphp
@include('partials.admin-bulk-bar', ['bulkRoute' => $bulkRoute, 'bulkTableId' => $bulkTableId])
<div class="admin-table-wrap"><table class="admin-table" id="{{ $bulkTableId }}"><thead><tr><th style="width:34px"><input type="checkbox" data-select-all data-bulk-target="#{{ $bulkTableId }}-bar" aria-label="Select all"></th><th>Supplier</th><th>Category</th><th>TIN</th><th>Contact</th><th>Pre-qualification</th><th class="table-actions">Actions</th></tr></thead><tbody>
@forelse($suppliers as $supplier)
@php
    $expired = $supplier->status === 'approved' && ! $supplier->isPrequalified();
    $chip = $expired ? ['Expired', 'rejected'] : ([
        'approved' => ['Pre-qualified', 'approved'], 'pending' => ['Awaiting', 'pending'], 'suspended' => ['Suspended', 'rejected'], 'inactive' => ['Inactive', 'inactive'],
    ][$supplier->status] ?? [ucfirst($supplier->status), $supplier->status]);
@endphp
<tr><td><input type="checkbox" data-row-select value="{{ $supplier->id }}" aria-label="Select {{ $supplier->name }}"></td>
<td><strong>{{ $supplier->name }}</strong><small class="admin-cell-hint">{{ $supplier->registration_number ?: 'No registration number' }}</small></td>
<td>{{ $supplier->category ?: '-' }}</td><td>{{ $supplier->tin ?: '-' }}</td>
<td>{{ $supplier->contact_person ?: '-' }}<small class="admin-cell-hint">{{ $supplier->phone ?: $supplier->email }}</small></td>
<td><span class="status-chip {{ $chip[1] }}">{{ $chip[0] }}</span>@if($supplier->status === 'approved')<small class="admin-cell-hint">{{ $supplier->prequalification_expires_on ? 'until '.$supplier->prequalification_expires_on->format('d M Y') : 'no expiry' }}</small>@endif</td>
<td class="table-actions"><div class="action-group">
    @if($canPrequalify && ($supplier->status !== 'approved' || $expired))<button type="button" class="btn btn-outline btn-sm" data-modal-open="prequalify{{ $supplier->id }}"><i class="fas fa-check" aria-hidden="true"></i> Pre-qualify</button>@endif
    @if($canEdit)<button type="button" class="btn-icon" data-modal-open="editSupplier{{ $supplier->id }}" aria-label="Edit {{ $supplier->name }}" title="Edit"><i class="fas fa-pen" aria-hidden="true"></i></button>@endif
    @if($canPrequalify && $supplier->status === 'approved')
        <form method="POST" action="{{ route('admin.procurement.suppliers.status', $supplier) }}" onsubmit="return confirm('Suspend {{ addslashes($supplier->name) }}? It will not be able to quote.')">@csrf<input type="hidden" name="status" value="suspended"><button class="btn-icon danger" aria-label="Suspend {{ $supplier->name }}" title="Suspend"><i class="fas fa-ban" aria-hidden="true"></i></button></form>
    @endif
</div></td></tr>
@empty<tr><td colspan="7"><div class="admin-empty">No suppliers found.</div></td></tr>@endforelse
</tbody></table></div>
<div class="admin-pagination">{{ $suppliers->links() }}</div>
</div>

@if($canEdit)
@foreach(collect([null])->concat($suppliers->items()) as $supplier)
@php $id = $supplier ? 'editSupplier'.$supplier->id : 'createSupplierModal'; @endphp
<div class="eh-modal" id="{{ $id }}" aria-hidden="true"><div class="eh-modal-dialog eh-modal-lg">
<div class="eh-modal-header"><div><h2>{{ $supplier ? 'Edit supplier' : 'New supplier' }}</h2><p>{{ $supplier?->name ?? 'New suppliers wait for pre-qualification before they can quote.' }}</p></div><button type="button" class="eh-modal-close" data-modal-close aria-label="Close"><i class="fas fa-xmark" aria-hidden="true"></i></button></div>
<form method="POST" action="{{ $supplier ? route('admin.procurement.suppliers.update', $supplier) : route('admin.procurement.suppliers.store') }}">@csrf @if($supplier) @method('PUT') @endif
<div class="eh-modal-body"><div class="modal-grid">
@foreach($fields as [$field, $label, $type, $required])
<div class="form-group"><label for="{{ $id }}-{{ $field }}">{{ $label }}</label><input id="{{ $id }}-{{ $field }}" type="{{ $type }}" name="{{ $field }}" value="{{ $supplier?->{$field} }}" @required($required)></div>
@endforeach
<div class="form-group"><label for="{{ $id }}-acct">Bank account number</label><input id="{{ $id }}-acct" name="bank_account_number" autocomplete="off" placeholder="{{ $supplier && $supplier->bank_account_number_encrypted ? 'On file - leave blank to keep' : '' }}"><small class="form-hint">Stored encrypted.</small></div>
</div></div>
<div class="eh-modal-footer"><button type="button" class="btn btn-outline" data-modal-close>Cancel</button><button class="btn btn-primary">{{ $supplier ? 'Save' : 'Create supplier' }}</button></div>
</form></div></div>
@endforeach
@endif

@if($canPrequalify)
@foreach($suppliers as $supplier)
<div class="eh-modal" id="prequalify{{ $supplier->id }}" aria-hidden="true"><div class="eh-modal-dialog">
<div class="eh-modal-header"><div><h2>Pre-qualify supplier</h2><p>{{ $supplier->name }}</p></div><button type="button" class="eh-modal-close" data-modal-close aria-label="Close"><i class="fas fa-xmark" aria-hidden="true"></i></button></div>
<form method="POST" action="{{ route('admin.procurement.suppliers.approve',$supplier) }}">@csrf
<div class="eh-modal-body"><div class="modal-grid">
<div class="form-group"><label for="pq-until-{{ $supplier->id }}">Pre-qualified until</label><input id="pq-until-{{ $supplier->id }}" type="date" name="prequalification_expires_on" value="{{ now()->addYear()->format('Y-m-d') }}"><small class="form-hint">Leave blank for no expiry. After this date the supplier cannot quote until pre-qualified again.</small></div>
<div class="form-group full"><label for="pq-notes-{{ $supplier->id }}">Notes</label><textarea id="pq-notes-{{ $supplier->id }}" name="prequalification_notes" rows="2" placeholder="e.g. Trading licence, tax clearance and references checked.">{{ $supplier->prequalification_notes }}</textarea></div>
</div></div>
<div class="eh-modal-footer"><button type="button" class="btn btn-outline" data-modal-close>Cancel</button><button class="btn btn-primary">Pre-qualify</button></div>
</form></div></div>
@endforeach
@endif
@if($canEdit)
@include('partials.bulk-upload-modal', [
    'id' => 'importSuppliersModal', 'title' => 'Bulk upload suppliers', 'noun' => 'suppliers',
    'action' => route('admin.procurement.suppliers.import'), 'template' => route('admin.procurement.suppliers.import-template'),
    'columns' => \App\Services\Procurement\SupplierImporter::columns(),
    'notes' => 'New suppliers wait for pre-qualification before they can quote.',
])
@endif
@endsection
