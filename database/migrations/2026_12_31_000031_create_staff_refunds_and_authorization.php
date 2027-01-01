<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Executive Director authorization:
 * - staff refunds (claims, expense lines, receipts and every check made on a receipt);
 * - the Accountant / Finance / Executive Director steps on purchase requests and concept notes;
 * - one unchangeable approval history and one confidential discussion for all three.
 *
 * Existing records are only given empty columns. authorization_required stays false for
 * them, so nothing already approved is ever shown as authorized by the Executive Director.
 */
return new class extends Migration
{
    private const SUBJECTS = ['purchase_requests', 'concept_notes'];

    private const USERS = ['finance_reviewed_by', 'finance_approved_by', 'authorized_by'];

    public function up(): void
    {
        $this->removePartialRun();

        foreach (self::SUBJECTS as $subject) {
            Schema::table($subject, function (Blueprint $table) use ($subject) {
                $table->boolean('authorization_required')->default(false);
                $this->authorizationColumns($table);
                if ($subject === 'purchase_requests') {
                    // The amount being authorized again when the awarded price is above the first authorization.
                    $table->decimal('authorization_amount', 15, 2)->nullable();
                }
            });
        }

        Schema::create('staff_refunds', function (Blueprint $table) {
            $table->id();
            $table->string('reference')->unique();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            // As they were when the claim was made.
            $table->string('staff_number')->nullable();
            $table->string('staff_name');
            $table->string('department')->nullable();
            $table->text('purpose');
            $table->foreignId('activity_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('project_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('budget_line_id')->nullable()->constrained()->nullOnDelete();
            $table->string('cost_centre')->nullable();
            $table->string('currency', 3)->default('UGX');
            $table->decimal('total_spent', 15, 2)->default(0);
            $table->decimal('amount_requested', 15, 2)->default(0);
            $table->text('partial_reason')->nullable();
            $table->string('payment_method')->nullable();
            $table->text('payment_details')->nullable(); // encrypted
            $table->timestamp('declared_at')->nullable();
            $table->string('status')->default('draft')->index();
            $table->timestamp('submitted_at')->nullable();
            $table->text('discrepancy_note')->nullable();
            $table->foreignId('discrepancy_by')->nullable()->constrained('users')->nullOnDelete();
            $this->authorizationColumns($table);
            $table->decimal('paid_amount', 15, 2)->default(0);
            $table->timestamp('paid_at')->nullable();
            $table->timestamps();
        });

        Schema::create('staff_refund_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('staff_refund_id')->constrained()->cascadeOnDelete();
            $table->string('description');
            $table->string('category')->nullable();
            $table->string('supplier')->nullable();
            $table->date('expense_date');
            $table->decimal('amount', 15, 2);
            $table->unsignedInteger('position')->default(0);
            $table->timestamps();
        });

        Schema::create('staff_refund_receipts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('staff_refund_id')->constrained()->cascadeOnDelete();
            $table->string('path');
            $table->string('name');
            $table->string('mime', 100);
            $table->unsignedBigInteger('size');
            $table->string('sha256', 64)->index();
            $table->string('status')->default('pending')->index();
            $table->string('merchant')->nullable();
            $table->string('receipt_number', 100)->nullable()->index();
            $table->date('receipt_date')->nullable();
            $table->string('currency', 3)->nullable();
            $table->decimal('total', 15, 2)->nullable();
            $table->decimal('tax', 15, 2)->nullable();
            $table->unsignedTinyInteger('confidence')->nullable();
            $table->json('extracted')->nullable(); // what the AI read, kept as it was
            $table->string('note', 500)->nullable();
            $table->unsignedTinyInteger('attempts')->default(0);
            $table->timestamp('claimed_at')->nullable();
            $table->timestamp('read_at')->nullable();
            $table->foreignId('verified_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('verified_at')->nullable();
            $table->timestamps();
        });

        Schema::create('staff_refund_item_receipt', function (Blueprint $table) {
            $table->id();
            $table->foreignId('staff_refund_item_id')->constrained()->cascadeOnDelete();
            $table->foreignId('staff_refund_receipt_id')->constrained()->cascadeOnDelete();
            $table->unique(['staff_refund_item_id', 'staff_refund_receipt_id'], 'refund_item_receipt_unique');
        });

        Schema::create('staff_refund_receipt_checks', function (Blueprint $table) {
            $table->id();
            $table->foreignId('staff_refund_receipt_id')->constrained('staff_refund_receipts', 'id', 'refund_receipt_checks_receipt_fk')->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete(); // null = read automatically
            $table->string('action', 50);
            $table->text('reason')->nullable();
            $table->json('old_values')->nullable();
            $table->json('new_values')->nullable();
            $table->timestamp('created_at')->nullable();
        });

        Schema::create('finance_approval_actions', function (Blueprint $table) {
            $table->id();
            $table->string('subject_type');
            $table->unsignedBigInteger('subject_id');
            $table->unsignedInteger('terms_version')->default(1);
            $table->string('action', 50);
            $table->string('stage', 50)->nullable();
            $table->string('from_status', 50)->nullable();
            $table->string('to_status', 50)->nullable();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('actor_name')->nullable();
            $table->string('actor_role')->nullable();
            $table->text('comments')->nullable();
            $table->boolean('visible_to_requester')->default(false);
            $table->decimal('amount', 15, 2)->nullable();
            $table->string('currency', 3)->nullable();
            $table->timestamp('created_at')->nullable();
            $table->index(['subject_type', 'subject_id'], 'finance_actions_subject_index');
        });

        Schema::create('finance_discussion_comments', function (Blueprint $table) {
            $table->id();
            $table->string('subject_type');
            $table->unsignedBigInteger('subject_id');
            $table->foreignId('parent_id')->nullable()->constrained('finance_discussion_comments')->nullOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('author_name');
            $table->text('body'); // encrypted
            $table->boolean('needs_clarification')->default(false);
            $table->json('mentions')->nullable();
            $table->json('files')->nullable();
            $table->timestamp('created_at')->nullable();
            $table->index(['subject_type', 'subject_id'], 'finance_discussion_subject_index');
        });

        Schema::table('payment_vouchers', function (Blueprint $table) {
            $table->foreignId('staff_refund_id')->nullable()->constrained()->nullOnDelete();
            // method|reference of a refund payment: the database refuses the same payment twice.
            $table->string('refund_payment_key')->nullable()->unique();
        });
    }

    private function authorizationColumns(Blueprint $table): void
    {
        $table->unsignedInteger('terms_version')->default(1);
        foreach (self::USERS as $column) {
            $table->foreignId($column)->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp(str_replace('_by', '_at', $column))->nullable();
        }
        $table->unsignedInteger('authorized_version')->nullable();
        $table->decimal('authorized_amount', 15, 2)->nullable();
        $table->string('authorized_currency', 3)->nullable();
        $table->string('authorized_hash', 64)->nullable();
    }

    /** MySQL cannot roll back schema changes: clear what a failed earlier attempt of this migration left. */
    private function removePartialRun(): void
    {
        if (Schema::hasColumn('purchase_requests', 'authorization_required') || Schema::hasTable('staff_refunds')) {
            if (Schema::hasTable('staff_refunds') && DB::table('staff_refunds')->exists()) {
                throw new RuntimeException('staff_refunds already holds claims. Nothing was changed.');
            }
            $this->down();
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('payment_vouchers', 'staff_refund_id')) {
            Schema::table('payment_vouchers', function (Blueprint $table) {
                $table->dropConstrainedForeignId('staff_refund_id');
            });
        }
        if (Schema::hasColumn('payment_vouchers', 'refund_payment_key')) {
            Schema::table('payment_vouchers', function (Blueprint $table) {
                $table->dropUnique(['refund_payment_key']);
                $table->dropColumn('refund_payment_key');
            });
        }
        foreach (['finance_discussion_comments', 'finance_approval_actions', 'staff_refund_receipt_checks', 'staff_refund_item_receipt', 'staff_refund_receipts', 'staff_refund_items', 'staff_refunds'] as $table) {
            Schema::dropIfExists($table);
        }
        foreach (self::SUBJECTS as $subject) {
            foreach (self::USERS as $column) {
                if (Schema::hasColumn($subject, $column)) {
                    Schema::table($subject, fn (Blueprint $table) => $table->dropConstrainedForeignId($column));
                }
            }
            $columns = array_values(array_filter([
                'authorization_required', 'authorization_amount', 'terms_version', 'finance_reviewed_at', 'finance_approved_at', 'authorized_at',
                'authorized_version', 'authorized_amount', 'authorized_currency', 'authorized_hash',
            ], fn ($column) => Schema::hasColumn($subject, $column)));
            if ($columns) {
                Schema::table($subject, fn (Blueprint $table) => $table->dropColumn($columns));
            }
        }
    }
};
