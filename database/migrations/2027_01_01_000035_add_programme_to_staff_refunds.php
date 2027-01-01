<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** A refund claim can name the programme it was for, with or without a project. */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('staff_refunds', 'programme_id')) {
            Schema::table('staff_refunds', function (Blueprint $table) {
                $table->foreignId('programme_id')->nullable()->constrained()->nullOnDelete();
            });
        }
    }

    public function down(): void
    {
        Schema::table('staff_refunds', function (Blueprint $table) {
            $table->dropConstrainedForeignId('programme_id');
        });
    }
};
