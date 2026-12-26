@extends('layouts.admin')
@section('title','Employees | ElevateHer360 Administration')
@section('content')
@php $canManageEmployees = \App\Support\EmployeeDirectoryAccess::canManage(auth()->user()); @endphp
<div class="admin-page-header"><div><span class="admin-eyebrow">Human Resources</span><h1>Employee Directory</h1><p>Every staff account is an employee here, with an automatic employee number. Open a record for contracts, HR documents and policy acknowledgements.</p></div><div class="admin-page-actions"><x-export-buttons />@if($canManageEmployees && $users->isNotEmpty())<button type="button" class="btn btn-primary" data-modal-open="createEmployeeModal"><i class="fas fa-plus"></i> New Employee</button>@endif</div></div>
@include('admin.hr.partials.nav')

@if($canManageEmployees && $missingStaff > 0)
<div class="alert alert-warning" role="status" style="display:flex;justify-content:space-between;align-items:center;gap:12px;flex-wrap:wrap">
    <span><i class="fas fa-user-plus" aria-hidden="true"></i> {{ $missingStaff }} staff {{ $missingStaff === 1 ? 'account has' : 'accounts have' }} no employee record yet.</span>
    <form method="POST" action="{{ route('admin.hr.employees.sync-staff') }}">@csrf<button class="btn btn-primary btn-sm">Add {{ $missingStaff === 1 ? 'them' : 'all '.$missingStaff }} with automatic numbers</button></form>
</div>
@endif

<div class="admin-stats-grid compact">
@foreach([['total','Total Employees','fa-users'],['active','Active','fa-circle-check'],['probation','Probation','fa-hourglass-half'],['on_leave','On Leave','fa-plane-departure'],['female','Female','fa-person-dress'],['male','Male','fa-person'],['no_gender','Gender not recorded','fa-circle-question'],['pwd','PWD','fa-universal-access']] as [$key,$label,$icon])
@continue(! isset($stats[$key]))
<div class="admin-stat"><span class="admin-stat-icon"><i class="fas {{ $icon }}"></i></span><div><small>{{ $label }}</small><strong>{{ number_format($stats[$key] ?? 0) }}</strong></div></div>
@endforeach
</div>

<div class="admin-panel">
<form method="GET" class="admin-toolbar" data-auto-filter>
<div class="search-box"><i class="fas fa-magnifying-glass"></i><input name="search" value="{{ request('search') }}" placeholder="Search name, email, number, department, position or location..."></div>
<select name="department" aria-label="Department"><option value="">All departments</option>@foreach($departments as $d)<option value="{{ $d->id }}" @selected((int) request('department') === $d->id)>{{ $d->name }}</option>@endforeach</select>
<select name="people" aria-label="Who to show"><option value="">Staff only</option><option value="all" @selected($showAll)>All records</option></select>
<select name="status" aria-label="Status"><option value="">All statuses</option>@foreach(['active','probation','on_leave','suspended','exiting','exited'] as $s)<option value="{{ $s }}" @selected(request('status')===$s)>{{ ucfirst(str_replace('_',' ',$s)) }}</option>@endforeach</select>
<select name="gender" aria-label="Gender"><option value="">All genders</option>@foreach(\App\Support\PersonalDetails::GENDERS as $value => $label)<option value="{{ $value }}" @selected(request('gender')===$value)>{{ $label }}</option>@endforeach<option value="none" @selected(request('gender')==='none')>Not recorded</option></select>
@if($canManageEmployees)<select name="pwd" aria-label="Person with disability"><option value="">PWD: all</option><option value="yes" @selected(request('pwd')==='yes')>PWD only</option><option value="no" @selected(request('pwd')==='no')>Not PWD</option></select>@endif
<select name="per_page">@foreach([10,25,50,100] as $n)<option value="{{ $n }}" @selected((int)request('per_page',25)===$n)>{{ $n }}/page</option>@endforeach</select>
<button class="btn btn-primary btn-sm">Apply</button><a href="{{ route('admin.hr.employees.index') }}" class="btn btn-outline btn-sm">Reset</a>
</form>

