<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Operations dashboard: staff meetings and minutes, operations records (administration requests,
 * compliance obligations, follow-up actions, IT checks) with their history, Board snapshots, and
 * the Board Member role.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('staff_meetings')) {
            Schema::create('staff_meetings', function (Blueprint $table) {
                $table->id();
                $table->string('title');
                $table->string('type', 60);
                $table->dateTime('starts_at')->index();
                $table->dateTime('ends_at')->nullable();
                $table->string('venue')->nullable();
                $table->string('meeting_link', 500)->nullable();
                $table->text('agenda')->nullable();
                $table->foreignId('chair_user_id')->nullable()->constrained('users')->nullOnDelete();
                $table->foreignId('secretary_user_id')->nullable()->constrained('users')->nullOnDelete();
                $table->longText('minutes')->nullable();
                $table->string('minutes_path')->nullable();
                $table->string('minutes_name')->nullable();
                $table->timestamp('minutes_shared_at')->nullable(); // until then only the chair, minute taker and managers see them
                $table->timestamp('cancelled_at')->nullable();
                $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
                $table->timestamps();
            });
        }

        if (! Schema::hasTable('staff_meeting_attendees')) {
            Schema::create('staff_meeting_attendees', function (Blueprint $table) {
                $table->id();
                $table->foreignId('staff_meeting_id')->constrained('staff_meetings')->cascadeOnDelete();
                $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
                $table->string('attendance', 20)->nullable(); // present | apology | absent
                $table->timestamps();
                $table->unique(['staff_meeting_id', 'user_id']);
            });
        }

        if (! Schema::hasTable('operations_records')) {
            Schema::create('operations_records', function (Blueprint $table) {
                $table->id();
                $table->string('reference', 20)->unique();
                $table->string('kind', 20)->index(); // admin | obligation | action | it
                $table->string('category', 60);
                $table->string('title');
                $table->text('description')->nullable();
                $table->string('priority', 20)->default('normal');
                $table->string('source')->nullable();
                $table->foreignId('branch_id')->nullable()->constrained('branches')->nullOnDelete();
                $table->foreignId('department_id')->nullable()->constrained('departments')->nullOnDelete();
                $table->foreignId('requester_user_id')->nullable()->constrained('users')->nullOnDelete();
                $table->foreignId('owner_user_id')->nullable()->constrained('users')->nullOnDelete();
                $table->foreignId('staff_meeting_id')->nullable()->constrained('staff_meetings')->nullOnDelete();
                $table->date('due_date')->index();
                $table->string('status', 20)->default('submitted')->index();
                $table->boolean('needs_approval')->default(false);
                $table->decimal('estimated_cost', 15, 2)->nullable();
                $table->decimal('actual_cost', 15, 2)->nullable();
                $table->string('currency', 3)->default('UGX');
                $table->string('destination')->nullable();
                $table->date('travel_from')->nullable();
                $table->date('travel_to')->nullable();
                $table->string('recurrence', 20)->nullable(); // monthly | quarterly | yearly
                $table->string('check_result', 20)->nullable(); // passed | failed
                $table->unsignedInteger('downtime_minutes')->nullable();
                $table->foreignId('approved_by')->nullable()->constrained('users')->nullOnDelete();
                $table->timestamp('approved_at')->nullable();
                $table->foreignId('completed_by')->nullable()->constrained('users')->nullOnDelete();
                $table->timestamp('completed_at')->nullable();
                $table->foreignId('closed_by')->nullable()->constrained('users')->nullOnDelete();
                $table->timestamp('closed_at')->nullable();
                $table->timestamp('reminded_at')->nullable();
                $table->unsignedTinyInteger('escalation_level')->default(0);
                $table->timestamps();
            });
        }

        if (! Schema::hasTable('operations_record_events')) {
            Schema::create('operations_record_events', function (Blueprint $table) {
                $table->id();
                $table->foreignId('operations_record_id')->constrained('operations_records')->cascadeOnDelete();
                $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
                $table->string('action', 60);
                $table->text('note')->nullable();
                $table->string('file_path')->nullable();
                $table->string('file_name')->nullable();
                $table->timestamps();
            });
        }

        if (! Schema::hasTable('operations_snapshots')) {
            Schema::create('operations_snapshots', function (Blueprint $table) {
                $table->id();
                $table->unsignedSmallInteger('year');
                $table->unsignedTinyInteger('quarter');
                $table->json('metrics');
                $table->text('highlights')->nullable();
                $table->text('decisions')->nullable();
                $table->foreignId('prepared_by')->nullable()->constrained('users')->nullOnDelete();
                $table->timestamp('calculated_at')->nullable();
                $table->foreignId('approved_by')->nullable()->constrained('users')->nullOnDelete();
                $table->timestamp('approved_at')->nullable();
                $table->timestamps();
                $table->unique(['year', 'quarter']);
            });
        }

        // Board members only open the approved quarterly snapshots.
        $now = now();
        DB::table('permissions')->insertOrIgnore(['slug' => 'operations.board', 'name' => 'Operations Board Snapshot', 'module' => 'operations', 'created_at' => $now, 'updated_at' => $now]);
        if (! DB::table('roles')->where('slug', 'board-member')->exists()) {
            DB::table('roles')->insert(['slug' => 'board-member', 'name' => 'Board Member', 'created_at' => $now, 'updated_at' => $now]);
        }
        $permission = DB::table('permissions')->where('slug', 'operations.board')->value('id');
        foreach (DB::table('roles')->whereIn('slug', ['board-member', 'executive-director', 'operations-lead', 'operations-officer'])->pluck('id') as $role) {
            DB::table('permission_role')->insertOrIgnore(['permission_id' => $permission, 'role_id' => $role, 'created_at' => $now, 'updated_at' => $now]);
        }
    }

    public function down(): void
    {
        foreach (['operations_snapshots', 'operations_record_events', 'operations_records', 'staff_meeting_attendees', 'staff_meetings'] as $table) {
            Schema::dropIfExists($table);
        }
        DB::table('permissions')->where('slug', 'operations.board')->delete();
    }
};
