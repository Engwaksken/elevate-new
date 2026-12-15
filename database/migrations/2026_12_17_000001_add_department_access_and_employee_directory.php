<?php

use App\Support\EmployeeDirectoryAccess;
use App\Support\EmployeeNumber;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * - Departments carry roles and permissions: staff in a department get them
 *   on top of the roles on their own account (see User::hasPermission).
 * - employees.view / employees.manage, given to HR, the Executive Director,
 *   the Operations Lead and the Programs Lead (adds links only).
 * - Every staff account gets an employee record with an automatic number.
 */
return new class extends Migration
{
    private const PERMISSIONS = ['employees.view' => 'Employees View', 'employees.manage' => 'Employees Manage'];

    public function up(): void
    {
        if (! Schema::hasTable('department_role')) {
            Schema::create('department_role', function (Blueprint $table) {
                $table->id();
                $table->foreignId('department_id')->constrained()->cascadeOnDelete();
                $table->foreignId('role_id')->constrained()->cascadeOnDelete();
                $table->timestamps();
                $table->unique(['department_id', 'role_id']);
            });
        }

        if (! Schema::hasTable('department_permission')) {
            Schema::create('department_permission', function (Blueprint $table) {
                $table->id();
                $table->foreignId('department_id')->constrained()->cascadeOnDelete();
                $table->foreignId('permission_id')->constrained()->cascadeOnDelete();
                $table->timestamps();
                $table->unique(['department_id', 'permission_id']);
            });
        }

        $now = now();
        foreach (self::PERMISSIONS as $slug => $name) {
            if (! DB::table('permissions')->where('slug', $slug)->exists()) {
                DB::table('permissions')->insert(['slug' => $slug, 'name' => $name, 'module' => 'employees', 'created_at' => $now, 'updated_at' => $now]);
            }
        }

        $permissionIds = DB::table('permissions')->whereIn('slug', array_keys(self::PERMISSIONS))->pluck('id');
        foreach (DB::table('roles')->whereIn('slug', EmployeeDirectoryAccess::MANAGER_ROLES)->pluck('id') as $roleId) {
            foreach ($permissionIds as $permissionId) {
                DB::table('permission_role')->insertOrIgnore(['permission_id' => $permissionId, 'role_id' => $roleId, 'created_at' => $now, 'updated_at' => $now]);
            }
        }

        // Staff accounts without an employee record.
        $missing = DB::table('users')
            ->where('user_type', 'staff')
            ->whereNotExists(fn ($q) => $q->select(DB::raw(1))->from('employees')->whereColumn('employees.user_id', 'users.id'))
            ->orderBy('id')
            ->pluck('id');

        foreach ($missing as $userId) {
            DB::table('employees')->insert([
                'user_id' => $userId,
                'employee_number' => EmployeeNumber::next(),
                'status' => 'active',
                'created_at' => $now,
                'updated_at' => $now,
            ]);
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('department_permission');
        Schema::dropIfExists('department_role');
        // Permissions and employee records are kept: people may rely on them.
    }
};
