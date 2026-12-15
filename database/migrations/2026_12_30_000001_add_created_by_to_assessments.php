<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Who set an assessment, so participants only see their own branch instructors'
 * assessments (or head office's). Older ones take the author from whoever uploaded
 * their brief files; the rest keep no author and stay visible to every branch.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('assessments', 'created_by')) {
            Schema::table('assessments', function (Blueprint $t) {
                $t->unsignedBigInteger('created_by')->nullable()->after('cohort_id')->index();
            });
        }

        if (! Schema::hasTable('learning_files') || ! Schema::hasColumn('learning_files', 'uploaded_by')) {
            return;
        }

        DB::table('learning_files')
            ->whereNotNull('assessment_id')
            ->whereNotNull('uploaded_by')
            ->whereIn('assessment_id', DB::table('assessments')->whereNull('created_by')->select('id'))
            ->orderBy('id')
            ->get(['assessment_id', 'uploaded_by'])
            ->unique('assessment_id')
            ->each(function ($file) {
                if (DB::table('users')->where('id', $file->uploaded_by)->where('user_type', 'staff')->exists()) {
                    DB::table('assessments')->where('id', $file->assessment_id)->whereNull('created_by')
                        ->update(['created_by' => $file->uploaded_by]);
                }
            });
    }

    public function down(): void
    {
        if (Schema::hasColumn('assessments', 'created_by')) {
            Schema::table('assessments', function (Blueprint $t) {
                $t->dropIndex(['created_by']);
                $t->dropColumn('created_by');
            });
        }
    }
};
