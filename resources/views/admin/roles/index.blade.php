@extends('layouts.admin')
@section('title','Roles & Permissions | ElevateHer360 Administration')
@section('content')

<div class="admin-page-header">
<div>
    <span class="admin-eyebrow">People & Access</span>
    <h1>Roles & Permissions</h1>
    <p>Manage access roles and the permissions available to assign to them.</p>
</div>
<div class="admin-page-actions"><x-export-buttons />@if(auth()->user()?->hasPermission('permissions.manage'))<button type="button" class="btn btn-outline" data-modal-open="createPermission"><i class="fas fa-key"></i> Add Permission</button>@endif<button type="button" class="btn btn-primary" data-modal-open="createRole"><i class="fas fa-plus"></i> Add Role</button></div>
</div>
@include('admin.shared.feedback')

<div class="admin-stats-grid compact">
@foreach([
['roles','Total Roles','fa-user-shield'],
['system_roles','System Roles','fa-lock'],
['custom_roles','Custom Roles','fa-user-gear'],
['permissions','Permissions','fa-key']
] as [$key,$label,$icon])
<div class="admin-stat">
    <span class="admin-stat-icon"><i class="fas {{ $icon }}"></i></span>
    <div><small>{{ $label }}</small><strong>{{ number_format($stats[$key] ?? 0) }}</strong></div>
</div>
@endforeach
</div>

<div class="admin-panel">
<form method="GET" class="admin-toolbar" data-auto-filter>
    <div class="search-box">
        <i class="fas fa-magnifying-glass"></i>
        <input name="search" value="{{ request('search') }}" placeholder="Search roles or permissions..." aria-label="Search roles or permissions">
    </div>

    <select name="per_page">
        @foreach([10,20,25,50,100] as $n)
        <option value="{{ $n }}" @selected((int)request('per_page',20)===$n)>{{ $n }}/page</option>
        @endforeach
    </select>

    <button class="btn btn-primary btn-sm">Apply</button>
    <a href="{{ route('admin.roles.index') }}" class="btn btn-outline btn-sm">Reset</a>
</form>

<div class="rp-table-tools">
    <span class="admin-cell-hint">Open a role to see its permissions by module.</span>
    <div><button type="button" class="btn btn-outline btn-sm" data-rr-expand-all><i class="fas fa-angles-down"></i> Expand all</button> <button type="button" class="btn btn-outline btn-sm" data-rr-collapse-all><i class="fas fa-angles-up"></i> Collapse all</button></div>
</div>
<div class="admin-table-wrap">
<table class="admin-table">
<thead><tr><th>Role</th><th>Type</th><th>Users</th><th>Permissions</th><th class="table-actions">Actions</th></tr></thead>
<tbody>
@forelse($roles as $role)
<tr>
    <td>
        <button type="button" class="rr-toggle" data-rr-toggle aria-expanded="false" aria-controls="rolePerms{{ $role->id }}"><i class="fas fa-chevron-right rp-chevron"></i> <strong>{{ $role->name }}</strong></button>
        @if($role->description)<small class="admin-cell-hint">{{ \Illuminate\Support\Str::limit($role->description, 140) }}</small>@endif
        @if(in_array($role->slug, \App\Support\BranchScope::BRANCH_LIMITED_ROLES, true))<small class="admin-cell-hint"><i class="fas fa-code-branch"></i> Limited to the branches assigned to each user</small>@endif
    </td>
    <td>{{ $role->is_system ? 'System' : 'Custom' }}</td>
    <td>{{ number_format($role->users_count) }}</td>
    <td>{{ number_format($role->permissions_count) }}</td>
    <td class="table-actions">
        <button type="button" class="btn btn-outline btn-sm" data-modal-open="editRole{{ $role->id }}">
            <i class="fas fa-key"></i> Permissions
        </button>
    </td>
</tr>
<tr class="rr-detail" id="rolePerms{{ $role->id }}" hidden>
    <td colspan="5">
        @forelse($role->permissions->sortBy('name')->groupBy(fn ($p) => $p->module ?: 'general') as $module => $items)
            <div class="rr-module"><strong>{{ ucfirst(str_replace('_', ' ', $module)) }}</strong>@foreach($items as $permission)<span class="rr-chip" title="{{ $permission->slug }}">{{ $permission->name }}</span>@endforeach</div>
        @empty
            <span class="admin-cell-hint">No permissions assigned yet.</span>
        @endforelse
    </td>
</tr>
@empty
<tr><td colspan="5"><div class="admin-empty">No roles found.</div></td></tr>
@endforelse
</tbody>
</table>
</div>

<div class="admin-pagination">{{ $roles->links() }}</div>
</div>

