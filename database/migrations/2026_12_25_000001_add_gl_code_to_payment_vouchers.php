<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** The GL code(s) a payment voucher is posted to (from the GL Codes list, or typed). */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('payment_vouchers', 'gl_code')) {
            Schema::table('payment_vouchers', function (Blueprint $table) {
                $table->string('gl_code', 100)->nullable()->after('budget_line_id');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('payment_vouchers', 'gl_code')) {
            Schema::table('payment_vouchers', fn (Blueprint $table) => $table->dropColumn('gl_code'));
        }
    }
};
