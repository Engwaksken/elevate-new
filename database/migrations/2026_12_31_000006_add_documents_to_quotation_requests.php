<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** RFQ files attached by procurement, as [{path, name}]. Suppliers asked together share the same files. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('quotation_requests', fn (Blueprint $table) => $table->json('documents')->nullable());
    }

    public function down(): void
    {
        Schema::table('quotation_requests', fn (Blueprint $table) => $table->dropColumn('documents'));
    }
};
