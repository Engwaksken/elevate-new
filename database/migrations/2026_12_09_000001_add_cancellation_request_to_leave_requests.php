<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Staff can ask HR to cancel leave that has already been approved. The
 * request stays approved until HR accepts (status becomes "cancelled" and the
 * days go back to the balance) or declines (the request fields are cleared).
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('leave_requests') || Schema::hasColumn('leave_requests', 'cancellation_requested_at')) {
            return;
        }

        Schema::table('leave_requests', function (Blueprint $table) {
            $table->timestamp('cancellation_requested_at')->nullable();
            $table->text('cancellation_reason')->nullable();
        });
    }

    public function down(): void
    {
        if (Schema::hasTable('leave_requests') && Schema::hasColumn('leave_requests', 'cancellation_requested_at')) {
            Schema::table('leave_requests', function (Blueprint $table) {
                $table->dropColumn(['cancellation_requested_at', 'cancellation_reason']);
            });
        }
    }
};
