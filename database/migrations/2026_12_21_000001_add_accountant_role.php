<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Accountant: keeps the books day to day. Adds and uploads budget lines, reviews
 * requisitions, prepares vouchers and checks acknowledgements (finance.manage),
 * but does not give final approval (finance.approve stays with Finance and the
 * Executive Director, so the maker-checker split holds).
 */
return new class extends Migration
{
    public function up(): void
    {
        $now = now();
        if (! DB::table('roles')->where('slug', 'accountant')->exists()) {
            DB::table('roles')->insert([
                'name' => 'Accountant',
                'slug' => 'accountant',
                'description' => 'Budget lines (add and upload), requisition review, vouchers and acknowledgements.',
                'is_system' => true,
                'created_at' => $now,
                'updated_at' => $now,
            ]);
        }
        $roleId = DB::table('roles')->where('slug', 'accountant')->value('id');

        foreach (DB::table('permissions')->whereIn('slug', ['finance.view', 'finance.manage', 'procurement.view'])->pluck('id') as $permissionId) {
            DB::table('permission_role')->insertOrIgnore(['permission_id' => $permissionId, 'role_id' => $roleId, 'created_at' => $now, 'updated_at' => $now]);
        }
    }

    public function down(): void
    {
        $roleId = DB::table('roles')->where('slug', 'accountant')->value('id');
        if ($roleId) {
            DB::table('permission_role')->where('role_id', $roleId)->delete();
            DB::table('role_user')->where('role_id', $roleId)->delete();
            DB::table('roles')->where('id', $roleId)->delete();
        }
    }
};
