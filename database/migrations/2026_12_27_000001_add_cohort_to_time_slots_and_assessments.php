<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Timetable sessions and assessments can be for one cohort (group) only, like
 * lessons and announcements. Null = the whole course, so existing rows stay shared.
 */
return new class extends Migration
{
    public function up(): void
    {
        foreach (['course_time_slots', 'assessments'] as $table) {
            if (! Schema::hasColumn($table, 'cohort_id')) {
                Schema::table($table, function (Blueprint $t) {
                    $t->unsignedBigInteger('cohort_id')->nullable()->after('course_id')->index();
                });
            }
        }
    }

    public function down(): void
    {
        foreach (['course_time_slots', 'assessments'] as $table) {
            if (Schema::hasColumn($table, 'cohort_id')) {
                Schema::table($table, function (Blueprint $t) {
                    $t->dropIndex(['cohort_id']);
                    $t->dropColumn('cohort_id');
                });
            }
        }
    }
};
