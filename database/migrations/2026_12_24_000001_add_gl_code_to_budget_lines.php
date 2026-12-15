<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Each budget line can carry the GL code it is charged to (from the GL Codes list). */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('budget_lines', 'gl_code')) {
            Schema::table('budget_lines', function (Blueprint $table) {
                $table->string('gl_code', 50)->nullable()->after('code');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('budget_lines', 'gl_code')) {
            Schema::table('budget_lines', fn (Blueprint $table) => $table->dropColumn('gl_code'));
        }
    }
};
