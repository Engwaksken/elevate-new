<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Who added a lesson. Participants only see lessons added by instructors of their
 * own branch (or by staff with no branch). Existing lessons have no author and stay
 * visible to everyone.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('lessons', 'created_by')) {
            Schema::table('lessons', function (Blueprint $t) {
                $t->unsignedBigInteger('created_by')->nullable()->after('cohort_id')->index();
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('lessons', 'created_by')) {
            Schema::table('lessons', function (Blueprint $t) {
                $t->dropIndex(['created_by']);
                $t->dropColumn('created_by');
            });
        }
    }
};
