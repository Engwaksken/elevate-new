{{-- Edit an employee record. Expects $employee, $departments, $positions, $supervisors. --}}
@php
    $modalId = 'editEmployee'.$employee->id;
    $employeeFormTabs = [
        'job' => ['label' => 'Job', 'icon' => 'fa-id-badge', 'fields' => ['employee_number', 'status', 'department_id', 'position_id', 'new_position_title', 'supervisor_user_id', 'employment_type']],
        'personal' => ['label' => 'Personal', 'icon' => 'fa-person', 'fields' => ['date_of_birth', ...\App\Support\PersonalDetails::FIELDS]],
        'terms' => ['label' => 'Dates & Location', 'icon' => 'fa-calendar-days', 'fields' => ['work_location', 'work_location_other', 'start_date', 'probation_end_date']],
        'emergency' => ['label' => 'Emergency Contact', 'icon' => 'fa-phone', 'fields' => ['emergency_contact_name', 'emergency_contact_phone']],
    ];
@endphp
<div class="eh-modal" id="{{ $modalId }}" aria-hidden="true" role="dialog" aria-modal="true" aria-labelledby="{{ $modalId }}-title" @if($errors->any() && old('_employee_form') === (string) $employee->id) data-modal-autoopen @endif><div class="eh-modal-dialog eh-modal-lg">
    <div class="eh-modal-header"><div><h2 id="{{ $modalId }}-title">Edit employee</h2><p>{{ data_get($employee, 'user.name', 'Employee') }}</p></div><button type="button" class="eh-modal-close" data-modal-close aria-label="Close"><i class="fas fa-xmark" aria-hidden="true"></i></button></div>
    <form method="POST" action="{{ route('admin.hr.employees.update', $employee) }}">@csrf @method('PUT')
        <input type="hidden" name="_employee_form" value="{{ $employee->id }}">
        <input type="hidden" name="user_id" value="{{ $employee->user_id }}">
        <div class="eh-modal-body">
        @if($errors->any() && old('_employee_form') === (string) $employee->id)<div class="alert alert-danger" role="alert">{{ $errors->first() }}</div>@endif
        <x-form-tabs id="{{ $modalId }}-tabs" label="Employee details" :tabs="$employeeFormTabs">
        <x-form-tab name="job"><div class="modal-grid">
            <div class="form-group"><label for="{{ $modalId }}-number">Employee number *</label><input id="{{ $modalId }}-number" name="employee_number" value="{{ $employee->employee_number }}" maxlength="50" required></div>
            <div class="form-group"><label for="{{ $modalId }}-status">Status *</label><select id="{{ $modalId }}-status" name="status">@foreach(['active','probation','on_leave','suspended','exiting','exited'] as $s)<option value="{{ $s }}" @selected($employee->status === $s)>{{ ucfirst(str_replace('_',' ',$s)) }}</option>@endforeach</select></div>
            <div class="form-group"><label for="{{ $modalId }}-department">Department</label><select id="{{ $modalId }}-department" name="department_id"><option value="">None</option>@foreach($departments as $d)<option value="{{ $d->id }}" @selected($employee->department_id === $d->id)>{{ $d->name }}</option>@endforeach</select><small class="form-hint">The person also gets the roles and permissions set on their department.</small></div>
            <div class="form-group"><label for="{{ $modalId }}-supervisor">Supervisor</label><select id="{{ $modalId }}-supervisor" name="supervisor_user_id"><option value="">None</option>@foreach($supervisors as $u)@continue($u->id === $employee->user_id)<option value="{{ $u->id }}" @selected($employee->supervisor_user_id === $u->id)>{{ $u->name }}</option>@endforeach</select></div>
            @include('admin.hr.partials.employment-fields', ['employee' => $employee, 'positions' => $positions, 'id' => $modalId])
        </div></x-form-tab>
        <x-form-tab name="personal"><div class="modal-grid">
            <div class="form-group"><label for="{{ $modalId }}-dob">Date of birth</label><input id="{{ $modalId }}-dob" type="date" name="date_of_birth" max="{{ now()->subDay()->format('Y-m-d') }}" value="{{ old('_employee_form') === (string) $employee->id ? old('date_of_birth') : $employee->user?->profile?->date_of_birth?->format('Y-m-d') }}"></div>
            @include('partials.personal-details-fields', ['profile' => $employee->user?->profile, 'id' => $modalId, 'useOld' => old('_employee_form') === (string) $employee->id])
        </div></x-form-tab>
        <x-form-tab name="terms"><div class="modal-grid">
            @include('admin.hr.partials.work-location', ['value' => $employee->work_location, 'id' => $modalId.'-work-location'])
            <div class="form-group"><label for="{{ $modalId }}-start">Start date</label><input id="{{ $modalId }}-start" type="date" name="start_date" value="{{ optional($employee->start_date)->format('Y-m-d') }}"></div>
            <div class="form-group"><label for="{{ $modalId }}-probation">Probation end date</label><input id="{{ $modalId }}-probation" type="date" name="probation_end_date" value="{{ optional($employee->probation_end_date)->format('Y-m-d') }}"></div>
        </div></x-form-tab>
        <x-form-tab name="emergency"><div class="modal-grid">
            <div class="form-group"><label for="{{ $modalId }}-ec-name">Emergency contact name</label><input id="{{ $modalId }}-ec-name" name="emergency_contact_name" value="{{ $employee->emergency_contact_name }}"></div>
            <div class="form-group"><label for="{{ $modalId }}-ec-phone">Emergency contact phone</label><input id="{{ $modalId }}-ec-phone" name="emergency_contact_phone" value="{{ $employee->emergency_contact_phone }}"></div>
        </div></x-form-tab>
        </x-form-tabs>
        </div>
        <div class="eh-modal-footer"><button type="button" class="btn btn-outline" data-modal-close>Cancel</button><button class="btn btn-primary">Save</button></div>
    </form>
</div></div>
