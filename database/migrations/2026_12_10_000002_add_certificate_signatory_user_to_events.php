<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
 * The staff member whose saved signature (from My Profile) is printed on an
 * event's certificates. Only that person can choose to sign with it.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('events') && ! Schema::hasColumn('events', 'certificate_signatory_user_id')) {
            Schema::table('events', function (Blueprint $table) {
                $table->foreignId('certificate_signatory_user_id')->nullable()->after('certificate_signatory_title')
                    ->constrained('users')->nullOnDelete();
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('events') && Schema::hasColumn('events', 'certificate_signatory_user_id')) {
            Schema::table('events', function (Blueprint $table) {
                $table->dropConstrainedForeignId('certificate_signatory_user_id');
            });
        }
    }
};
