<?php

namespace App\Http\Controllers\Admin\MasterLists;

use App\Models\Department;
use App\Models\User;
use App\Models\Branch;
use App\Services\AuditService;
use App\Support\DepartmentAccess;
use App\Support\MasterListAccess;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/**
 * HR / administrators manage the department list staff pick from.
 * Administrators (and people who manage roles) also set the roles and
 * permissions each department gives its staff (App\Support\DepartmentAccess).
 */
class DepartmentController extends MasterListController
{
    protected static function model(): string
    {
        return Department::class;
    }

    protected static function canManage(?User $user): bool
    {
        return MasterListAccess::canManageDepartments($user);
    }

    protected function routePrefix(): string
    {
        return 'admin.departments';
    }

    protected function view(): string
    {
        return 'admin.master-lists.departments';
    }

    protected function label(): string
    {
        return 'Department';
    }

    protected function indexQuery(): Builder
    {
        return Department::query()->with(['head:id,name', 'branches:id,name', 'roles:id,name', 'permissions:id,name,slug'])
            ->withCount(['employees as members_count' => fn ($q) => $q->whereHas('user', fn ($u) => $u->where('user_type', 'staff'))]);
    }

    protected function viewData(): array
    {
        return [
            'staff' => User::where('user_type', 'staff')->where('status', 'active')->orderBy('name')->get(['id', 'name']),
            'branches' => Branch::where('is_active', true)->orderBy('name')->get(['id', 'name']),
            'canManageAccess' => $canManageAccess = DepartmentAccess::canManageAccess(auth()->user()),
            'assignableRoles' => $canManageAccess ? DepartmentAccess::assignableRoles()->with('permissions:id,name')->get(['id', 'name', 'description']) : collect(),
            'assignablePermissions' => $canManageAccess ? DepartmentAccess::assignablePermissions()->get(['id', 'name', 'slug', 'module'])->groupBy('module') : collect(),
        ];
    }

    protected function rules(?Model $record): array
    {
        return [
            'name' => ['required', 'string', 'max:190', Rule::unique('departments', 'name')->ignore($record?->getKey())],
            'code' => ['nullable', 'string', 'max:50', Rule::unique('departments', 'code')->ignore($record?->getKey())],
            'head_user_id' => ['nullable', Rule::exists('users', 'id')->where('user_type', 'staff')],
            'branch_ids' => ['nullable', 'array'],
            'branch_ids.*' => ['integer', 'distinct', Rule::exists('branches', 'id')->where('is_active', true)],
            'is_active' => ['nullable', 'boolean'],
            'role_ids' => ['nullable', 'array'],
            'role_ids.*' => ['integer', 'distinct', Rule::in(DepartmentAccess::assignableRoles()->pluck('id')->all())],
            'permission_ids' => ['nullable', 'array'],
            'permission_ids.*' => ['integer', 'distinct', Rule::in(DepartmentAccess::assignablePermissions()->pluck('id')->all())],
        ];
    }

    public function store(Request $request, AuditService $audit)
    {
        $data = $this->validated($request, null);
        [$data, $branchIds, $access] = $this->split($request, $data);

        $record = DB::transaction(function () use ($data, $branchIds, $access) {
            $department = Department::create($data);
            $department->branches()->sync($branchIds);
            $this->syncAccess($department, $access);
            return $department;
        });

        $audit->log($record->getTable(), 'created', $record, [], $record->toArray() + ['branch_ids' => $branchIds] + ($access ?? []));
        return redirect()->route($this->routePrefix().'.index')->with('success', "Department \"{$record->name}\" added.");
    }

    public function update(Request $request, AuditService $audit)
    {
        $record = $this->record($request);
        $old = $record->toArray() + ['branch_ids' => $record->branches()->pluck('branches.id')->all()] + $this->accessSnapshot($record);
        $data = $this->validated($request, $record);
        [$data, $branchIds, $access] = $this->split($request, $data);

        DB::transaction(function () use ($record, $data, $branchIds, $old, $access) {
            $record->update($data);
            $record->branches()->sync($branchIds);
            $this->syncAccess($record, $access);
            $record->renameReferences($old['name'], $record->name);
        });

        $audit->log($record->getTable(), 'updated', $record, $old, $record->fresh()->toArray() + ['branch_ids' => $branchIds] + $this->accessSnapshot($record));
        return redirect()->route($this->routePrefix().'.index')->with('success', "Department \"{$record->name}\" updated.");
    }

    /**
     * Separate the pivot fields from the department columns. Roles and
     * permissions are only changed by people allowed to manage access, and
     * only when the form included that section.
     *
     * @return array{0: array, 1: array<int>, 2: ?array{role_ids: array<int>, permission_ids: array<int>}}
     */
    private function split(Request $request, array $data): array
    {
        $branchIds = $data['branch_ids'] ?? [];
        $access = DepartmentAccess::canManageAccess($request->user()) && $request->boolean('sync_access')
            ? ['role_ids' => array_map('intval', $data['role_ids'] ?? []), 'permission_ids' => array_map('intval', $data['permission_ids'] ?? [])]
            : null;
        unset($data['branch_ids'], $data['role_ids'], $data['permission_ids']);

        return [$data, $branchIds, $access];
    }

    private function syncAccess(Department $department, ?array $access): void
    {
        if ($access === null) {
            return;
        }
        $department->roles()->sync($access['role_ids']);
        $department->permissions()->sync($access['permission_ids']);
    }

    private function accessSnapshot(Department $department): array
    {
        return [
            'role_ids' => $department->roles()->pluck('roles.id')->all(),
            'permission_ids' => $department->permissions()->pluck('permissions.id')->all(),
        ];
    }

    protected function exportColumns(): array
    {
        return [
            'Department' => 'name',
            'Code' => 'code',
            'Head' => 'head.name',
            'Staff' => 'members_count',
            'Roles' => fn ($d) => $d->roles->pluck('name')->implode(', '),
            'Extra permissions' => fn ($d) => $d->permissions->pluck('name')->implode(', '),
            'Status' => fn ($d) => $d->is_active ? 'Active' : 'Inactive',
            'Created' => 'created_at',
        ];
    }
}
