<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * A goal can be tied to one of the participant's courses; its progress then
 * follows her course completion automatically.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('participant_goals') || Schema::hasColumn('participant_goals', 'course_id')) {
            return;
        }

        Schema::table('participant_goals', function (Blueprint $table) {
            $table->foreignId('course_id')->nullable()->after('mentor_match_id')
                ->constrained('courses')->nullOnDelete();
        });
    }

    public function down(): void
    {
        if (Schema::hasTable('participant_goals') && Schema::hasColumn('participant_goals', 'course_id')) {
            Schema::table('participant_goals', function (Blueprint $table) {
                $table->dropConstrainedForeignId('course_id');
            });
        }
    }
};
