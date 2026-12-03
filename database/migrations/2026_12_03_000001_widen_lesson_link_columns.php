<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Lesson video / external links were VARCHAR(255): Teams, SharePoint, OneDrive and
 * Drive recording links are often longer, so saving them failed with a database error.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('lessons', function (Blueprint $table) {
            $table->text('video_url')->nullable()->change();
            $table->text('external_url')->nullable()->change();
        });
    }

    public function down(): void
    {
        Schema::table('lessons', function (Blueprint $table) {
            $table->string('video_url')->nullable()->change();
            $table->string('external_url')->nullable()->change();
        });
    }
};
