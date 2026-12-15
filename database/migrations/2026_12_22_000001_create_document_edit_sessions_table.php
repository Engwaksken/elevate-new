<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * "Open in desktop app": a private, expiring WebDAV link per person and file, so
 * Word, Excel or PowerPoint can open a library file and save straight back to it.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::dropIfExists('document_edit_sessions'); // leftover of a failed earlier attempt

        Schema::create('document_edit_sessions', function (Blueprint $table) {
            $table->id();
            $table->string('token_hash', 64)->unique();
            $table->foreignId('document_file_id')->constrained('document_files')->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('lock_token', 80)->nullable();
            $table->dateTime('locked_until')->nullable();
            $table->unsignedInteger('saves')->default(0);
            $table->unsignedInteger('last_version')->nullable();
            $table->dateTime('last_saved_at')->nullable();
            // dateTime, not timestamp: MySQL without explicit_defaults_for_timestamp gives a
            // NOT NULL timestamp an invalid zero default and refuses the table.
            $table->dateTime('expires_at');
            $table->timestamps();
            $table->index(['document_file_id', 'locked_until']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('document_edit_sessions');
    }
};
