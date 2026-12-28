<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** Monthly KPI targets, weekly plans and reports, and results carried from accepted reports. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('staff_kpis', function (Blueprint $table) {
            if (! Schema::hasColumn('staff_kpis', 'milestones')) {
                $table->json('milestones')->nullable(); // "2027-01" => target of that month
                $table->boolean('counts_in_plan')->default(true); // results are added to the work plan deliverable
                $table->decimal('achieved_value', 18, 2)->nullable(); // calculated from accepted weekly reports
            }
        });

        Schema::table('activities', function (Blueprint $table) {
            if (! Schema::hasColumn('activities', 'other_achieved')) {
                $table->decimal('other_achieved', 18, 2)->nullable(); // typed in; achieved_value adds staff KPI results to it
            }
        });
        // Figures typed in so far; those added up from departments stay calculated. (MySQL cannot read the table it updates.)
        $calculated = DB::table('activities')->whereNotNull('parent_activity_id')->distinct()->pluck('parent_activity_id');
        DB::table('activities')->whereNotNull('achieved_value')->whereNotIn('id', $calculated)->update(['other_achieved' => DB::raw('achieved_value')]);

        if (! Schema::hasTable('weekly_reports')) {
            Schema::create('weekly_reports', function (Blueprint $table) {
                $table->id();
                $table->foreignId('user_id')->constrained()->cascadeOnDelete();
                $table->date('week_start'); // Monday
                $table->string('status', 20)->default('draft')->index(); // draft | submitted | accepted | returned
                $table->text('priorities')->nullable();
                $table->text('challenges')->nullable();
                $table->text('solutions')->nullable();
                $table->text('support_needed')->nullable();
                $table->timestamp('submitted_at')->nullable();
                $table->foreignId('reviewed_by')->nullable()->constrained('users')->nullOnDelete();
                $table->timestamp('reviewed_at')->nullable();
                $table->text('review_comment')->nullable();
                $table->timestamps();
                $table->unique(['user_id', 'week_start']);
            });
        }

        // No composite index here: task_id and staff_kpi_id are set to null on delete while the report cascades.
        if (! Schema::hasTable('weekly_report_items')) {
            Schema::create('weekly_report_items', function (Blueprint $table) {
                $table->id();
                $table->foreignId('weekly_report_id')->constrained()->cascadeOnDelete();
                $table->foreignId('task_id')->nullable()->constrained()->nullOnDelete();
                $table->foreignId('staff_kpi_id')->nullable()->constrained('staff_kpis')->nullOnDelete();
                $table->string('title');
                $table->string('task_status', 30)->nullable();
                $table->boolean('left_out')->default(false);
                $table->decimal('estimated_hours', 5, 2)->nullable();
                $table->string('deliverable', 500)->nullable();
                $table->text('achievement')->nullable();
                $table->decimal('achieved_value', 18, 2)->nullable();
                $table->text('evidence')->nullable();
                $table->string('evidence_path')->nullable();
                $table->string('evidence_name')->nullable();
                $table->timestamps();
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('weekly_report_items');
        Schema::dropIfExists('weekly_reports');
        Schema::table('activities', fn (Blueprint $table) => $table->dropColumn('other_achieved'));
        Schema::table('staff_kpis', fn (Blueprint $table) => $table->dropColumn(['milestones', 'counts_in_plan', 'achieved_value']));
    }
};
