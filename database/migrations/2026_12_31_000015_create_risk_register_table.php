<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** The risk register (the older, unused `risks` table is left as it is): risks staff record themselves, each with an owner, a plan and a review date. */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('risk_register')) {
            return;
        }
        Schema::create('risk_register', function (Blueprint $table) {
            $table->id();
            $table->string('reference', 20)->unique();
            $table->string('title');
            $table->text('description')->nullable();
            $table->string('category', 60);
            $table->unsignedTinyInteger('likelihood');
            $table->unsignedTinyInteger('impact');
            $table->foreignId('owner_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->text('plan');
            $table->text('progress')->nullable();
            $table->date('review_date');
            $table->string('status', 20)->default('open')->index(); // open | treating | accepted | closed
            $table->timestamp('closed_at')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('risk_register');
    }
};
