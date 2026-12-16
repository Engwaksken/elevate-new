<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Proof of payment sent to the supplier, and the receipt the supplier sends back. */
return new class extends Migration
{
    private const COLUMNS = ['proof_documents', 'proof_sent_at', 'proof_sent_to', 'receipt_documents', 'receipt_number', 'receipt_date', 'receipt_recorded_at', 'receipt_reminded_at', 'receipt_reminders'];

    public function up(): void
    {
        Schema::table('payment_vouchers', function (Blueprint $table) {
            $table->json('proof_documents')->nullable();
            $table->timestamp('proof_sent_at')->nullable();
            $table->string('proof_sent_to')->nullable();
            $table->json('receipt_documents')->nullable();
            $table->string('receipt_number', 100)->nullable();
            $table->date('receipt_date')->nullable();
            $table->timestamp('receipt_recorded_at')->nullable();
            $table->foreignId('receipt_recorded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('receipt_reminded_at')->nullable();
            $table->unsignedSmallInteger('receipt_reminders')->default(0);
        });
    }

    public function down(): void
    {
        Schema::table('payment_vouchers', fn (Blueprint $table) => $table->dropConstrainedForeignId('receipt_recorded_by'));
        Schema::table('payment_vouchers', fn (Blueprint $table) => $table->dropColumn(self::COLUMNS));
    }
};
