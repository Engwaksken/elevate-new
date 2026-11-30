<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Event certificates sent by staff:
 * - event_staff: users assigned to an event who may upload its certificate
 *   template and send certificates (admins always can);
 * - delivery and download tracking on event_certificates.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('event_staff')) {
            Schema::create('event_staff', function (Blueprint $table) {
                $table->id();
                $table->foreignId('event_id')->constrained()->cascadeOnDelete();
                $table->foreignId('user_id')->constrained()->cascadeOnDelete();
                $table->foreignId('assigned_by')->nullable()->constrained('users')->nullOnDelete();
                $table->timestamps();
                $table->unique(['event_id', 'user_id']);
            });
        }

        Schema::table('event_certificates', function (Blueprint $table) {
            if (! Schema::hasColumn('event_certificates', 'sent_at')) {
                $table->timestamp('sent_at')->nullable();
                $table->foreignId('sent_by')->nullable()->constrained('users')->nullOnDelete();
                $table->unsignedInteger('send_count')->default(0);
                $table->string('email_status', 20)->nullable();
                $table->text('email_error')->nullable();
                $table->unsignedInteger('download_count')->default(0);
                $table->timestamp('first_downloaded_at')->nullable();
                $table->timestamp('last_downloaded_at')->nullable();
            }
        });
    }

    public function down(): void
    {
        Schema::table('event_certificates', function (Blueprint $table) {
            if (Schema::hasColumn('event_certificates', 'sent_at')) {
                $table->dropConstrainedForeignId('sent_by');
                $table->dropColumn(['sent_at', 'send_count', 'email_status', 'email_error', 'download_count', 'first_downloaded_at', 'last_downloaded_at']);
            }
        });

        Schema::dropIfExists('event_staff');
    }
};
