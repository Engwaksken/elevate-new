<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Supplier contract for an awarded quotation: one per purchase request. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('procurement_contracts', function (Blueprint $table) {
            $table->id();
            $table->string('contract_number')->unique();
            $table->foreignId('purchase_request_id')->unique()->constrained()->cascadeOnDelete();
            $table->foreignId('quotation_id')->constrained()->cascadeOnDelete();
            $table->date('contract_date');
            $table->date('delivery_date');
            $table->string('delivery_place', 255);
            $table->text('payment_terms');
            $table->text('terms');
            $table->string('signatory_name', 190);
            $table->string('signatory_title', 190)->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('sent_at')->nullable();
            $table->string('sent_to', 190)->nullable();
            $table->date('signed_on')->nullable();
            $table->string('signed_document_path')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('procurement_contracts');
    }
};
