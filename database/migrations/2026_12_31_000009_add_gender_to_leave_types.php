<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Who can take a leave type: blank = everyone, otherwise female or male staff only.
 * Maternity and paternity leave are set here; HR can change any type in Leave Settings.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('leave_types', 'gender')) {
            Schema::table('leave_types', function (Blueprint $table) {
                $table->string('gender', 20)->nullable()->after('default_days');
            });
        }

        foreach (['maternity' => 'female', 'paternity' => 'male'] as $word => $gender) {
            DB::table('leave_types')
                ->where(fn ($q) => $q->where('code', 'like', $word.'%')->orWhere('name', 'like', $word.'%'))
                ->update(['gender' => $gender]);
        }
    }

    public function down(): void
    {
        Schema::table('leave_types', fn (Blueprint $table) => $table->dropColumn('gender'));
    }
};
