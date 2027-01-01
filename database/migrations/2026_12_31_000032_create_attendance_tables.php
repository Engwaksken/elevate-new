<?php

use App\Support\AttendanceAccess;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Staff attendance from the clocking device's exported file: imports, clock times, corrections,
 * schedules, reports and advisories. Only numbers and times are stored, never fingerprints or faces.
 */
return new class extends Migration
{
    private const TABLES = ['attendance_advisories', 'attendance_report_lines', 'attendance_reports', 'attendance_adjustments', 'attendance_corrections', 'attendance_punches', 'attendance_import_rows', 'attendance_imports', 'attendance_identities', 'attendance_schedule_assignments', 'attendance_schedules'];

    public function up(): void
    {
        $this->removePartialRun();

        Schema::create('attendance_schedules', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->json('days'); // weekday (1 = Monday) => {start, end}; end before start means the next morning
            $table->unsignedSmallInteger('grace_minutes')->default(0);
            $table->unsignedSmallInteger('break_minutes')->default(0);
            $table->unsignedSmallInteger('minimum_minutes')->default(0); // worked time a day needs to count; 0 = clocking in and out is enough
            $table->boolean('flexible')->default(false); // no late arrivals or early departures
            $table->boolean('is_default')->default(false);
            $table->timestamps();
        });

        Schema::create('attendance_schedule_assignments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('employee_id')->constrained()->cascadeOnDelete();
            $table->foreignId('attendance_schedule_id')->constrained('attendance_schedules', 'id', 'attendance_assignments_schedule_fk')->restrictOnDelete();
            $table->date('starts_on');
            $table->timestamps();
            $table->unique(['employee_id', 'starts_on']);
        });

        Schema::create('attendance_identities', function (Blueprint $table) {
            $table->id();
            $table->string('device_user_id', 64);
            $table->foreignId('employee_id')->constrained()->cascadeOnDelete();
            $table->date('starts_on')->nullable();
            $table->date('ends_on')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->index('device_user_id');
        });

        Schema::create('attendance_imports', function (Blueprint $table) {
            $table->id();
            $table->string('file_name');
            $table->string('sha256', 64)->index();
            $table->string('path')->nullable(); // only until the import is finished or dropped
            $table->string('status', 20)->default('uploaded'); // uploaded, preview, imported, discarded
            $table->json('mapping')->nullable();
            $table->unsignedInteger('rows_total')->default(0);
            $table->unsignedInteger('rows_accepted')->default(0);
            $table->unsignedInteger('rows_duplicate')->default(0);
            $table->unsignedInteger('rows_rejected')->default(0);
            $table->unsignedInteger('rows_unmatched')->default(0);
            $table->date('period_start')->nullable();
            $table->date('period_end')->nullable();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->timestamp('committed_at')->nullable();
            $table->timestamps();
        });

        Schema::create('attendance_import_rows', function (Blueprint $table) {
            $table->id();
            $table->foreignId('attendance_import_id')->constrained()->cascadeOnDelete();
            $table->unsignedInteger('row_number');
            $table->json('source'); // the cells of the matched columns, as they were in the file
            $table->string('device_user_id', 64)->nullable();
            $table->string('person_name')->nullable();
            $table->json('punches')->nullable();
            $table->string('status', 20); // ready, duplicate, rejected
            $table->string('message')->nullable();
            $table->index(['attendance_import_id', 'status'], 'attendance_rows_import_status_index');
        });

        Schema::create('attendance_punches', function (Blueprint $table) {
            $table->id();
            $table->foreignId('attendance_import_id')->constrained()->restrictOnDelete();
            $table->string('device_user_id', 64);
            $table->foreignId('employee_id')->nullable()->constrained()->nullOnDelete();
            $table->dateTime('punched_at'); // organisation time
            $table->string('direction', 3)->nullable(); // in, out
            $table->string('device', 100)->nullable();
            $table->timestamp('created_at')->nullable();
            $table->unique(['device_user_id', 'punched_at']);
            $table->index(['employee_id', 'punched_at']);
        });

        Schema::create('attendance_corrections', function (Blueprint $table) {
            $table->id();
            $table->foreignId('employee_id')->constrained()->cascadeOnDelete();
            $table->date('date');
            $table->string('kind', 20);
            $table->string('start_time', 5)->nullable();
            $table->string('end_time', 5)->nullable();
            $table->text('reason');
            $table->string('status', 20)->default('pending')->index(); // pending, accepted, declined
            $table->foreignId('decided_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('decided_at')->nullable();
            $table->text('decision_note')->nullable();
            $table->timestamps();
        });

        Schema::create('attendance_adjustments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('employee_id')->constrained()->cascadeOnDelete();
            $table->date('date');
            $table->string('kind', 20); // times, present, fieldwork, travel, excused, absent
            $table->string('start_time', 5)->nullable();
            $table->string('end_time', 5)->nullable();
            $table->text('reason');
            $table->json('original')->nullable(); // the day as it was before
            $table->foreignId('attendance_correction_id')->nullable()->constrained('attendance_corrections', 'id', 'attendance_adjustments_correction_fk')->nullOnDelete();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('revoked_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('revoked_at')->nullable();
            $table->timestamps();
            $table->index(['employee_id', 'date']);
        });

        Schema::create('attendance_reports', function (Blueprint $table) {
            $table->id();
            $table->string('type', 10); // weekly, monthly
            $table->date('period_start');
            $table->date('period_end');
            $table->unsignedInteger('version')->default(1);
            $table->string('status', 20)->default('draft')->index(); // draft, verified, released, superseded
            $table->decimal('target', 5, 2);
            $table->string('data_hash', 64)->nullable();
            $table->string('revision_reason', 500)->nullable();
            $table->foreignId('generated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('verified_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('verified_at')->nullable();
            $table->foreignId('released_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('released_at')->nullable();
            $table->timestamps();
            $table->unique(['type', 'period_start', 'version']);
        });

        Schema::create('attendance_report_lines', function (Blueprint $table) {
            $table->id();
            $table->foreignId('attendance_report_id')->constrained()->cascadeOnDelete();
            $table->foreignId('employee_id')->constrained()->cascadeOnDelete();
            $table->string('name');
            $table->string('employee_number')->nullable();
            $table->string('department')->nullable();
            foreach (['scheduled_days', 'attended_days', 'absent_days', 'approved_days', 'unresolved_days', 'late_days', 'early_days', 'missing_punches', 'worked_minutes'] as $column) {
                $table->unsignedInteger($column)->default(0);
            }
            $table->string('outcome', 20)->index(); // met, below, not_applicable, provisional
            $table->json('days');
            $table->unique(['attendance_report_id', 'employee_id'], 'attendance_line_report_employee_unique');
        });

        Schema::create('attendance_advisories', function (Blueprint $table) {
            $table->id();
            $table->foreignId('attendance_report_id')->constrained()->cascadeOnDelete();
            $table->foreignId('employee_id')->constrained()->cascadeOnDelete();
            $table->foreignId('previous_id')->nullable()->constrained('attendance_advisories')->nullOnDelete();
            $table->text('body');
            $table->string('status', 20)->default('draft')->index(); // draft, queued, sent, failed, withdrawn, cancelled
            $table->boolean('sent_in_app')->default(false);
            $table->boolean('sent_email')->default(false);
            $table->unsignedTinyInteger('attempts')->default(0);
            $table->timestamp('claimed_at')->nullable();
            $table->timestamp('sent_at')->nullable();
            $table->timestamp('read_at')->nullable();
            $table->timestamp('withdrawn_at')->nullable();
            $table->string('note', 500)->nullable();
            $table->foreignId('edited_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->unique(['attendance_report_id', 'employee_id'], 'attendance_advisory_report_employee_unique');
        });

        foreach (AttendanceAccess::PERMISSIONS as $slug => $name) {
            DB::table('permissions')->insertOrIgnore(['slug' => $slug, 'name' => $name, 'module' => 'attendance', 'created_at' => now(), 'updated_at' => now()]);
        }
        foreach (AttendanceAccess::ROLE_GRANTS as $role => $slugs) {
            $roleId = DB::table('roles')->where('slug', $role)->value('id');
            foreach ($roleId ? DB::table('permissions')->whereIn('slug', $slugs)->pluck('id') : [] as $permissionId) {
                DB::table('permission_role')->insertOrIgnore(['permission_id' => $permissionId, 'role_id' => $roleId, 'created_at' => now(), 'updated_at' => now()]);
            }
        }
    }

    /** MySQL cannot roll back schema changes: clear what a failed earlier attempt left, unless it already holds records. */
    private function removePartialRun(): void
    {
        foreach (self::TABLES as $table) {
            if (Schema::hasTable($table) && DB::table($table)->exists()) {
                throw new RuntimeException("{$table} already holds records. Nothing was changed.");
            }
        }
        $this->dropTables();
    }

    private function dropTables(): void
    {
        foreach (self::TABLES as $table) {
            Schema::dropIfExists($table);
        }
    }

    public function down(): void
    {
        $this->dropTables();
        $ids = DB::table('permissions')->whereIn('slug', array_keys(AttendanceAccess::PERMISSIONS))->pluck('id');
        DB::table('permission_role')->whereIn('permission_id', $ids)->delete();
        if (Schema::hasTable('department_permission')) {
            DB::table('department_permission')->whereIn('permission_id', $ids)->delete();
        }
        DB::table('permissions')->whereIn('id', $ids)->delete();
    }
};