@php
$bulkRoute = route('admin.hr.employees.bulk-destroy');
$bulkTableId = 'employeesGrid';
$canManageHr = auth()->user()->hasPermission('hr.manage');
$tableData = ['compliance' => $compliance, 'positionNames' => $positionNames, 'canManageHr' => $canManageHr, 'canManageEmployees' => $canManageEmployees];
$groups = $employees->getCollection()->toBase()->groupBy(fn ($e) => $departmentNames[$e->department_id] ?? 'No department')->sortKeys();
if ($groups->has('No department')) { $groups = $groups->except('No department')->put('No department', $groups['No department']); }
@endphp
@include('partials.admin-bulk-bar', ['bulkRoute' => $bulkRoute, 'bulkTableId' => $bulkTableId])

<div class="admin-panel" data-employee-tabs>
<div class="admin-tab-nav" role="tablist" aria-label="Employees by department">
    <button type="button" class="admin-tab-button active" role="tab" id="employees-tab-all" aria-controls="employees-pane-all" aria-selected="true" tabindex="0" data-employee-tab="all">All employees <span class="ag-count">{{ $employees->total() }}</span></button>
    @foreach($groups as $groupName => $members)
        @php $tabId = 'department-'.$loop->index; @endphp
        <button type="button" class="admin-tab-button" role="tab" id="employees-tab-{{ $tabId }}" aria-controls="employees-pane-{{ $tabId }}" aria-selected="false" tabindex="-1" data-employee-tab="{{ $tabId }}">{{ $groupName }} <span class="ag-count">{{ $members->count() }}</span></button>
    @endforeach
</div>
<div id="{{ $bulkTableId }}" data-employee-tables>
    <div class="admin-tab-pane active" role="tabpanel" id="employees-pane-all" aria-labelledby="employees-tab-all" tabindex="0" data-employee-pane="all">
        @include('admin.hr.employees.partials.table', ['members' => $employees, 'selectable' => true] + $tableData)
    </div>
    @foreach($groups as $groupName => $members)
        @php $tabId = 'department-'.$loop->index; @endphp
        <div class="admin-tab-pane" role="tabpanel" id="employees-pane-{{ $tabId }}" aria-labelledby="employees-tab-{{ $tabId }}" tabindex="0" data-employee-pane="{{ $tabId }}" hidden>
            <h2 style="font-size:1rem">{{ $groupName }}</h2>
            @include('admin.hr.employees.partials.table', ['members' => $members, 'selectable' => false] + $tableData)
        </div>
    @endforeach
</div>
<div class="admin-pagination">{{ $employees->links() }}</div>
</div>
<script>
document.addEventListener('DOMContentLoaded', function () {
    const root = document.querySelector('[data-employee-tabs]');
    if (!root) return;
    const tabs = [...root.querySelectorAll('[data-employee-tab]')];
    const panels = [...root.querySelectorAll('[data-employee-pane]')];
    const boxes = [...root.querySelectorAll('[data-row-select]')];
    const selectAll = root.querySelector('[data-employee-select-all]');
    const bulkBar = document.getElementById('{{ $bulkTableId }}-bar');
    function syncBulk() {
        const selected = root.querySelectorAll('[data-row-select]:checked').length;
        if (bulkBar) { bulkBar.classList.toggle('is-visible', selected > 0); const count = bulkBar.querySelector('[data-selected-count]'); if (count) count.textContent = selected; }
    }
    boxes.forEach(box => box.addEventListener('change', syncBulk));
    if (selectAll) selectAll.addEventListener('change', () => { boxes.forEach(box => { box.checked = selectAll.checked; }); syncBulk(); });
    function activate(name, focus) {
        tabs.forEach(tab => {
            const selected = tab.dataset.employeeTab === name;
            tab.classList.toggle('active', selected);
            tab.setAttribute('aria-selected', selected ? 'true' : 'false');
            tab.tabIndex = selected ? 0 : -1;
            if (selected && focus) tab.focus();
        });
        panels.forEach(panel => { const selected = panel.dataset.employeePane === name; panel.hidden = !selected; panel.classList.toggle('active', selected); });
    }
    tabs.forEach((tab, index) => {
        tab.addEventListener('click', () => activate(tab.dataset.employeeTab, false));
        tab.addEventListener('keydown', event => {
            if (!['ArrowLeft', 'ArrowRight', 'Home', 'End'].includes(event.key)) return;
            event.preventDefault();
            const next = event.key === 'Home' ? 0 : event.key === 'End' ? tabs.length - 1 : (index + (event.key === 'ArrowRight' ? 1 : tabs.length - 1)) % tabs.length;
            activate(tabs[next].dataset.employeeTab, true);
        });
    });
    syncBulk();
});
</script>

