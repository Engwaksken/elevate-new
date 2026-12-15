<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * WITU finance documents:
 * - concept notes (sections, field-activity schedule, budget) with approval;
 * - requisitions gain project/donor/ledger codes, the concept note they come
 *   from and a separate approval step (prepared -> reviewed -> approved);
 * - payment acknowledgement forms that finance checks against advances.
 */
return new class extends Migration
{
    private const PERMISSIONS = ['concept_notes.approve' => 'Concept Notes Approve'];

    private const GRANTS = [
        'executive-director' => ['concept_notes.approve'],
        'programs-lead' => ['concept_notes.approve'],
        'operations-lead' => ['concept_notes.approve'],
    ];

    public function up(): void
    {
        // Leftovers of a failed earlier attempt (MySQL cannot roll back schema changes).
        Schema::disableForeignKeyConstraints();
        try {
            if (Schema::hasColumn('finance_requisitions', 'concept_note_id')) {
                foreach (['concept_note_id', 'approved_by'] as $column) {
                    try {
                        Schema::table('finance_requisitions', fn (Blueprint $table) => $table->dropForeign([$column]));
                    } catch (\Throwable) {
                        // no foreign key was created
                    }
                }
                Schema::table('finance_requisitions', fn (Blueprint $table) => $table->dropColumn(array_values(array_filter(
                    ['project_code', 'donor_code', 'gl_code', 'concept_note_id', 'approved_by', 'approved_at'],
                    fn ($c) => Schema::hasColumn('finance_requisitions', $c)
                ))));
            }
            foreach (['payment_acknowledgements', 'concept_note_budget_items', 'concept_note_schedule_items', 'concept_notes'] as $table) {
                Schema::dropIfExists($table);
            }
        } finally {
            Schema::enableForeignKeyConstraints();
        }

        Schema::create('concept_notes', function (Blueprint $table) {
            $table->id();
            $table->string('reference_number')->unique();
            $table->string('title');
            $table->string('location')->nullable();
            $table->date('start_date')->nullable();
            $table->date('end_date')->nullable();
            $table->foreignId('activity_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('author_user_id')->constrained('users')->cascadeOnDelete();
            $table->json('sections')->nullable();
            $table->string('currency', 3)->default('UGX');
            $table->decimal('total_amount', 15, 2)->default(0);
            $table->string('status')->default('draft'); // draft, submitted, approved, returned
            $table->timestamp('submitted_at')->nullable();
            $table->foreignId('reviewed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('reviewed_at')->nullable();
            $table->text('review_notes')->nullable();
            $table->timestamps();
        });

        Schema::create('concept_note_schedule_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('concept_note_id')->constrained()->cascadeOnDelete();
            $table->date('date')->nullable();
            $table->string('activity');
            $table->string('location')->nullable();
            $table->text('focus')->nullable();
            $table->unsignedInteger('position')->default(0);
            $table->timestamps();
        });

        Schema::create('concept_note_budget_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('concept_note_id')->constrained()->cascadeOnDelete();
            $table->string('item');
            $table->decimal('days', 10, 2)->default(1);
            $table->decimal('rate', 15, 2)->default(0);
            $table->decimal('quantity', 10, 2)->default(1);
            $table->decimal('amount', 15, 2)->default(0);
            $table->string('remarks')->nullable();
            $table->unsignedInteger('position')->default(0);
            $table->timestamps();
        });

        Schema::table('finance_requisitions', function (Blueprint $table) {
            $table->string('project_code')->nullable()->after('requisition_number');
            $table->string('donor_code')->nullable()->after('project_code');
            $table->string('gl_code')->nullable()->after('donor_code');
            $table->foreignId('concept_note_id')->nullable()->after('budget_line_id')->constrained()->nullOnDelete();
            $table->foreignId('approved_by')->nullable()->after('reviewed_at')->constrained('users')->nullOnDelete();
            $table->timestamp('approved_at')->nullable()->after('approved_by');
        });

        // Until now one decision did both review and approval.
        DB::table('finance_requisitions')->whereIn('status', ['approved', 'paid'])->whereNotNull('reviewed_by')
            ->update(['approved_by' => DB::raw('reviewed_by'), 'approved_at' => DB::raw('reviewed_at')]);

        Schema::create('payment_acknowledgements', function (Blueprint $table) {
            $table->id();
            $table->string('reference_number')->unique();
            $table->foreignId('finance_requisition_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('payment_voucher_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('activity_id')->nullable()->constrained()->nullOnDelete();
            $table->string('event_name');
            $table->string('location')->nullable();
            $table->date('event_date')->nullable();
            $table->string('payee_name');
            $table->string('payee_address')->nullable();
            $table->string('payee_phone')->nullable();
            $table->json('items')->nullable();
            $table->decimal('amount', 15, 2)->default(0);
            $table->string('currency', 3)->default('UGX');
            $table->string('payer_name')->nullable();
            $table->date('paid_on')->nullable();
            $table->string('signed_document_path')->nullable();
            $table->string('status')->default('pending'); // pending, received, verified, queried
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('checked_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('checked_at')->nullable();
            $table->text('check_notes')->nullable();
            $table->timestamps();
        });

        $now = now();
        foreach (self::PERMISSIONS as $slug => $name) {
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
    }

    public function down(): void
    {
        Schema::dropIfExists('payment_acknowledgements');
        Schema::table('finance_requisitions', function (Blueprint $table) {
            $table->dropConstrainedForeignId('concept_note_id');
            $table->dropConstrainedForeignId('approved_by');
            $table->dropColumn(['project_code', 'donor_code', 'gl_code', 'approved_at']);
        });
        Schema::dropIfExists('concept_note_budget_items');
        Schema::dropIfExists('concept_note_schedule_items');
        Schema::dropIfExists('concept_notes');
        DB::table('permissions')->whereIn('slug', array_keys(self::PERMISSIONS))->delete();
    }
};
