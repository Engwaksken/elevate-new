<?php

use App\Http\Controllers\Admin\UserController;
use App\Models\Permission;
use App\Models\Role;
use Illuminate\Database\Migrations\Migration;

return new class extends Migration
{
    public function up(): void
    {
        $permission = Permission::firstOrCreate(
            ['slug' => 'refunds.request'],
            ['name' => 'Request Staff Refunds', 'module' => 'refunds'],
        );

        Role::whereNotIn('slug', UserController::PARTICIPANT_ROLE_SLUGS)
            ->each(fn (Role $role) => $role->permissions()->syncWithoutDetaching([$permission->id]));
    }

    public function down(): void
    {
        $permission = Permission::where('slug', 'refunds.request')->first();
        if (! $permission) {
            return;
        }

        $permission->roles()->detach();
        $permission->delete();
    }
};