<div class="admin-panel" style="margin-top:20px">
    <div class="admin-panel-header"><div><h2>Permission catalog</h2><p>Permissions can be assigned to custom and existing roles. Search, or open a module to see its permissions.</p></div></div>
    <div class="rp-picker" id="permissionCatalog" data-rp-picker>
        <div class="rp-toolbar">
            <div class="search-box rp-search"><i class="fas fa-magnifying-glass"></i><input type="search" data-rp-search placeholder="Search permissions, keys or modules..." aria-label="Search the permission catalog"></div>
            <span class="rp-total" data-rp-total aria-live="polite"></span>
            <div class="rp-buttons"><button type="button" class="btn btn-outline btn-sm" data-rp-expand><i class="fas fa-angles-down"></i> Expand all</button><button type="button" class="btn btn-outline btn-sm" data-rp-collapse><i class="fas fa-angles-up"></i> Collapse all</button></div>
        </div>
        <div class="rp-modules">
        @foreach($permissions as $module => $items)
            @php($moduleLabel = ucfirst(str_replace('_', ' ', $module ?: 'General')))
            <section class="rp-module" data-rp-module data-rp-name="{{ strtolower($moduleLabel) }}">
                <div class="rp-module-head"><button type="button" class="rp-module-toggle" data-rp-toggle aria-expanded="false" aria-controls="catalog-{{ \Illuminate\Support\Str::slug($module ?: 'general') }}"><i class="fas fa-chevron-right rp-chevron"></i><strong>{{ $moduleLabel }}</strong><span class="rp-count">{{ $items->count() }}</span></button></div>
                <div class="rp-module-body" id="catalog-{{ \Illuminate\Support\Str::slug($module ?: 'general') }}" hidden>
                    @foreach($items as $permission)
                        <div class="permission-check rp-item" data-rp-item data-rp-text="{{ strtolower($permission->name.' '.$permission->slug.' '.$moduleLabel) }}"><span>{{ $permission->name }}<small>{{ $permission->slug }}</small></span></div>
                    @endforeach
                </div>
            </section>
        @endforeach
        <p class="rp-empty" data-rp-empty hidden>No permissions match your search.</p>
        </div>
    </div>
</div>

<div class="eh-modal" id="createRole" aria-hidden="true">
<div class="eh-modal-dialog eh-modal-lg">
<div class="eh-modal-header"><div><h2>Add Role</h2><p>Create a custom access role and choose its permissions.</p></div><button type="button" class="eh-modal-close" data-modal-close><i class="fas fa-xmark"></i></button></div>
<form method="POST" action="{{ route('admin.roles.store') }}">@csrf
<div class="eh-modal-body">
    <div class="modal-grid">
        <div class="form-group"><label>Role Name *</label><input name="name" value="{{ old('name') }}" maxlength="100" required placeholder="e.g. Regional Coordinator"></div>
        <div class="form-group"><label>Role Key (optional)</label><input name="slug" value="{{ old('slug') }}" maxlength="100" placeholder="Generated from role name if blank"></div>
        <div class="form-group full"><label>Description</label><textarea name="description" rows="2" maxlength="2000">{{ old('description') }}</textarea></div>
    </div>
    <h3 class="rp-heading">Permissions</h3>
    @include('admin.roles.partials.permission-picker', ['pickerId' => 'newRolePermissions', 'permissions' => $permissions, 'selected' => old('permissions', [])])
</div>
<div class="eh-modal-footer"><button type="button" class="btn btn-outline" data-modal-close>Cancel</button><button class="btn btn-primary">Create Role</button></div>
</form>
</div>
</div>

@if(auth()->user()?->hasPermission('permissions.manage'))
<div class="eh-modal" id="createPermission" aria-hidden="true">
<div class="eh-modal-dialog">
<div class="eh-modal-header"><div><h2>Add Permission</h2><p>Add a permission key to the catalogue so it can be assigned to roles.</p></div><button type="button" class="eh-modal-close" data-modal-close><i class="fas fa-xmark"></i></button></div>
<form method="POST" action="{{ route('admin.permissions.store') }}">@csrf
<div class="eh-modal-body"><div class="modal-grid">
    <div class="form-group"><label>Name *</label><input name="name" value="{{ old('name') }}" maxlength="100" required placeholder="e.g. View Reports"></div>
    <div class="form-group"><label>Permission Key *</label><input name="slug" value="{{ old('slug') }}" maxlength="120" required placeholder="e.g. reports.view"></div>
    <div class="form-group"><label>Module *</label><input name="module" value="{{ old('module') }}" maxlength="80" required placeholder="e.g. reports"></div>
    <div class="form-group"><label>Description</label><input name="description" value="{{ old('description') }}" maxlength="2000"></div>
</div><p class="form-hint">Permission keys use lowercase letters, numbers, dots, underscores or hyphens.</p></div>
<div class="eh-modal-footer"><button type="button" class="btn btn-outline" data-modal-close>Cancel</button><button class="btn btn-primary">Add Permission</button></div>
</form>
</div>
</div>
@endif

