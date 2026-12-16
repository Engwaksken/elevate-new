<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Where the sender wants each person to sign: a list of boxes, each with a
 * page number and a position as fractions of the page (0 to 1, from the top
 * left as displayed). Blank = the person chooses where to sign.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('signature_request_recipients', 'signature_fields')) {
            Schema::table('signature_request_recipients', function (Blueprint $table) {
                $table->json('signature_fields')->nullable()->after('position');
            });
        }
    }

    public function down(): void
    {
        Schema::table('signature_request_recipients', fn (Blueprint $table) => $table->dropColumn('signature_fields'));
    }
};
