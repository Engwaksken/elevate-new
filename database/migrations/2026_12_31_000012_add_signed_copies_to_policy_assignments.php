<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Policies go to every staff member, who signs and returns a copy for HR to
 * approve. acknowledged_at is when the person signed. Policies acknowledged
 * before this change count as approved, so nobody is asked twice.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasColumn('hr_policy_assignments', 'signed_path')) {
            return;
        }

        Schema::table('hr_policy_assignments', function (Blueprint $table) {
            // pending, submitted (waiting for HR), approved, returned
            $table->string('status', 20)->default('pending')->after('due_date')->index();
            $table->string('signed_path', 500)->nullable()->after('acknowledged_at');
            $table->string('signed_name')->nullable()->after('signed_path');
            $table->foreignId('reviewed_by')->nullable()->after('signed_name')->constrained('users')->nullOnDelete();
            $table->timestamp('reviewed_at')->nullable()->after('reviewed_by');
            $table->text('review_note')->nullable()->after('reviewed_at');
        });

        DB::table('hr_policy_assignments')->whereNotNull('acknowledged_at')->update(['status' => 'approved']);
    }

    public function down(): void
    {
        Schema::table('hr_policy_assignments', function (Blueprint $table) {
            $table->dropConstrainedForeignId('reviewed_by');
            $table->dropIndex(['status']);
            $table->dropColumn(['status', 'signed_path', 'signed_name', 'reviewed_at', 'review_note']);
        });
    }
};
