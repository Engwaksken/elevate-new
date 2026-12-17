<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Office administration registers (config/administration.php), consumable stock with its movements,
 * and the missing columns of the asset verification tables, which existed without a screen.
 */
return new class extends Migration
{
    private const GRANTS = [
        'administration.view' => ['executive-director', 'operations-lead', 'operations-officer', 'viewer'],
        'administration.manage' => ['executive-director', 'operations-lead', 'operations-officer'],
    ];

    public function up(): void
    {
        if (! Schema::hasTable('administration_entries')) {
            Schema::create('administration_entries', function (Blueprint $table) {
                $table->id();
                $table->string('register', 40)->index(); // key in config/administration.php
                $table->string('title');
                $table->string('category', 80)->nullable();
                $table->string('status', 40)->index();
                $table->foreignId('building_id')->nullable()->constrained('administration_entries')->nullOnDelete(); // an entry of the buildings register
                $table->foreignId('branch_id')->nullable()->constrained('branches')->nullOnDelete();
                $table->foreignId('responsible_user_id')->nullable()->constrained('users')->nullOnDelete();
                $table->string('provider')->nullable();
                $table->date('entry_date')->nullable();
                $table->date('due_date')->nullable()->index();
                $table->unsignedTinyInteger('repeat_months')->nullable();
                $table->decimal('amount', 15, 2)->nullable(); // UGX
                $table->text('data')->nullable(); // the register's own fields; text, because MySQL searches JSON case-sensitively
                $table->text('notes')->nullable();
                $table->string('file_path')->nullable();
                $table->string('file_name')->nullable();
                $table->timestamp('reminded_at')->nullable();
                $table->timestamp('renewed_at')->nullable();
                $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
                $table->timestamps();
            });
        }

        if (! Schema::hasTable('stock_items')) {
            Schema::create('stock_items', function (Blueprint $table) {
                $table->id();
                $table->string('code', 20)->unique();
                $table->string('name')->unique();
                $table->string('category', 80);
                $table->string('unit', 40);
                $table->decimal('reorder_level', 12, 2)->default(0);
                $table->text('notes')->nullable();
                $table->boolean('is_active')->default(true);
                $table->timestamps();
            });
        }

        if (! Schema::hasTable('stock_movements')) {
            Schema::create('stock_movements', function (Blueprint $table) {
                $table->id();
                $table->foreignId('stock_item_id')->constrained('stock_items')->cascadeOnDelete();
                $table->string('type', 20); // received | issued | returned | counted | transfer | reversal
                $table->decimal('quantity', 12, 2); // signed: the balance is the sum
                $table->foreignId('branch_id')->nullable()->constrained('branches')->nullOnDelete(); // empty: the main store
                $table->date('moved_on')->index();
                $table->foreignId('issued_to_user_id')->nullable()->constrained('users')->nullOnDelete();
                $table->foreignId('supplier_id')->nullable()->constrained('suppliers')->nullOnDelete();
                $table->decimal('unit_cost', 15, 2)->nullable(); // UGX
                $table->string('reference', 100)->nullable();
                $table->string('note', 1000)->nullable();
                $table->unsignedBigInteger('reverses_id')->nullable()->unique(); // each movement is reversed once at most
                $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
                $table->timestamps();
            });
        }

        if (! Schema::hasColumn('asset_stocktakes', 'approved_at')) {
            Schema::table('asset_stocktakes', function (Blueprint $table) {
                $table->text('notes')->nullable();
                $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
                $table->timestamp('submitted_at')->nullable();
                $table->foreignId('approved_by')->nullable()->constrained('users')->nullOnDelete();
                $table->timestamp('approved_at')->nullable();
            });
        }
        if (! Schema::hasColumn('asset_stocktake_items', 'checked_at')) {
            Schema::table('asset_stocktake_items', function (Blueprint $table) {
                $table->foreignId('checked_by')->nullable()->constrained('users')->nullOnDelete();
                $table->timestamp('checked_at')->nullable(); // empty: not checked yet, which is not the same as missing
            });
        }

        $now = now();
        if (! DB::table('asset_categories')->where('name', 'like', '%urniture%')->exists()) {
            DB::table('asset_categories')->insert(['name' => 'Furniture and fittings', 'is_active' => true, 'created_at' => $now, 'updated_at' => $now]);
        }
        foreach (self::GRANTS as $slug => $roles) {
            DB::table('permissions')->insertOrIgnore(['slug' => $slug, 'name' => ucwords(str_replace('.', ' ', $slug)), 'module' => 'administration', 'created_at' => $now, 'updated_at' => $now]);
            $permission = DB::table('permissions')->where('slug', $slug)->value('id');
            foreach (DB::table('roles')->whereIn('slug', $roles)->pluck('id') as $role) {
                DB::table('permission_role')->insertOrIgnore(['permission_id' => $permission, 'role_id' => $role, 'created_at' => $now, 'updated_at' => $now]);
            }
        }
    }

    public function down(): void
    {
        Schema::table('asset_stocktake_items', function (Blueprint $table) {
            $table->dropConstrainedForeignId('checked_by');
            $table->dropColumn('checked_at');
        });
        Schema::table('asset_stocktakes', function (Blueprint $table) {
            $table->dropConstrainedForeignId('created_by');
            $table->dropConstrainedForeignId('approved_by');
            $table->dropColumn(['notes', 'submitted_at', 'approved_at']);
        });
        foreach (['stock_movements', 'stock_items', 'administration_entries'] as $table) {
            Schema::dropIfExists($table);
        }
        DB::table('permissions')->whereIn('slug', array_keys(self::GRANTS))->delete();
    }
};
