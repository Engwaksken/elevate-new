<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Weekly meetings on chosen days: each date is its own meeting (its own minutes and room booking),
 * tied to the others by series_id. locks_calendar keeps the time of everyone invited free of other meetings.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('staff_meetings', function (Blueprint $table) {
            $table->string('series_id', 36)->nullable()->after('type')->index();
            $table->string('repeat_days', 20)->nullable()->after('series_id');
            $table->date('repeat_until')->nullable()->after('repeat_days');
            $table->boolean('locks_calendar')->default(false)->after('repeat_until');
        });
    }

    public function down(): void
    {
        Schema::table('staff_meetings', function (Blueprint $table) {
            $table->dropIndex(['series_id']);
            $table->dropColumn(['series_id', 'repeat_days', 'repeat_until', 'locks_calendar']);
        });
    }
};
