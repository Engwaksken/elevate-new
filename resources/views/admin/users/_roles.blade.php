{{-- Role picker grouped by area. Expects $roleGroups, $selectedRoles (ids), $prefix. Staff and partner roles show according to the user type. --}}
@php($selectedRoles = array_map('intval', $selectedRoles))
<div class="form-group full" data-role-picker>
    <label>Roles <span class="admin-cell-hint" style="display:inline" data-role-count>({{ count($selectedRoles) }} selected)</span></label>
    <small class="form-hint" style="margin-top:0" data-role-help-staff>Pick the role for the person's job. Most staff need one; a department can add more automatically.</small>
    <small class="form-hint" style="margin-top:0" data-role-help-partner hidden>Participant and partner accounts use these roles only.</small>
    @foreach($roleGroups as $groupLabel => $group)
        @php($open = $group['roles']->contains(fn ($role) => in_array((int) $role->id, $selectedRoles, true)))
        <details data-role-audience="{{ $group['audience'] }}" @if($open || $groupLabel === \App\Support\RoleGroups::PARTNER_GROUP) open @endif style="border:1px solid var(--ad-border,#e5e7eb);border-radius:8px;padding:6px 10px;margin-top:8px">
            <summary style="cursor:pointer;font-weight:600">{{ $groupLabel }} <span class="admin-cell-hint" style="display:inline">· {{ $group['roles']->count() }}</span></summary>
            <div class="permission-check-grid" style="margin-top:8px">
                @foreach($group['roles'] as $role)
                    @php($hint = \App\Support\RoleGroups::hint($role))
                    <label class="permission-check" for="{{ $prefix }}-role-{{ $role->id }}" @if($hint) title="{{ $hint }}" @endif>
                        <input id="{{ $prefix }}-role-{{ $role->id }}" type="checkbox" name="roles[]" value="{{ $role->id }}" @checked(in_array((int) $role->id, $selectedRoles, true))>
                        <span>{{ $role->name }}@if($hint)<small class="admin-cell-hint">{{ $hint }}</small>@endif</span>
                    </label>
                @endforeach
            </div>
        </details>
    @endforeach
</div>
