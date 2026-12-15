<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * - Supplier pre-qualification (who approved it and until when).
 * - Quotation evaluation committees: a form of weighted criteria, invited
 *   staff evaluators and their scores per quotation.
 * - Finance: budget lines for every activity, requisitions and payment
 *   vouchers, all linked back to a budget line.
 * - finance.view / finance.manage / finance.approve permissions.
 */
return new class extends Migration
{
    private const FINANCE_PERMISSIONS = [
        'finance.view' => 'Finance View',
        'finance.manage' => 'Finance Manage',
        'finance.approve' => 'Finance Approve',
    ];

    /** Default finance grants (adds links only). */
    private const GRANTS = [
        'finance' => ['finance.view', 'finance.manage', 'finance.approve'],
        'executive-director' => ['finance.view', 'finance.approve'],
        'operations-lead' => ['finance.view'],
        'procurement-officer' => ['finance.view'],
    ];

    public function up(): void
    {
        $this->removePartialRun();

        Schema::table('suppliers', function (Blueprint $table) {
            if (! Schema::hasColumn('suppliers', 'prequalified_at')) {
                $table->timestamp('prequalified_at')->nullable()->after('status');
                $table->date('prequalification_expires_on')->nullable()->after('prequalified_at');
                $table->foreignId('prequalified_by')->nullable()->after('prequalification_expires_on')->constrained('users')->nullOnDelete();
                $table->text('prequalification_notes')->nullable()->after('prequalified_by');
            }
        });

        Schema::create('procurement_evaluations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('purchase_request_id')->unique()->constrained()->cascadeOnDelete();
            $table->string('title');
            $table->text('instructions')->nullable();
            $table->date('due_date')->nullable();
            $table->string('status')->default('draft'); // draft, open, closed, awarded
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('opened_at')->nullable();
            $table->timestamp('closed_at')->nullable();
            $table->foreignId('awarded_quotation_id')->nullable()->constrained('quotations')->nullOnDelete();
            $table->text('award_justification')->nullable();
            $table->foreignId('awarded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('awarded_at')->nullable();
            $table->timestamps();
        });

        Schema::create('procurement_evaluation_criteria', function (Blueprint $table) {
            $table->id();
            // MySQL caps identifiers at 64 characters: name the long foreign keys explicitly.
            $table->foreignId('procurement_evaluation_id')->constrained('procurement_evaluations', 'id', 'proc_eval_criteria_evaluation_fk')->cascadeOnDelete();
            $table->string('name');
            $table->text('description')->nullable();
            $table->decimal('weight', 5, 2); // share of the total, all criteria add up to 100
            $table->unsignedSmallInteger('position')->default(0);
            $table->timestamps();
        });

        Schema::create('procurement_evaluators', function (Blueprint $table) {
            $table->id();
            $table->foreignId('procurement_evaluation_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->timestamp('invited_at')->nullable();
            $table->boolean('no_conflict_declared')->default(false);
            $table->foreignId('recommended_quotation_id')->nullable()->constrained('quotations')->nullOnDelete();
            $table->text('comments')->nullable();
            $table->timestamp('submitted_at')->nullable();
            $table->timestamps();
            $table->unique(['procurement_evaluation_id', 'user_id']);
        });

        Schema::create('procurement_evaluation_scores', function (Blueprint $table) {
            $table->id();
            $table->foreignId('procurement_evaluator_id')->constrained()->cascadeOnDelete();
            $table->foreignId('quotation_id')->constrained()->cascadeOnDelete();
            $table->foreignId('procurement_evaluation_criterion_id')->constrained('procurement_evaluation_criteria', 'id', 'proc_eval_scores_criterion_fk')->cascadeOnDelete();
            $table->decimal('score', 5, 2); // 0-100 for this criterion
            $table->text('comment')->nullable();
            $table->timestamps();
            $table->unique(['procurement_evaluator_id', 'quotation_id', 'procurement_evaluation_criterion_id'], 'procurement_score_unique');
        });

        Schema::create('budget_lines', function (Blueprint $table) {
            $table->id();
            $table->foreignId('activity_id')->constrained()->cascadeOnDelete();
            $table->string('code')->nullable();
            $table->string('description');
            $table->string('category')->nullable();
            $table->string('unit')->nullable();
            $table->decimal('quantity', 12, 2)->default(1);
            $table->decimal('unit_cost', 15, 2)->default(0);
            $table->decimal('frequency', 8, 2)->default(1);
            $table->decimal('amount', 15, 2)->default(0);
            $table->string('currency', 3)->default('UGX');
            $table->string('funding_source')->nullable();
            $table->text('notes')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::table('purchase_requests', function (Blueprint $table) {
            if (! Schema::hasColumn('purchase_requests', 'budget_line_id')) {
                $table->foreignId('budget_line_id')->nullable()->after('activity_id')->constrained()->nullOnDelete();
            }
        });

        Schema::create('finance_requisitions', function (Blueprint $table) {
            $table->id();
            $table->string('requisition_number')->unique();
            $table->foreignId('requester_user_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('activity_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('budget_line_id')->nullable()->constrained()->nullOnDelete();
            $table->string('type')->default('payment'); // payment, cash_advance, reimbursement
            $table->text('purpose');
            $table->string('payee_name')->nullable();
            $table->date('needed_by')->nullable();
            $table->decimal('amount', 15, 2)->default(0);
            $table->string('currency', 3)->default('UGX');
            $table->string('status')->default('draft'); // draft, submitted, approved, rejected, paid
            $table->foreignId('reviewed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('reviewed_at')->nullable();
            $table->text('review_notes')->nullable();
            $table->timestamp('submitted_at')->nullable();
            $table->timestamps();
        });

        Schema::create('finance_requisition_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('finance_requisition_id')->constrained()->cascadeOnDelete();
            $table->string('description');
            $table->decimal('quantity', 12, 2)->default(1);
            $table->decimal('unit_cost', 15, 2)->default(0);
            $table->decimal('amount', 15, 2)->default(0);
            $table->timestamps();
        });

        Schema::create('payment_vouchers', function (Blueprint $table) {
            $table->id();
            $table->string('voucher_number')->unique();
            $table->string('payee_type')->default('supplier'); // supplier, staff, other
            $table->foreignId('supplier_id')->nullable()->constrained()->nullOnDelete();
            $table->string('payee_name');
            $table->foreignId('finance_requisition_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('purchase_order_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('activity_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('budget_line_id')->nullable()->constrained()->nullOnDelete();
            $table->text('description');
            $table->decimal('amount', 15, 2);
            $table->string('currency', 3)->default('UGX');
            $table->string('payment_method')->default('bank_transfer');
            $table->string('payment_reference')->nullable();
            $table->date('voucher_date');
            $table->string('status')->default('draft'); // draft, approved, paid, cancelled
            $table->foreignId('prepared_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('approved_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('approved_at')->nullable();
            $table->foreignId('paid_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('paid_at')->nullable();
            $table->text('notes')->nullable();
            $table->timestamps();
        });

        $now = now();
        foreach (self::FINANCE_PERMISSIONS as $slug => $name) {
            if (! DB::table('permissions')->where('slug', $slug)->exists()) {
                DB::table('permissions')->insert(['slug' => $slug, 'name' => $name, 'module' => 'finance', 'created_at' => $now, 'updated_at' => $now]);
            }
        }
        foreach (self::GRANTS as $roleSlug => $permissionSlugs) {
            $roleId = DB::table('roles')->where('slug', $roleSlug)->value('id');
            if (! $roleId) {
                continue;
            }
            foreach (DB::table('permissions')->whereIn('slug', $permissionSlugs)->pluck('id') as $permissionId) {
                DB::table('permission_role')->insertOrIgnore(['permission_id' => $permissionId, 'role_id' => $roleId, 'created_at' => $now, 'updated_at' => $now]);
            }
        }

        // Suppliers approved before this change count as pre-qualified from their approval.
        DB::table('suppliers')->where('status', 'approved')->whereNull('prequalified_at')->update(['prequalified_at' => DB::raw('updated_at')]);
    }

    /**
     * MySQL cannot roll back schema changes, so a failed earlier attempt of this
     * migration can leave some of its tables behind. The migration is not
     * recorded as run, so anything it creates that already exists is a
     * leftover from that attempt (empty): remove it and start again.
     */
    private function removePartialRun(): void
    {
        Schema::disableForeignKeyConstraints();
        try {
            if (Schema::hasColumn('purchase_requests', 'budget_line_id')) {
                try {
                    Schema::table('purchase_requests', fn (Blueprint $table) => $table->dropForeign(['budget_line_id']));
                } catch (\Throwable) {
                    // no foreign key was created
                }
                Schema::table('purchase_requests', fn (Blueprint $table) => $table->dropColumn('budget_line_id'));
            }
            foreach (['payment_vouchers', 'finance_requisition_items', 'finance_requisitions', 'budget_lines', 'procurement_evaluation_scores', 'procurement_evaluators', 'procurement_evaluation_criteria', 'procurement_evaluations'] as $table) {
                Schema::dropIfExists($table);
            }
        } finally {
            Schema::enableForeignKeyConstraints();
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('payment_vouchers');
        Schema::dropIfExists('finance_requisition_items');
        Schema::dropIfExists('finance_requisitions');
        if (Schema::hasColumn('purchase_requests', 'budget_line_id')) {
            Schema::table('purchase_requests', function (Blueprint $table) {
                $table->dropConstrainedForeignId('budget_line_id');
            });
        }
        Schema::dropIfExists('budget_lines');
        Schema::dropIfExists('procurement_evaluation_scores');
        Schema::dropIfExists('procurement_evaluators');
        Schema::dropIfExists('procurement_evaluation_criteria');
        Schema::dropIfExists('procurement_evaluations');
        Schema::table('suppliers', function (Blueprint $table) {
            $table->dropConstrainedForeignId('prequalified_by');
            $table->dropColumn(['prequalified_at', 'prequalification_expires_on', 'prequalification_notes']);
        });
    }
};
