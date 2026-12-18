<?php

use App\Support\RoleDashboards;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * The Jobs & Placement Officer runs the job board and approves employers, so the role gets the
 * permissions those pages need. Nothing a role already holds is changed.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('permission_role')) {
            return;
        }
        $roleId = DB::table('roles')->where('slug', 'placement-officer')->value('id');
        if (! $roleId) {
            return;
        }
        foreach (RoleDashboards::PLACEMENT_PERMISSIONS as $slug) {
            DB::table('permissions')->insertOrIgnore(['slug' => $slug, 'name' => ucwords(str_replace(['.', '_'], ' ', $slug)), 'module' => explode('.', $slug)[0], 'created_at' => now(), 'updated_at' => now()]);
            $permissionId = DB::table('permissions')->where('slug', $slug)->value('id');
            DB::table('permission_role')->insertOrIgnore(['permission_id' => $permissionId, 'role_id' => $roleId, 'created_at' => now(), 'updated_at' => now()]);
        }
    }

    public function down(): void
    {
        // Left in place: the role may have been given these permissions by hand before.
    }
};
