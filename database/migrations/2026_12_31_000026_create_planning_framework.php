<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Planning framework: strategic plan (goals, objectives, indicators from MEAL), organizational and
 * departmental work plans on the existing workplans and activities, KPIs linked to deliverables,
 * and the record of every change asked for on something already approved.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('strategic_plans')) {
            Schema::create('strategic_plans', function (Blueprint $table) {
                $table->id();
                $table->string('title');
                $table->unsignedSmallInteger('start_year');
                $table->unsignedSmallInteger('end_year');
                $table->text('description')->nullable();
                $table->string('status', 20)->default('draft')->index(); // draft | submitted | active | closed
                $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
                $table->foreignId('submitted_by')->nullable()->constrained('users')->nullOnDelete();
                $table->foreignId('approved_by')->nullable()->constrained('users')->nullOnDelete();
                $table->timestamp('approved_at')->nullable();
                $table->text('review_comment')->nullable();
                $table->timestamps();
            });
        }

        if (! Schema::hasTable('strategic_goals')) {
            Schema::create('strategic_goals', function (Blueprint $table) {
                $table->id();
                $table->foreignId('strategic_plan_id')->constrained()->cascadeOnDelete();
                $table->string('code', 30)->nullable();
                $table->string('title');
                $table->text('description')->nullable();
                $table->foreignId('responsible_user_id')->nullable()->constrained('users')->nullOnDelete();
                $table->unsignedInteger('position')->default(0);
                $table->timestamp('archived_at')->nullable();
                $table->timestamps();
            });
        }

        if (! Schema::hasTable('strategic_objectives')) {
            Schema::create('strategic_objectives', function (Blueprint $table) {
                $table->id();
                $table->foreignId('strategic_goal_id')->constrained()->cascadeOnDelete();
                $table->string('code', 30)->nullable();
                $table->string('title');
                $table->text('description')->nullable();
                $table->foreignId('responsible_user_id')->nullable()->constrained('users')->nullOnDelete();
                $table->unsignedInteger('position')->default(0);
                $table->timestamp('archived_at')->nullable();
                $table->timestamps();
            });
        }

        Schema::table('indicators', function (Blueprint $table) {
            if (! Schema::hasColumn('indicators', 'strategic_objective_id')) {
                $table->foreignId('strategic_objective_id')->nullable()->constrained()->nullOnDelete();
            }
        });

        Schema::table('workplans', function (Blueprint $table) {
            if (! Schema::hasColumn('workplans', 'level')) {
                $table->string('level', 20)->default('project')->index(); // organization | department | project
                $table->foreignId('department_id')->nullable()->constrained()->nullOnDelete();
            }
        });

        Schema::table('activities', function (Blueprint $table) {
            if (! Schema::hasColumn('activities', 'parent_activity_id')) {
                $table->foreignId('parent_activity_id')->nullable()->constrained('activities')->nullOnDelete();
                $table->foreignId('strategic_objective_id')->nullable()->constrained()->nullOnDelete();
                $table->foreignId('department_id')->nullable()->constrained()->nullOnDelete();
                $table->decimal('target_value', 18, 2)->nullable();
                $table->decimal('achieved_value', 18, 2)->nullable();
                $table->string('unit', 100)->nullable();
            }
        });

        Schema::table('staff_kpis', function (Blueprint $table) {
            if (! Schema::hasColumn('staff_kpis', 'activity_id')) {
                $table->foreignId('activity_id')->nullable()->constrained()->nullOnDelete();
                $table->foreignId('strategic_objective_id')->nullable()->constrained()->nullOnDelete();
                $table->decimal('target_value', 18, 2)->nullable();
                $table->string('target_type', 20)->nullable(); // total | level
                $table->softDeletes();
            }
        });

        // Old and new values of anything changed after approval, with who asked, why and who decided.
        if (! Schema::hasTable('plan_changes')) {
            Schema::create('plan_changes', function (Blueprint $table) {
                $table->id();
                $table->string('subject_type');
                $table->unsignedBigInteger('subject_id');
                $table->string('action', 20); // update | remove | add
                $table->string('item_type', 30)->nullable(); // what is being added
                $table->string('label');
                $table->json('old_values')->nullable();
                $table->json('new_values')->nullable();
                $table->text('reason');
                $table->string('status', 20)->default('pending')->index(); // pending | approved | declined | withdrawn
                $table->foreignId('requested_by')->nullable()->constrained('users')->nullOnDelete();
                $table->foreignId('decided_by')->nullable()->constrained('users')->nullOnDelete();
                $table->timestamp('decided_at')->nullable();
                $table->text('decision_comment')->nullable();
                $table->timestamps();
                $table->index(['subject_type', 'subject_id']);
            });
        }

        $this->grantAccess();
    }

    private function grantAccess(): void
    {
        if (! Schema::hasTable('permission_role')) {
            return;
        }
        $now = now();
        foreach (['planning.monitor' => 'Planning Monitor', 'planning.manage' => 'Planning Manage', 'planning.approve' => 'Planning Approve'] as $slug => $name) {
            DB::table('permissions')->insertOrIgnore(['slug' => $slug, 'name' => $name, 'module' => 'planning', 'created_at' => $now, 'updated_at' => $now]);
        }
        if (! DB::table('roles')->where('slug', 'pm-team-lead')->exists()) {
            DB::table('roles')->insert(['slug' => 'pm-team-lead', 'name' => 'PM / Team Lead', 'is_system' => true, 'created_at' => $now, 'updated_at' => $now]);
        }
        foreach (\App\Support\PlanningAccess::ROLE_GRANTS as $role => $permissions) {
            $roleId = DB::table('roles')->where('slug', $role)->value('id');
            foreach ($roleId ? DB::table('permissions')->whereIn('slug', $permissions)->pluck('id') : [] as $permissionId) {
                DB::table('permission_role')->insertOrIgnore(['permission_id' => $permissionId, 'role_id' => $roleId, 'created_at' => $now, 'updated_at' => $now]);
            }
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('plan_changes');
        Schema::table('staff_kpis', function (Blueprint $table) {
            $table->dropConstrainedForeignId('activity_id');
            $table->dropConstrainedForeignId('strategic_objective_id');
            $table->dropColumn(['target_value', 'target_type', 'deleted_at']);
        });
        Schema::table('activities', function (Blueprint $table) {
            $table->dropConstrainedForeignId('parent_activity_id');
            $table->dropConstrainedForeignId('strategic_objective_id');
            $table->dropConstrainedForeignId('department_id');
            $table->dropColumn(['target_value', 'achieved_value', 'unit']);
        });
        Schema::table('workplans', function (Blueprint $table) {
            $table->dropConstrainedForeignId('department_id');
            $table->dropIndex(['level']);
            $table->dropColumn('level');
        });
        Schema::table('indicators', fn (Blueprint $table) => $table->dropConstrainedForeignId('strategic_objective_id'));
        Schema::dropIfExists('strategic_objectives');
        Schema::dropIfExists('strategic_goals');
        Schema::dropIfExists('strategic_plans');
        DB::table('permissions')->whereIn('slug', ['planning.monitor', 'planning.manage', 'planning.approve'])->delete();
    }
};
