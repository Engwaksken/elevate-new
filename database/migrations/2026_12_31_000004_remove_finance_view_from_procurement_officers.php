<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Procurement is separate from finance: procurement officers follow payments on the
 * procurement dashboard. Someone who also has a finance role keeps that role's access.
 */
return new class extends Migration
{
    public function up(): void
    {
        $this->grants()->delete();
    }

    public function down(): void
    {
        $permission = DB::table('permissions')->where('slug', 'finance.view')->value('id');
        $role = DB::table('roles')->where('slug', 'procurement-officer')->value('id');
        if ($permission && $role && $this->grants()->doesntExist()) {
            DB::table('permission_role')->insert(['permission_id' => $permission, 'role_id' => $role, 'created_at' => now(), 'updated_at' => now()]);
        }
    }

    private function grants()
    {
        return DB::table('permission_role')
            ->whereIn('role_id', DB::table('roles')->where('slug', 'procurement-officer')->pluck('id'))
            ->whereIn('permission_id', DB::table('permissions')->where('slug', 'finance.view')->pluck('id'));
    }
};