@if($canManageEmployees)
<div class="eh-modal" id="createEmployeeModal" aria-hidden="true" @if($errors->any() && old('_employee_form') === 'create') data-modal-autoopen @endif><div class="eh-modal-dialog eh-modal-lg">
<div class="eh-modal-header"><div><h2>New Employee</h2><p>Staff accounts usually get a record automatically. Use this for a staff account that does not have one yet.</p></div><button type="button" class="eh-modal-close" data-modal-close><i class="fas fa-xmark"></i></button></div>
<form method="POST" action="{{ route('admin.hr.employees.store') }}">@csrf<input type="hidden" name="_employee_form" value="create">
@php
$employeeFormTabs = [
    'employee' => ['label' => 'Employee', 'icon' => 'fa-id-badge', 'fields' => ['user_id', 'employee_number', 'status']],
    'personal' => ['label' => 'Personal', 'icon' => 'fa-person', 'fields' => ['date_of_birth', ...\App\Support\PersonalDetails::FIELDS]],
    'placement' => ['label' => 'Placement', 'icon' => 'fa-sitemap', 'fields' => ['department_id', 'employment_type', 'position_id', 'new_position_title', 'supervisor_user_id', 'work_location']],
    'dates' => ['label' => 'Dates', 'icon' => 'fa-calendar-days', 'fields' => ['start_date', 'probation_end_date']],
];
@endphp
<div class="eh-modal-body">
<x-form-tabs id="employee-create" label="Employee details" :tabs="$employeeFormTabs">
<x-form-tab name="employee"><div class="modal-grid">
<div class="form-group"><label for="employee-user">Staff User *</label><select id="employee-user" name="user_id" required><option value="">Select staff user</option>@foreach($users as $u)<option value="{{ $u->id }}" @selected((int) old('user_id') === $u->id)>{{ $u->name }} - {{ $u->email }}</option>@endforeach</select><small class="form-hint">Only staff accounts without an employee record are listed.</small></div>
<div class="form-group"><label for="employee-number">Employee Number</label><input id="employee-number" name="employee_number" value="{{ old('employee_number') }}" maxlength="50" placeholder="{{ $nextNumber }}"><small class="form-hint">Leave blank to use the next number ({{ $nextNumber }}).</small></div>
<div class="form-group"><label>Status *</label><select name="status">@foreach(['active','probation','on_leave','suspended'] as $s)<option value="{{ $s }}">{{ ucfirst(str_replace('_',' ',$s)) }}</option>@endforeach</select></div>
</div></x-form-tab>
<x-form-tab name="personal"><div class="modal-grid">
<div class="form-group"><label for="create-employee-dob">Date of birth</label><input id="create-employee-dob" type="date" name="date_of_birth" max="{{ now()->subDay()->format('Y-m-d') }}" value="{{ old('_employee_form') === 'create' ? old('date_of_birth') : '' }}"></div>
@include('partials.personal-details-fields', ['profile' => null, 'id' => 'create-employee', 'useOld' => old('_employee_form') === 'create'])
</div></x-form-tab>
<x-form-tab name="placement"><div class="modal-grid">
<div class="form-group"><label for="employee-department">Department</label><select id="employee-department" name="department_id"><option value="">None</option>@foreach($departments as $x)<option value="{{ $x->id }}" @selected((int) old('department_id') === $x->id)>{{ $x->name }}</option>@endforeach</select>@if(\App\Support\MasterListAccess::canManageDepartments(auth()->user()))<small class="form-hint">@if($departments->isEmpty())No departments yet. @endif<a href="{{ route('admin.departments.index') }}">Manage departments</a></small>@endif</div>
@include('admin.hr.partials.employment-fields', ['employee' => null, 'positions' => $positions, 'id' => 'employee-create'])
<div class="form-group"><label>Supervisor</label><select name="supervisor_user_id"><option value="">None</option>@foreach($supervisors as $u)<option value="{{ $u->id }}">{{ $u->name }}</option>@endforeach</select></div>
@include('admin.hr.partials.work-location', ['value' => old('work_location') === \App\Support\HrOptions::OTHER ? old('work_location_other') : old('work_location'), 'id' => 'employee-work-location'])
</div></x-form-tab>
<x-form-tab name="dates"><div class="modal-grid">
<div class="form-group"><label>Start Date</label><input type="date" name="start_date"></div>
<div class="form-group"><label>Probation End Date</label><input type="date" name="probation_end_date"></div>
</div></x-form-tab>
</x-form-tabs>
</div>
<div class="eh-modal-footer"><button type="button" class="btn btn-outline" data-modal-close>Cancel</button><button class="btn btn-primary">Create Employee</button></div>
</form></div></div>

