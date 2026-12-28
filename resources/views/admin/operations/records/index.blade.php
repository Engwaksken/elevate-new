@extends('layouts.admin')
@section('title','Operations records | ElevateHer360 Administration')
@section('content')
@include('admin.operations._nav')
@php use App\Models\OperationsRecord; $kind = (string) request('kind'); @endphp
<div class="admin-page-header"><div><span class="admin-eyebrow">Operations</span><h1>Operations records</h1><p>Administration requests, compliance obligations, management actions and IT checks.</p></div>
    <div class="admin-page-actions"><x-export-buttons />@include('admin.operations.records._buttons')</div></div>
<div class="admin-panel">
<form method="GET" class="admin-toolbar" role="search" data-auto-filter>
    <div class="search-box"><i class="fas fa-magnifying-glass" aria-hidden="true"></i><input name="search" value="{{ request('search') }}" placeholder="Search title, reference or owner..." aria-label="Search records"></div>
    <select name="status" aria-label="Status"><option value="open">All open</option><option value="overdue" @selected($status === 'overdue')>Overdue</option>@foreach(OperationsRecord::STATUSES as $key => $label)<option value="{{ $key }}" @selected($status === $key)>{{ $label }}</option>@endforeach<option value="all" @selected($status === 'all')>All, with closed</option></select>
    <select name="kind" aria-label="Type"><option value="">All types</option>@foreach(OperationsRecord::KINDS as $key => $k)<option value="{{ $key }}" @selected($kind === $key)>{{ $k[0] }}</option>@endforeach</select>
    <select name="category" aria-label="Category"><option value="">All categories</option>@foreach(isset(OperationsRecord::KINDS[$kind]) ? OperationsRecord::KINDS[$kind][2] : collect(OperationsRecord::KINDS)->pluck(2)->flatten()->unique() as $c)<option @selected(request('category') === $c)>{{ $c }}</option>@endforeach</select>
    <select name="branch" aria-label="Branch"><option value="">All branches</option>@foreach($branches as $b)<option value="{{ $b->id }}" @selected((int) request('branch') === $b->id)>{{ $b->name }}</option>@endforeach</select>
    <select name="department" aria-label="Department"><option value="">All departments</option>@foreach($departments as $d)<option value="{{ $d->id }}" @selected((int) request('department') === $d->id)>{{ $d->name }}</option>@endforeach</select>
    <select name="owner" aria-label="Owner"><option value="">All owners</option>@foreach($owners as $p)<option value="{{ $p->id }}" @selected((int) request('owner') === $p->id)>{{ $p->name }}</option>@endforeach</select>
    <button class="btn btn-primary btn-sm">Apply</button><a href="{{ route('admin.operations.records.index') }}" class="btn btn-outline btn-sm">Reset</a>
</form>
<div class="admin-table-wrap"><table class="admin-table">
<thead><tr><th>Record</th><th>Category</th><th>Owner</th><th>Branch</th><th>Due</th><th>Priority</th><th>Status</th></tr></thead>
<tbody>
@forelse($records as $r)
<tr>
    <td><a href="{{ route('admin.operations.records.show', $r) }}"><strong>{{ $r->title }}</strong></a><small class="admin-cell-hint">{{ $r->reference }} · by {{ $r->requester?->name ?? 'former staff member' }}</small></td>
    <td>{{ $r->category }}</td>
    <td>{{ $r->owner?->name ?? 'Not assigned' }}</td>
    <td>{{ $r->branch?->name ?? 'Whole organisation' }}</td>
    <td style="white-space:nowrap">{{ $r->due_date->format('d M Y') }}</td>
    <td>{{ OperationsRecord::PRIORITIES[$r->priority] ?? $r->priority }}</td>
    <td>@include('admin.operations.records._status', ['label' => $r->statusLabel()])</td>
</tr>
@empty
<tr><td colspan="7"><div class="admin-empty">No records match.</div></td></tr>
@endforelse
</tbody></table></div>
<div class="admin-pagination">{{ $records->links() }}</div>
</div>
@include('admin.operations.records._new')
@endsection
