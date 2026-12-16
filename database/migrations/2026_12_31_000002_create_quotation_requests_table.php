<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Requests for quotation emailed to suppliers: one row per supplier, updated when it is sent again. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('quotation_requests', function (Blueprint $table) {
            $table->id();
            $table->foreignId('purchase_request_id')->constrained()->cascadeOnDelete();
            $table->foreignId('supplier_id')->constrained()->cascadeOnDelete();
            $table->date('due_date');
            $table->text('message')->nullable();
            $table->string('sent_to', 190);
            $table->timestamp('sent_at');
            $table->foreignId('sent_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->unique(['purchase_request_id', 'supplier_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('quotation_requests');
    }
};
