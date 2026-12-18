<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Safeguarding concerns (seen only by the people who handle them, see App\Support\SafeguardingAccess),
 * the office cleaning schedule with its daily checks, and the Safeguarding Officer and Office Assistant roles.
 */
return new class extends Migration
{
    private const ROLES = [
        'safeguarding-officer' => ['Safeguarding Officer', 'Receives and follows up safeguarding concerns'],
        'office-assistant' => ['Office Assistant', 'Cleaning, room set-up and office supplies'],
    ];

    public function up(): void
    {
        Schema::create('safeguarding_cases', function (Blueprint $table) {
            $table->id();
            $table->string('reference', 30)->unique();
            $table->foreignId('reported_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('category', 80);
            $table->string('about', 40);
            $table->text('affected_name')->nullable();
            $table->date('occurred_on')->nullable();
            $table->string('location')->nullable();
            $table->text('details');
            $table->text('immediate_action')->nullable();
            $table->string('risk_level', 20)->default('Medium');
            $table->string('status', 20)->default('reported')->index();
            $table->foreignId('handler_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('referred_to')->nullable();
            $table->date('next_review_date')->nullable();
            $table->text('outcome')->nullable();
            $table->timestamp('closed_at')->nullable();
            $table->timestamps();
        });

        Schema::create('safeguarding_case_notes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('safeguarding_case_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->text('note')->nullable();
            $table->string('status_from', 20)->nullable();
            $table->string('status_to', 20)->nullable();
            $table->timestamps();
        });

        Schema::create('cleaning_tasks', function (Blueprint $table) {
            $table->id();
            $table->string('area');
            $table->string('task');
            $table->text('instructions')->nullable();
            $table->string('days', 20);
            $table->foreignId('assigned_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->boolean('is_active')->default(true);
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('cleaning_checks', function (Blueprint $table) {
            $table->id();
            $table->foreignId('cleaning_task_id')->constrained()->cascadeOnDelete();
            $table->date('check_date');
            $table->string('status', 10);
            $table->string('note', 500)->nullable();
            $table->foreignId('done_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->unique(['cleaning_task_id', 'check_date']);
        });

        $now = now();
        foreach (self::ROLES as $slug => [$name, $description]) {
            if (! DB::table('roles')->where('slug', $slug)->exists()) {
                $row = ['slug' => $slug, 'name' => $name, 'created_at' => $now, 'updated_at' => $now];
                if (Schema::hasColumn('roles', 'description')) {
                    $row['description'] = $description;
                }
                if (Schema::hasColumn('roles', 'is_system')) {
                    $row['is_system'] = true;
                }
                DB::table('roles')->insert($row);
            }
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('cleaning_checks');
        Schema::dropIfExists('cleaning_tasks');
        Schema::dropIfExists('safeguarding_case_notes');
        Schema::dropIfExists('safeguarding_cases');
        DB::table('roles')->whereIn('slug', array_keys(self::ROLES))->delete();
    }
};
