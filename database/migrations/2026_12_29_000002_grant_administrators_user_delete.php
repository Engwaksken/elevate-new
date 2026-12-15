<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** Administrators can delete accounts (e.g. participants), one at a time or in bulk. */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('permissions') || ! Schema::hasTable('permission_role')) {
            return;
        }
        $now = now();
        DB::table('permissions')->insertOrIgnore(['slug' => 'users.delete', 'name' => 'Users Delete', 'module' => 'users', 'created_at' => $now, 'updated_at' => $now]);
        $permissionId = DB::table('permissions')->where('slug', 'users.delete')->value('id');

        foreach (DB::table('roles')->whereIn('slug', ['administrator', 'super-administrator', 'super-admin'])->pluck('id') as $roleId) {
            DB::table('permission_role')->insertOrIgnore(['permission_id' => $permissionId, 'role_id' => $roleId, 'created_at' => $now, 'updated_at' => $now]);
        }
    }

    public function down(): void
    {
        // Leave the permission in place: removing it could lock out access granted by hand.
    }
};
