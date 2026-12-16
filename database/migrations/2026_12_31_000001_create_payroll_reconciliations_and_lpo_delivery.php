<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * - Payroll: HR prepares a monthly run (payroll.prepare) and sends it to finance,
 *   who accept it onto a payment voucher.
 * - Monthly bank reconciliations, with the account each voucher was paid from.
 * - When and where a purchase order (LPO) was emailed to the supplier.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('payroll_runs')) {
            Schema::create('payroll_runs', function (Blueprint $table) {
                $table->id();
                $table->string('reference')->unique();
                $table->string('period', 7); // YYYY-MM
                $table->string('currency', 3)->default('UGX');
                $table->string('status')->default('draft'); // draft, returned, submitted, accepted, paid
                $table->text('notes')->nullable();
                $table->text('finance_notes')->nullable();
                $table->foreignId('prepared_by')->nullable()->constrained('users')->nullOnDelete();
                $table->timestamp('submitted_at')->nullable();
                $table->foreignId('reviewed_by')->nullable()->constrained('users')->nullOnDelete();
                $table->timestamp('reviewed_at')->nullable();
                $table->timestamps();
                $table->unique(['period', 'currency']);
            });
        }

        if (! Schema::hasTable('payroll_items')) {
            Schema::create('payroll_items', function (Blueprint $table) {
                $table->id();
                $table->foreignId('payroll_run_id')->constrained()->cascadeOnDelete();
                $table->foreignId('employee_id')->nullable()->constrained()->nullOnDelete();
                $table->string('employee_name'); // kept as paid, even if the employee record goes
                $table->string('employee_number')->nullable();
                $table->string('job_title')->nullable();
                $table->decimal('basic_salary', 15, 2)->default(0);
                $table->decimal('allowances', 15, 2)->default(0);
                $table->boolean('statutory_auto')->default(true);
                $table->decimal('paye', 15, 2)->default(0);
                $table->decimal('nssf_employee', 15, 2)->default(0);
                $table->decimal('nssf_employer', 15, 2)->default(0);
                $table->decimal('other_deductions', 15, 2)->default(0);
                $table->decimal('net_pay', 15, 2)->default(0);
                $table->string('notes', 500)->nullable();
                $table->timestamps();
                $table->unique(['payroll_run_id', 'employee_id']);
            });
        }

        if (! Schema::hasTable('bank_reconciliations')) {
            Schema::create('bank_reconciliations', function (Blueprint $table) {
                $table->id();
                $table->string('period', 7);
                $table->string('account_name', 120);
                $table->string('currency', 3)->default('UGX');
                $table->decimal('opening_balance', 15, 2)->default(0);
                $table->decimal('receipts', 15, 2)->default(0);
                $table->decimal('bank_charges', 15, 2)->default(0);
                $table->decimal('deposits_in_transit', 15, 2)->default(0);
                $table->decimal('statement_balance', 15, 2)->default(0);
                $table->text('notes')->nullable();
                $table->string('status')->default('draft'); // draft, completed
                $table->json('snapshot')->nullable(); // figures as signed off
                $table->foreignId('prepared_by')->nullable()->constrained('users')->nullOnDelete();
                $table->foreignId('completed_by')->nullable()->constrained('users')->nullOnDelete();
                $table->timestamp('completed_at')->nullable();
                $table->timestamps();
                $table->unique(['period', 'account_name', 'currency'], 'bank_recon_period_account_unique');
            });
        }

        if (! Schema::hasColumn('payment_vouchers', 'payroll_run_id')) {
            Schema::table('payment_vouchers', fn (Blueprint $t) => $t->foreignId('payroll_run_id')->nullable()->constrained()->nullOnDelete());
        }
        if (! Schema::hasColumn('payment_vouchers', 'paid_from_account')) {
            Schema::table('payment_vouchers', fn (Blueprint $t) => $t->string('paid_from_account', 120)->nullable());
        }
        if (! Schema::hasColumn('payment_vouchers', 'bank_reconciliation_id')) {
            Schema::table('payment_vouchers', fn (Blueprint $t) => $t->foreignId('bank_reconciliation_id')->nullable()->constrained()->nullOnDelete());
        }

        if (! Schema::hasColumn('purchase_orders', 'sent_at')) {
            Schema::table('purchase_orders', function (Blueprint $t) {
                $t->timestamp('sent_at')->nullable();
                $t->string('sent_to')->nullable();
                $t->foreignId('sent_by')->nullable()->constrained('users')->nullOnDelete();
            });
        }

        $now = now();
        if (! DB::table('permissions')->where('slug', 'payroll.prepare')->exists()) {
            DB::table('permissions')->insert(['slug' => 'payroll.prepare', 'name' => 'Payroll Prepare', 'module' => 'payroll', 'created_at' => $now, 'updated_at' => $now]);
        }
        $permissionId = DB::table('permissions')->where('slug', 'payroll.prepare')->value('id');
        $roleId = DB::table('roles')->where('slug', 'hr')->value('id');
        if ($roleId) {
            DB::table('permission_role')->insertOrIgnore(['permission_id' => $permissionId, 'role_id' => $roleId, 'created_at' => $now, 'updated_at' => $now]);
        }
    }

    public function down(): void
    {
        Schema::table('purchase_orders', function (Blueprint $t) {
            $t->dropConstrainedForeignId('sent_by');
            $t->dropColumn(['sent_at', 'sent_to']);
        });
        Schema::table('payment_vouchers', function (Blueprint $t) {
            $t->dropConstrainedForeignId('payroll_run_id');
            $t->dropConstrainedForeignId('bank_reconciliation_id');
            $t->dropColumn('paid_from_account');
        });
        Schema::dropIfExists('bank_reconciliations');
        Schema::dropIfExists('payroll_items');
        Schema::dropIfExists('payroll_runs');
        $id = DB::table('permissions')->where('slug', 'payroll.prepare')->value('id');
        DB::table('permission_role')->where('permission_id', $id)->delete();
        DB::table('permissions')->where('id', $id)->delete();
    }
};
