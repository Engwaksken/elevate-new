@php
    $useOld = old('_modal') === $id;
    $value = fn (string $field) => $useOld ? old($field) : $department->{$field};
    $isActive = $useOld ? (bool) old('is_active') : ($department->exists ? $department->is_active : true);
    $selectedRoles = $useOld ? array_map('intval', (array) old('role_ids', [])) : ($department->exists ? $department->roles->modelKeys() : []);
    $selectedPermissions = $useOld ? array_map('intval', (array) old('permission_ids', [])) : ($department->exists ? $department->permissions->modelKeys() : []);
    $selectedBranches = $useOld ? array_map('intval', (array) old('branch_ids', [])) : ($department->exists ? $department->branches->modelKeys() : []);
@endphp
<div class="eh-modal" id="{{ $id }}" aria-hidden="true" role="dialog" aria-modal="true" aria-labelledby="{{ $id }}-title" @if($useOld && $errors->any()) data-modal-autoopen @endif><div class="eh-modal-dialog {{ $canManageAccess ? 'eh-modal-lg' : '' }}">
<div class="eh-modal-header"><div><h2 id="{{ $id }}-title">{{ $title }}</h2><p>Departments appear in employee and purchase request forms while active.</p></div><button type="button" class="eh-modal-close" data-modal-close aria-label="Close"><i class="fas fa-xmark"></i></button></div>
<form method="POST" action="{{ $action }}">@csrf @if($method === 'PUT') @method('PUT') @endif
<input type="hidden" name="_modal" value="{{ $id }}">
<div class="eh-modal-body">
@if($useOld && $errors->any())<div class="icm-notice" role="alert"><span><i class="fas fa-triangle-exclamation"></i> {{ $errors->first() }}</span></div>@endif
<div class="modal-grid">
    <div class="form-group full"><label for="{{ $id }}-name">Name *</label><input id="{{ $id }}-name" name="name" value="{{ $value('name') }}" maxlength="190" placeholder="e.g. Programmes" required>
        @if($department->exists)<small class="form-hint">Renaming also updates purchase requests that use the old name.</small>@endif</div>
    <div class="form-group"><label for="{{ $id }}-code">Code</label><input id="{{ $id }}-code" name="code" value="{{ $value('code') }}" maxlength="50" placeholder="e.g. PROG"><small class="form-hint">Optional short unique code.</small></div>
    <div class="form-group"><label for="{{ $id }}-head">Head of department</label><select id="{{ $id }}-head" name="head_user_id"><option value="">None</option>@foreach($staff as $u)<option value="{{ $u->id }}" @selected((int) $value('head_user_id') === $u->id)>{{ $u->name }}</option>@endforeach</select></div>
    <div class="form-group full"><label for="{{ $id }}-branches">Branches</label><select id="{{ $id }}-branches" name="branch_ids[]" multiple size="4">@foreach($branches as $branch)<option value="{{ $branch->id }}" @selected(in_array($branch->id, $selectedBranches, true))>{{ $branch->name }}</option>@endforeach</select><small class="form-hint">Select all branches this department serves. Use Ctrl (Windows) or Command (Mac) to select multiple.</small></div>
    <div class="form-group full"><label class="modal-check"><input type="checkbox" name="is_active" value="1" @checked($isActive)><span>Active - show in forms</span></label><small class="form-hint">Inactive departments stay on existing records but can't be chosen for new ones, and stop giving their roles and permissions.</small></div>
    @if($canManageAccess)
    <input type="hidden" name="sync_access" value="1">
    <div class="form-group full">
        <label>Roles for staff in this department</label>
        <small class="form-hint" style="margin-top:0">Everyone placed in this department gets these roles automatically, on top of the roles on their own account. Removing someone from the department removes them again.</small>
        <div class="permission-check-grid" style="max-height:220px;overflow:auto">
            @foreach($assignableRoles as $role)
            <label class="permission-check" for="{{ $id }}-role-{{ $role->id }}" title="{{ $role->permissions->pluck('name')->implode(', ') ?: 'No permissions yet' }}">
                <input id="{{ $id }}-role-{{ $role->id }}" type="checkbox" name="role_ids[]" value="{{ $role->id }}" @checked(in_array($role->id, $selectedRoles, true))>
                <span>{{ $role->name }} <small class="admin-cell-hint" style="display:inline">({{ $role->permissions->count() }})</small></span>
            </label>
            @endforeach
        </div>
    </div>
    <div class="form-group full">
        <details @if($selectedPermissions) open @endif>
            <summary style="cursor:pointer;font-weight:600">Extra permissions <span class="admin-cell-hint" style="display:inline">(optional - {{ count($selectedPermissions) }} selected)</span></summary>
            <small class="form-hint">Only for access none of the roles above gives. Prefer roles: they are easier to review.</small>
            <div style="max-height:260px;overflow:auto;margin-top:8px">
            @foreach($assignablePermissions as $module => $modulePermissions)
                <strong style="display:block;margin:8px 0 4px;text-transform:capitalize">{{ str_replace('_', ' ', $module) }}</strong>
                <div class="permission-check-grid">
                @foreach($modulePermissions as $permission)
                    <label class="permission-check" for="{{ $id }}-perm-{{ $permission->id }}">
                        <input id="{{ $id }}-perm-{{ $permission->id }}" type="checkbox" name="permission_ids[]" value="{{ $permission->id }}" @checked(in_array($permission->id, $selectedPermissions, true))>
                        <span>{{ $permission->name }}</span>
                    </label>
                @endforeach
                </div>
            @endforeach
            </div>
        </details>
    </div>
    @endif
</div></div>
<div class="eh-modal-footer"><button type="button" class="btn btn-outline" data-modal-close>Cancel</button><button class="btn btn-primary">{{ $method === 'POST' ? 'Add Department' : 'Save Changes' }}</button></div>
</form></div></div>
