{{-- Confirm removing an employee record. Expects $employee. --}}
@php($modalId = 'deleteEmployee'.$employee->id)
<div class="eh-modal" id="{{ $modalId }}" aria-hidden="true" role="dialog" aria-modal="true" aria-labelledby="{{ $modalId }}-title"><div class="eh-modal-dialog eh-modal-sm">
    <div class="eh-modal-header"><div><h2 id="{{ $modalId }}-title">Remove employee?</h2><p>{{ data_get($employee, 'user.name', 'Employee') }} · {{ $employee->employee_number }}</p></div><button type="button" class="eh-modal-close" data-modal-close aria-label="Close"><i class="fas fa-xmark" aria-hidden="true"></i></button></div>
    <div class="eh-modal-body">
        <p>This permanently deletes the employee record with its <strong>contracts, leave, appraisals and KPIs</strong>. The user account is kept and can still sign in.</p>
        <p class="form-hint" style="margin-bottom:0">If the person has left, set their status to <em>Exited</em> instead to keep their history.</p>
    </div>
    <div class="eh-modal-footer"><button type="button" class="btn btn-outline" data-modal-close>Cancel</button><form method="POST" action="{{ route('admin.hr.employees.destroy', $employee) }}">@csrf @method('DELETE')<button class="btn btn-danger">Delete record</button></form></div>
</div></div>