@foreach($employees as $employee)
@include('admin.hr.employees.partials.edit-modal')
@include('admin.hr.employees.partials.delete-modal')
@endforeach
@endif

@if($canManageHr)
@foreach($employees as $employee)
<div class="eh-modal" id="contract{{ $employee->id }}" aria-hidden="true"><div class="eh-modal-dialog">
<div class="eh-modal-header"><div><h2>Add Contract</h2><p>{{ data_get($employee,'user.name','Employee') }}</p></div><button type="button" class="eh-modal-close" data-modal-close><i class="fas fa-xmark"></i></button></div>
<form method="POST" action="{{ route('admin.hr.contracts.store',$employee) }}" enctype="multipart/form-data">@csrf
<div class="eh-modal-body"><div class="modal-grid">
<div class="form-group"><label for="contract-type-{{ $employee->id }}">Contract Type</label><select id="contract-type-{{ $employee->id }}" name="contract_type"><option value="">Select type</option>@foreach(\App\Support\HrOptions::CONTRACT_TYPES as $type)<option value="{{ $type }}">{{ $type }}</option>@endforeach</select></div>
<div class="form-group"><label>Status *</label><select name="status">@foreach(['draft','active','expired','terminated'] as $s)<option value="{{ $s }}">{{ ucfirst($s) }}</option>@endforeach</select></div>
<div class="form-group"><label>Start Date *</label><input type="date" name="start_date" required></div>
<div class="form-group"><label>End Date</label><input type="date" name="end_date"></div>
<div class="form-group"><label>Gross Salary</label><input type="number" step=".01" min="0" name="gross_salary"></div>
<div class="form-group"><label for="contract-currency-{{ $employee->id }}">Currency</label><select id="contract-currency-{{ $employee->id }}" name="currency">@foreach(\App\Support\HrOptions::CURRENCIES as $currency)<option value="{{ $currency }}" @selected($currency === 'UGX')>{{ $currency }}</option>@endforeach</select></div>
<div class="form-group full"><label>Contract file (PDF, DOC, DOCX or image, up to 10 MB)</label><input type="file" name="document" accept=".pdf,.doc,.docx,.jpg,.jpeg,.png"><small class="form-hint">Attach the signed contract document for record-keeping.</small></div>
</div></div><div class="eh-modal-footer"><button type="button" class="btn btn-outline" data-modal-close>Cancel</button><button class="btn btn-primary">Add Contract</button></div>
</form></div></div>
@endforeach
@endif
@endsection
