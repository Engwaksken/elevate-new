<div class="admin-table-wrap">
<table class="admin-table">
    <thead><tr>
        @if($canManageEmployees && ($selectable ?? false))<th><input type="checkbox" data-employee-select-all aria-label="Select all employees"></th>@endif
        <th>No.</th><th>Employee</th><th>Department / position</th><th>Gender</th>@if($canManageEmployees)<th>Date of birth</th>@endif<th>Employee no.</th><th>Status</th><th>HR file</th><th>Actions</th>
    </tr></thead>
    <tbody>
    @forelse($members as $employee)
        @php($hrRow = $compliance[$employee->user_id] ?? null)
        @php($outstanding = $hrRow ? $hrRow['documents'] + $hrRow['policies'] : 0)
        @php($name = data_get($employee, 'user.name', 'Employee'))
        <tr>
            @if($canManageEmployees && ($selectable ?? false))<td><input type="checkbox" data-row-select value="{{ $employee->id }}" aria-label="Select {{ $name }}"></td>@endif
            <td>{{ ($members instanceof \Illuminate\Contracts\Pagination\Paginator ? $members->firstItem() : 1) + $loop->index }}</td>
            <td><a href="{{ route('admin.hr.employees.show', $employee) }}"><strong>{{ $name }}</strong></a><small class="admin-cell-hint">{{ data_get($employee, 'user.email') }}</small></td>
            <td>{{ $departmentNames[$employee->department_id] ?? 'No department' }}<small class="admin-cell-hint">{{ $positionNames[$employee->position_id] ?? 'No position' }}</small></td>
            <td>{{ \App\Support\PersonalDetails::genderLabel($employee->user?->profile) }}@if($canManageEmployees && $employee->user?->profile?->is_pwd)<small class="admin-cell-hint" title="{{ \App\Support\PersonalDetails::impairmentsLabel($employee->user->profile) ?: 'Type of impairment not recorded' }}">PWD</small>@endif</td>
            @if($canManageEmployees)<td style="white-space:nowrap">{{ \App\Support\PersonalDetails::birthDateLabel($employee->user?->profile) }}</td>@endif
            <td>{{ $employee->employee_number }}@if($employee->user && ! $employee->user->isStaff())<small class="admin-cell-hint">Not a staff account</small>@endif<small class="admin-cell-hint">{{ $employee->employment_type ?: '—' }}</small></td>
            <td><span class="status-chip {{ $employee->status }}">{{ ucfirst(str_replace('_', ' ', $employee->status)) }}</span></td>
            <td>@if($hrRow)<span class="status-chip {{ $outstanding ? 'on_hold' : 'active' }}">{{ $outstanding ? $outstanding.' outstanding' : 'Complete' }}</span>@else<span class="status-chip">Not assessed</span>@endif</td>
            <td class="table-actions"><div class="action-group">
                <a class="btn btn-outline btn-sm" href="{{ route('admin.hr.employees.show', $employee) }}">Open file</a>
                @if($canManageEmployees)
                    <button type="button" class="btn-icon" data-modal-open="editEmployee{{ $employee->id }}" aria-label="Edit {{ $name }}" title="Edit"><i class="fas fa-pen" aria-hidden="true"></i></button>
                    <button type="button" class="btn-icon danger" data-modal-open="deleteEmployee{{ $employee->id }}" aria-label="Delete {{ $name }}" title="Delete"><i class="fas fa-trash" aria-hidden="true"></i></button>
                @endif
                @if($canManageHr)<button type="button" class="btn btn-outline btn-sm" data-modal-open="contract{{ $employee->id }}">Contract</button>
                    @if($outstanding)<form method="POST" action="{{ route('admin.hr.compliance.remind') }}">@csrf<input type="hidden" name="scope" value="all"><input type="hidden" name="user_ids[]" value="{{ $employee->user_id }}"><button class="btn btn-outline btn-sm">Remind</button></form>@endif
                @endif
            </div></td>
        </tr>
    @empty
        <tr><td colspan="10"><div class="admin-empty">No employees in this section.</div></td></tr>
    @endforelse
    </tbody>
</table>
</div>
