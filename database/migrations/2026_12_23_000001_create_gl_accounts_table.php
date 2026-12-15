<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * General ledger (GL) codes finance manages and staff pick from on
 * requisitions. Requisitions keep storing the code as text (gl_code).
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('gl_accounts')) {
            return;
        }
        Schema::create('gl_accounts', function (Blueprint $table) {
            $table->id();
            $table->string('code', 50)->unique();
            $table->string('name', 190);
            $table->string('category', 100)->nullable();
            $table->text('description')->nullable();
            $table->boolean('is_active')->default(true)->index();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('gl_accounts');
    }
};
