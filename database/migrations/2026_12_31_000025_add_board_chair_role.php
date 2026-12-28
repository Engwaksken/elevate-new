<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * The Board Chair approves the Executive Director's KPIs (see App\Support\ExecutiveKpis)
 * and, like Board members, reads the approved quarterly operations snapshots.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('permission_role')) {
            return;
        }

        $now = now();
        if (! DB::table('roles')->where('slug', 'board-chair')->exists()) {
            DB::table('roles')->insert(['slug' => 'board-chair', 'name' => 'Board Chair', 'is_system' => true, 'created_at' => $now, 'updated_at' => $now]);
        }

        $roleId = DB::table('roles')->where('slug', 'board-chair')->value('id');
        if ($permissionId = DB::table('permissions')->where('slug', 'operations.board')->value('id')) {
            DB::table('permission_role')->insertOrIgnore(['permission_id' => $permissionId, 'role_id' => $roleId, 'created_at' => $now, 'updated_at' => $now]);
        }
    }

    public function down(): void
    {
        // Left in place: people may hold the role.
    }
};
