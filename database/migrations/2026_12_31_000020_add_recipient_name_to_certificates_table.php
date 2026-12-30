<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * The name printed when a certificate was first issued. Certificates brought
     * over from the old learning site can differ from the participant's profile.
     */
    public function up(): void
    {
        if (! Schema::hasColumn('certificates', 'recipient_name')) {
            Schema::table('certificates', fn (Blueprint $table) => $table->string('recipient_name')->nullable());
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('certificates', 'recipient_name')) {
            Schema::table('certificates', fn (Blueprint $table) => $table->dropColumn('recipient_name'));
        }
    }
};
