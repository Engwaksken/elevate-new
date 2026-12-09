<?php

use App\Support\ProgrammeRoles;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * The Programs Lead, Program Manager and Program Officer roles had no
 * permissions. Give them the access their work needs and a description
 * (adds missing links only; never removes what an administrator set).
 */
return new class extends Migration
{
    public function up(): void
    {
        foreach (ProgrammeRoles::grants() as $roleSlug => $permissionSlugs) {
            $role = DB::table('roles')->where('slug', $roleSlug)->first(['id', 'description']);
            if (! $role) {
                continue;
            }

            if (blank($role->description) && isset(ProgrammeRoles::DESCRIPTIONS[$roleSlug])) {
                DB::table('roles')->where('id', $role->id)->update(['description' => ProgrammeRoles::DESCRIPTIONS[$roleSlug]]);
            }

            foreach (DB::table('permissions')->whereIn('slug', $permissionSlugs)->pluck('id') as $permissionId) {
                DB::table('permission_role')->insertOrIgnore([
                    'permission_id' => $permissionId,
                    'role_id' => $role->id,
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
            }
        }
    }

    public function down(): void
    {
        // Not reversed: administrators may have relied on or adjusted these grants.
    }
};
