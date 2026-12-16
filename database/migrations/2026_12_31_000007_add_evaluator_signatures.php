<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Evaluators sign their score sheet; once all have signed, the evaluation report is announced. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('procurement_evaluators', function (Blueprint $table) {
            $table->string('signature_path')->nullable();
            $table->timestamp('signed_at')->nullable();
        });
        Schema::table('procurement_evaluations', fn (Blueprint $table) => $table->timestamp('report_ready_at')->nullable());
    }

    public function down(): void
    {
        Schema::table('procurement_evaluations', fn (Blueprint $table) => $table->dropColumn('report_ready_at'));
        Schema::table('procurement_evaluators', fn (Blueprint $table) => $table->dropColumn(['signature_path', 'signed_at']));
    }
};
