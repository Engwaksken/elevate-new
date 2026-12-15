<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * IT Lead and IT Assistant were treated identically everywhere (support
 * queue, policies, daily review), so they become one "IT Support" role.
 * IT Assistants move to it, keeping every permission either role had.
 * The "it-lead" slug stays, so nothing that checks it changes.
 */
return new class extends Migration
{
    public function up(): void
    {
        $lead = DB::table('roles')->where('slug', 'it-lead')->value('id');
        $assistant = DB::table('roles')->where('slug', 'it-assistant')->value('id');

        if ($lead) {
            DB::table('roles')->where('id', $lead)->update([
                'name' => 'IT Support',
                'description' => 'Works the IT support queue: tickets, assignments and the daily review.',
                'updated_at' => now(),
            ]);
        }

        if (! $lead || ! $assistant) {
            return;
        }

        $now = now();
        foreach (['role_user' => 'user_id', 'permission_role' => 'permission_id', 'department_role' => 'department_id'] as $table => $column) {
            if (! DB::getSchemaBuilder()->hasTable($table)) {
                continue;
            }
            foreach (DB::table($table)->where('role_id', $assistant)->pluck($column) as $id) {
                DB::table($table)->insertOrIgnore([$column => $id, 'role_id' => $lead, 'created_at' => $now, 'updated_at' => $now]);
            }
            DB::table($table)->where('role_id', $assistant)->delete();
        }

        DB::table('roles')->where('id', $assistant)->delete();
    }

    public function down(): void
    {
        // Not reversed: who was an assistant before the merge is not recorded.
    }
};