@foreach($roles as $role)
<div class="eh-modal" id="editRole{{ $role->id }}" aria-hidden="true">
<div class="eh-modal-dialog eh-modal-lg">
<div class="eh-modal-header">
    <div>
        <h2>{{ $role->name }}</h2>
        <p>{{ $role->is_system ? 'System role name is protected; permissions can still be updated.' : 'Update role name and permissions.' }}</p>
    </div>
    <button type="button" class="eh-modal-close" data-modal-close><i class="fas fa-xmark"></i></button>
</div>

<form method="POST" action="{{ route('admin.roles.update',$role) }}">
@csrf @method('PUT')
<div class="eh-modal-body">

<div class="form-group">
    <label>Role Name *</label>
    <input name="name" value="{{ $role->name }}" required @readonly($role->is_system)>
    @if($role->is_system)
    <small class="form-hint">The name of a system role cannot be changed.</small>
    @endif
</div>

@if($role->description)<p class="admin-cell-hint">{{ $role->description }}</p>@endif
@include('admin.roles.partials.permission-picker', ['pickerId' => 'permissions'.$role->id, 'permissions' => $permissions, 'selected' => $role->permissions->pluck('id')->all()])

</div>

<div class="eh-modal-footer">
    <button type="button" class="btn btn-outline" data-modal-close>Cancel</button>
    <button class="btn btn-primary">Save Permissions</button>
</div>
</form>
</div>
</div>
@endforeach

