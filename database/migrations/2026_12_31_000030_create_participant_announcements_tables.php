<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** The email telling people imported from the old learning site how to get in, sent a few at a time. */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('participant_announcements')) {
            Schema::create('participant_announcements', function (Blueprint $table) {
                $table->id();
                $table->string('subject', 150);
                $table->text('body');
                $table->unsignedInteger('per_day')->default(250);
                $table->string('status', 20)->default('draft'); // draft, sending, paused, finished
                $table->string('paused_reason', 255)->nullable();
                $table->timestamp('tested_at')->nullable(); // cleared when the text changes
                $table->timestamp('last_run_at')->nullable();
                $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
                $table->timestamps();
            });
        }

        if (! Schema::hasTable('participant_announcement_sends')) {
            Schema::create('participant_announcement_sends', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('participant_announcement_id');
                $table->foreign('participant_announcement_id', 'announcement_sends_announcement_fk')->references('id')->on('participant_announcements')->cascadeOnDelete();
                $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
                $table->string('status', 20)->default('sending'); // sending, sent, failed
                $table->string('error', 255)->nullable();
                $table->timestamp('created_at')->nullable()->index();
                $table->unique(['participant_announcement_id', 'user_id'], 'announcement_sends_once');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('participant_announcement_sends');
        Schema::dropIfExists('participant_announcements');
    }
};
