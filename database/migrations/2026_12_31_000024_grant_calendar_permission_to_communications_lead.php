<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Changing events now needs the calendar permission (see App\Support\EventAccess). The
 * Communications Lead looks after events, so the role gets it. Nothing already held is changed.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('permission_role')) {
            return;
        }
        $roleId = DB::table('roles')->where('slug', 'communications-lead')->value('id');
        if (! $roleId) {
            return;
        }
        DB::table('permissions')->insertOrIgnore(['slug' => 'calendar.manage', 'name' => 'Calendar Manage', 'module' => 'calendar', 'created_at' => now(), 'updated_at' => now()]);
        $permissionId = DB::table('permissions')->where('slug', 'calendar.manage')->value('id');
        DB::table('permission_role')->insertOrIgnore(['permission_id' => $permissionId, 'role_id' => $roleId, 'created_at' => now(), 'updated_at' => now()]);
    }

    public function down(): void
    {
        // Left in place: the role may have been given this permission by hand before.
    }
};
