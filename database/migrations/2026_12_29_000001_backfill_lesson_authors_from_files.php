<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Lessons added before authors were recorded: take the author from whoever uploaded
 * the lesson's first file, so a branch instructor's older lessons are limited to
 * their branch too. Lessons without files keep no author (visible to every branch).
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('lessons', 'created_by') || ! Schema::hasTable('learning_files') || ! Schema::hasColumn('learning_files', 'uploaded_by')) {
            return;
        }

        DB::table('learning_files')
            ->whereNotNull('lesson_id')
            ->whereNotNull('uploaded_by')
            ->whereIn('lesson_id', DB::table('lessons')->whereNull('created_by')->select('id'))
            ->orderBy('id')
            ->get(['lesson_id', 'uploaded_by'])
            ->unique('lesson_id')
            ->each(function ($file) {
                if (DB::table('users')->where('id', $file->uploaded_by)->where('user_type', 'staff')->exists()) {
                    DB::table('lessons')->where('id', $file->lesson_id)->whereNull('created_by')
                        ->update(['created_by' => $file->uploaded_by]);
                }
            });
    }

    public function down(): void
    {
        // Authors filled in here cannot be told apart from recorded ones; nothing to undo.
    }
};
