<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * E-signatures (My Work → E-Signatures): a staff member sends a PDF to
 * reviewers and approvers, who sign it one after another. Every version of
 * the file is kept with its SHA-256 fingerprint, and every step is recorded
 * in an activity trail.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('signature_requests', function (Blueprint $table) {
            $table->id();
            $table->string('reference', 32)->unique();
            $table->string('title');
            $table->text('message')->nullable();
            $table->foreignId('sender_id')->constrained('users')->cascadeOnDelete();
            // in_progress, completed, declined, cancelled
            $table->string('status', 20)->default('in_progress')->index();
            $table->string('original_name');
            $table->string('original_path');
            $table->string('original_hash', 64);
            $table->string('current_path');
            $table->string('current_hash', 64);
            $table->unsignedInteger('current_version')->default(1);
            $table->date('due_date')->nullable();
            $table->timestamp('last_reminded_at')->nullable();
            $table->timestamp('completed_at')->nullable();
            $table->timestamp('closed_at')->nullable();
            $table->timestamps();
        });

        Schema::create('signature_request_recipients', function (Blueprint $table) {
            $table->id();
            $table->foreignId('signature_request_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            // signer (the sender signing their own document), reviewer, approver
            $table->string('role', 20);
            $table->unsignedSmallInteger('position');
            // waiting (not their turn yet), pending (their turn), signed, declined, skipped
            $table->string('status', 20)->default('waiting');
            $table->timestamp('notified_at')->nullable();
            $table->timestamp('viewed_at')->nullable();
            $table->timestamp('acted_at')->nullable();
            $table->text('comment')->nullable();
            $table->string('signature_path')->nullable();
            $table->unsignedInteger('signed_version')->nullable();
            $table->string('ip_address', 45)->nullable();
            $table->string('user_agent', 512)->nullable();
            $table->timestamps();

            $table->unique(['signature_request_id', 'user_id']);
            $table->index(['user_id', 'status']);
        });

        Schema::create('signature_request_versions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('signature_request_id')->constrained()->cascadeOnDelete();
            $table->unsignedInteger('version');
            $table->string('path');
            $table->string('hash', 64);
            $table->unsignedBigInteger('size');
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->unique(['signature_request_id', 'version']);
        });

        Schema::create('signature_request_events', function (Blueprint $table) {
            $table->id();
            $table->foreignId('signature_request_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            // created, sent, viewed, signed, declined, reminded, cancelled, completed
            $table->string('action', 20);
            $table->string('description');
            $table->string('document_hash', 64)->nullable();
            $table->string('ip_address', 45)->nullable();
            $table->string('user_agent', 512)->nullable();
            $table->timestamp('created_at')->nullable();
        });

        Schema::create('user_saved_signatures', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->unique()->constrained('users')->cascadeOnDelete();
            $table->string('image_path');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('user_saved_signatures');
        Schema::dropIfExists('signature_request_events');
        Schema::dropIfExists('signature_request_versions');
        Schema::dropIfExists('signature_request_recipients');
        Schema::dropIfExists('signature_requests');
    }
};