<style>
.rp-heading{margin:14px 0 6px;font-size:.95rem}
.rp-toolbar{display:flex;flex-wrap:wrap;align-items:center;gap:8px;margin:8px 0 10px}
.rp-toolbar .rp-search{position:relative;flex:1 1 240px;min-width:200px}
.rp-toolbar .rp-search > i{position:absolute;left:12px;top:50%;transform:translateY(-50%);color:#98a2b3;pointer-events:none}
.rp-toolbar .rp-search input{width:100%;padding-left:36px!important}
.rp-buttons{display:flex;flex-wrap:wrap;gap:6px}
.rp-total{color:#667085;font-size:.76rem;white-space:nowrap}
.rp-modules{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:10px;align-items:start}
.rp-module{border:1px solid #e4e7ec;border-radius:10px;background:#f9fafb;overflow:hidden}
.rp-module-head{display:flex;align-items:center;justify-content:space-between;gap:8px;padding:8px 12px}
.rp-module-toggle{display:flex;align-items:center;gap:8px;flex:1;min-width:0;padding:4px 0;border:0;background:transparent;font:inherit;color:#172033;text-align:left;cursor:pointer}
.rp-chevron{width:12px;font-size:.72rem;color:#667085;transition:transform .15s ease}
[aria-expanded="true"] > .rp-chevron{transform:rotate(90deg)}
.rp-count{margin-left:auto;padding:1px 8px;border-radius:999px;background:#eef0f3;color:#475467;font-size:.7rem;font-weight:700}
.rp-count.rp-some{background:#fef0c7;color:#93370d}
.rp-count.rp-full{background:#d1fadf;color:#05603a}
.rp-module-all{display:flex;align-items:center;gap:5px;font-size:.74rem;color:#475467;white-space:nowrap}
.rp-module-all input{width:15px!important;height:15px!important;min-width:15px!important}
.rp-module-body{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:6px;padding:0 12px 12px}
.rp-module-body[hidden],.rp-module[hidden],.rp-item[hidden],.rr-detail[hidden],.rp-empty[hidden]{display:none!important}
.rp-item span{display:flex;flex-direction:column;min-width:0}
.rp-item small{color:#98a2b3;font-size:.66rem;overflow-wrap:anywhere}
.rp-empty{grid-column:1/-1;margin:6px 0;color:#667085;font-size:.82rem}
.rp-table-tools{display:flex;flex-wrap:wrap;justify-content:space-between;align-items:center;gap:8px;margin:4px 0 8px}
.rr-toggle{display:inline-flex;align-items:center;gap:6px;padding:0;border:0;background:transparent;font:inherit;color:inherit;cursor:pointer;text-align:left}
.rr-detail td{background:#fcfcfd}
.rr-module{display:flex;flex-wrap:wrap;align-items:center;gap:5px;padding:4px 0}
.rr-module strong{min-width:120px;font-size:.76rem;color:#344054}
.rr-chip{padding:2px 8px;border-radius:999px;background:#f2f4f7;color:#344054;font-size:.7rem}
@media(max-width:860px){.rp-modules,.rp-module-body{grid-template-columns:1fr}}
</style>
<script>
document.addEventListener('DOMContentLoaded', function () {
    // Roles table: show / hide each role's permissions.
    function setRow(button, open) {
        button.setAttribute('aria-expanded', open ? 'true' : 'false');
        var row = document.getElementById(button.getAttribute('aria-controls'));
        if (row) row.hidden = !open;
    }
    document.querySelectorAll('[data-rr-toggle]').forEach(function (button) {
        button.addEventListener('click', function () { setRow(button, button.getAttribute('aria-expanded') !== 'true'); });
    });
    document.querySelector('[data-rr-expand-all]')?.addEventListener('click', function () { document.querySelectorAll('[data-rr-toggle]').forEach(function (b) { setRow(b, true); }); });
    document.querySelector('[data-rr-collapse-all]')?.addEventListener('click', function () { document.querySelectorAll('[data-rr-toggle]').forEach(function (b) { setRow(b, false); }); });

    // Permission pickers and the catalog: search, collapse / expand, counts.
    document.querySelectorAll('[data-rp-picker]').forEach(function (picker) {
        var modules = Array.prototype.slice.call(picker.querySelectorAll('[data-rp-module]'));
        var search = picker.querySelector('[data-rp-search]');

        function setOpen(module, open) {
            var toggle = module.querySelector('[data-rp-toggle]');
            var body = module.querySelector('.rp-module-body');
            toggle.setAttribute('aria-expanded', open ? 'true' : 'false');
            body.hidden = !open;
        }

        function refresh() {
            var selectedTotal = 0, allTotal = 0;
            modules.forEach(function (module) {
                var boxes = module.querySelectorAll('input[name="permissions[]"]');
                var count = module.querySelector('[data-rp-count]');
                var all = module.querySelector('[data-rp-module-all]');
                if (!boxes.length) return;
                var on = Array.prototype.filter.call(boxes, function (b) { return b.checked; }).length;
                selectedTotal += on; allTotal += boxes.length;
                if (count) {
                    count.textContent = on + '/' + boxes.length;
                    count.classList.toggle('rp-some', on > 0 && on < boxes.length);
                    count.classList.toggle('rp-full', on === boxes.length);
                }
                if (all) { all.checked = on === boxes.length; all.indeterminate = on > 0 && on < boxes.length; }
            });
            var total = picker.querySelector('[data-rp-total]');
            if (total && allTotal) total.textContent = selectedTotal + ' of ' + allTotal + ' selected';
        }

        function filter() {
            var term = (search?.value || '').trim().toLowerCase();
            var any = false;
            modules.forEach(function (module) {
                var moduleHit = term !== '' && module.dataset.rpName.indexOf(term) !== -1;
                var visible = 0;
                module.querySelectorAll('[data-rp-item]').forEach(function (item) {
                    var show = term === '' || moduleHit || item.dataset.rpText.indexOf(term) !== -1;
                    item.hidden = !show;
                    if (show) visible++;
                });
                module.hidden = visible === 0;
                if (visible) any = true;
                // Searching opens the matching modules; clearing closes them again.
                setOpen(module, term !== '' && visible > 0);
            });
            var empty = picker.querySelector('[data-rp-empty]');
            if (empty) empty.hidden = any;
        }

        modules.forEach(function (module) {
            module.querySelector('[data-rp-toggle]').addEventListener('click', function () {
                setOpen(module, this.getAttribute('aria-expanded') !== 'true');
            });
            module.querySelector('[data-rp-module-all]')?.addEventListener('change', function () {
                var on = this.checked;
                module.querySelectorAll('[data-rp-item]:not([hidden]) input[name="permissions[]"]').forEach(function (b) { b.checked = on; });
                refresh();
            });
        });

        picker.addEventListener('change', function (e) { if (e.target.name === 'permissions[]') refresh(); });
        search?.addEventListener('input', filter);
        search?.addEventListener('keydown', function (e) { if (e.key === 'Enter') e.preventDefault(); });
        picker.querySelector('[data-rp-expand]')?.addEventListener('click', function () { modules.forEach(function (m) { if (!m.hidden) setOpen(m, true); }); });
        picker.querySelector('[data-rp-collapse]')?.addEventListener('click', function () { modules.forEach(function (m) { setOpen(m, false); }); });
        // Select / clear act on what the search shows.
        picker.querySelector('[data-rp-select-all]')?.addEventListener('click', function () { picker.querySelectorAll('[data-rp-item]:not([hidden]) input[name="permissions[]"]').forEach(function (b) { if (!b.closest('[data-rp-module]').hidden) b.checked = true; }); refresh(); });
        picker.querySelector('[data-rp-clear]')?.addEventListener('click', function () { picker.querySelectorAll('[data-rp-item]:not([hidden]) input[name="permissions[]"]').forEach(function (b) { if (!b.closest('[data-rp-module]').hidden) b.checked = false; }); refresh(); });

        refresh();
    });
});
</script>
@endsection
