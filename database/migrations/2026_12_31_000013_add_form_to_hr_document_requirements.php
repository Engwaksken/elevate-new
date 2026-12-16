<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** HR can attach a PDF form to a required document; staff sign it on screen instead of uploading their own. */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasColumn('hr_document_requirements', 'form_path')) {
            return;
        }
        Schema::table('hr_document_requirements', function (Blueprint $table) {
            $table->string('form_path', 500)->nullable()->after('description');
            $table->string('form_name')->nullable()->after('form_path');
        });
    }

    public function down(): void
    {
        Schema::table('hr_document_requirements', fn (Blueprint $table) => $table->dropColumn(['form_path', 'form_name']));
    }
};
