<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Deleting an employee (or their user account) failed on MySQL with error 1452
 * when they had KPIs linked to a contract. Removing the contract clears
 * staff_kpis.employment_contract_id; because that column shared an index with
 * employee_id, MySQL checked employee_id again while the employee was already
 * on its way out. Keeping the contract out of that index avoids the check.
 */
return new class extends Migration
{
    public function up(): void
    {
        // The new index first: MySQL needs one on employee_id at all times for the foreign key.
        if (! Schema::hasIndex('staff_kpis', ['employee_id', 'status'])) {
            Schema::table('staff_kpis', fn (Blueprint $table) => $table->index(['employee_id', 'status']));
        }
        if (Schema::hasIndex('staff_kpis', ['employee_id', 'employment_contract_id', 'status'])) {
            Schema::table('staff_kpis', fn (Blueprint $table) => $table->dropIndex(['employee_id', 'employment_contract_id', 'status']));
        }
    }

    public function down(): void
    {
        Schema::table('staff_kpis', fn (Blueprint $table) => $table->index(['employee_id', 'employment_contract_id', 'status']));
        Schema::table('staff_kpis', fn (Blueprint $table) => $table->dropIndex(['employee_id', 'status']));
    }
};
