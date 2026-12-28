<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Management actions keep the decision and the deliverable they serve; appraisal KPIs keep the period's target and accepted result. */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('operations_records', 'activity_id')) {
            Schema::table('operations_records', function (Blueprint $table) {
                $table->text('decision')->nullable();
                $table->foreignId('activity_id')->nullable()->constrained()->nullOnDelete();
            });
        }
        if (! Schema::hasColumn('appraisal_kpis', 'achieved_value')) {
            Schema::table('appraisal_kpis', function (Blueprint $table) {
                $table->decimal('target_value', 18, 2)->nullable(); // target of the appraisal period, from the monthly targets
                $table->decimal('achieved_value', 18, 2)->nullable(); // result of the period, from accepted weekly reports
            });
        }
    }

    public function down(): void
    {
        Schema::table('operations_records', function (Blueprint $table) {
            $table->dropConstrainedForeignId('activity_id');
            $table->dropColumn('decision');
        });
        Schema::table('appraisal_kpis', fn (Blueprint $table) => $table->dropColumn(['target_value', 'achieved_value']));
    }
};
