<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Tasks can start and be due at a time of day; imported tasks keep their monday.com item id. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('tasks', function (Blueprint $table) {
            if (! Schema::hasColumn('tasks', 'start_time')) {
                $table->time('start_time')->nullable()->after('start_date');
            }
            if (! Schema::hasColumn('tasks', 'due_time')) {
                $table->time('due_time')->nullable()->after('due_date');
            }
            if (! Schema::hasColumn('tasks', 'external_ref')) {
                $table->string('external_ref', 60)->nullable()->index();
            }
        });
    }

    public function down(): void
    {
        Schema::table('tasks', function (Blueprint $table) {
            $table->dropIndex(['external_ref']);
        });
        Schema::table('tasks', function (Blueprint $table) {
            $table->dropColumn(['start_time', 'due_time', 'external_ref']);
        });
    }
};
