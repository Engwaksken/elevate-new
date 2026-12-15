<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * The user editor used to save a participant's enrolled courses as "courses
 * taught" too. Participants are enrolled, never instructors: remove those rows.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::table('course_instructors')
            ->whereIn('user_id', DB::table('users')->where('user_type', 'participant')->select('id'))
            ->delete();
    }

    public function down(): void
    {
        // Not restored: the rows were never meaningful.
    }
};
