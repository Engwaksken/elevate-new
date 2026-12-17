@extends('layouts.admin')
@section('title','Staff KPIs | ElevateHer360')
@section('content')
<div class="admin-page-header">
<div>
    <span class="admin-eyebrow">People &amp; Performance</span>
    <h1>Staff KPIs</h1>
    <p>Set and change KPIs for staff. Supervisors see their team; HR and administrators see all staff.</p>
</div>
<div class="admin-page-actions"><a href="{{ route('staff.kpis.index') }}" class="btn btn-outline"><i class="fas fa-bullseye"></i> My KPIs</a></div>
</div>

<div class="admin-panel">
    <form method="GET" class="admin-toolbar">
        <div class="search-box"><i class="fas fa-magnifying-glass" aria-hidden="true"></i><input name="search" value="{{ $search }}" placeholder="Search name, email or employee number..." aria-label="Search staff"></div>
        <button class="btn btn-primary btn-sm">Apply</button><a href="{{ route('staff.kpis.staff.index') }}" class="btn btn-outline btn-sm">Reset</a>
    </form>
    <div class="admin-table-wrap">
        <table class="admin-table">
            <thead><tr><th>Staff member</th><th>Supervisor</th><th>KPIs</th><th>Total weight</th><th>Action</th></tr></thead>
            <tbody>
            @forelse($employees as $employee)
                @php
                    $approved = $employee->planKpis->where('status', 'approved')->count();
                    $waiting = $employee->planKpis->where('status', 'submitted')->count();
                @endphp
                <tr>
                    <td><strong>{{ $employee->user?->name }}</strong><small class="admin-cell-hint">{{ $employee->position?->title ?? $employee->employee_number }}</small></td>
                    <td>{{ $employee->supervisor?->name ?? 'Not set' }}</td>
                    <td>@if($employee->planKpis->isEmpty())<span class="st-muted">None yet</span>@else{{ $employee->planKpis->count() }} <small class="admin-cell-hint">{{ $approved }} approved{{ $waiting ? ', '.$waiting.' awaiting approval' : '' }}</small>@endif</td>
                    <td>{{ (float) $employee->planKpis->sum('weight') }}%</td>
                    <td><a class="btn btn-outline btn-sm" href="{{ route('staff.kpis.staff.show', $employee) }}"><i class="fas fa-bullseye" aria-hidden="true"></i> Set KPIs<span class="sr-only"> for {{ $employee->user?->name }}</span></a></td>
                </tr>
            @empty
                <tr><td colspan="5"><div class="admin-empty">No staff found.</div></td></tr>
            @endforelse
            </tbody>
        </table>
    </div>
    @if($employees->hasPages())<div class="admin-pagination">{{ $employees->links() }}</div>@endif
</div>
@endsection
