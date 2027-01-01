<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** The second and further files of a record. The first one stays in the record's own columns. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('record_files', function (Blueprint $table) {
            $table->id();
            $table->string('record_type', 100);
            $table->unsignedBigInteger('record_id');
            $table->string('path');
            $table->string('name');
            $table->timestamps();
            $table->index(['record_type', 'record_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('record_files');
    }
};
