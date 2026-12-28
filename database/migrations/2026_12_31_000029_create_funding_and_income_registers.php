<?php

use App\Support\FundingAccess;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** Fundraising opportunities, expected and received income, yearly income targets, and the Board overview kept with each quarterly snapshot. */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('funding_opportunities')) {
            Schema::create('funding_opportunities', function (Blueprint $table) {
                $table->id();
                $table->string('title');
                $table->string('funder', 190)->index(); // the name on the funding source list once it is won
                $table->string('type', 40);
                $table->string('stage', 20)->default('prospect')->index();
                $table->decimal('amount', 18, 2);
                $table->string('currency', 3)->default('UGX');
                $table->unsignedTinyInteger('likelihood')->nullable(); // percent
                $table->date('deadline')->nullable()->index();
                $table->date('decision_on')->nullable();
                $table->decimal('awarded_amount', 18, 2)->nullable();
                $table->date('closed_on')->nullable()->index();
                $table->text('next_step')->nullable();
                $table->text('notes')->nullable();
                $table->foreignId('strategic_objective_id')->nullable()->constrained()->nullOnDelete();
                $table->foreignId('owner_user_id')->nullable()->constrained('users')->nullOnDelete();
                $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
                $table->timestamps();
            });
        }
        if (! Schema::hasTable('income_records')) {
            Schema::create('income_records', function (Blueprint $table) {
                $table->id();
                $table->foreignId('funding_opportunity_id')->nullable()->constrained()->restrictOnDelete();
                $table->string('funder', 190)->index();
                $table->string('category', 40);
                $table->string('description')->nullable();
                $table->boolean('restricted')->default(true);
                $table->decimal('amount', 18, 2);
                $table->string('currency', 3)->default('UGX');
                $table->date('expected_on')->index();
                $table->string('status', 20)->default('expected')->index(); // expected | received | cancelled
                $table->decimal('received_amount', 18, 2)->nullable();
                $table->date('received_on')->nullable()->index();
                $table->string('receipt_reference', 120)->nullable();
                $table->foreignId('recorded_by')->nullable()->constrained('users')->nullOnDelete();
                $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
                $table->timestamps();
            });
        }
        if (! Schema::hasTable('income_targets')) {
            Schema::create('income_targets', function (Blueprint $table) {
                $table->id();
                $table->unsignedSmallInteger('year');
                $table->string('currency', 3);
                $table->decimal('amount', 18, 2);
                $table->foreignId('set_by')->nullable()->constrained('users')->nullOnDelete();
                $table->timestamps();
                $table->unique(['year', 'currency']);
            });
        }
        if (! Schema::hasColumn('operations_snapshots', 'overview')) {
            // Text, not JSON: MySQL would put the columns of the saved tables in another order.
            Schema::table('operations_snapshots', fn (Blueprint $table) => $table->longText('overview')->nullable());
        }

        $now = now();
        foreach (FundingAccess::PERMISSIONS as $slug => $name) {
            DB::table('permissions')->insertOrIgnore(['slug' => $slug, 'name' => $name, 'module' => 'fundraising', 'created_at' => $now, 'updated_at' => $now]);
        }
        foreach (FundingAccess::ROLE_GRANTS as $role => $permissions) {
            $roleId = DB::table('roles')->where('slug', $role)->value('id');
            foreach ($roleId ? DB::table('permissions')->whereIn('slug', $permissions)->pluck('id') : [] as $permissionId) {
                DB::table('permission_role')->insertOrIgnore(['permission_id' => $permissionId, 'role_id' => $roleId, 'created_at' => $now, 'updated_at' => $now]);
            }
        }
    }

    public function down(): void
    {
        Schema::table('operations_snapshots', fn (Blueprint $table) => $table->dropColumn('overview'));
        Schema::dropIfExists('income_targets');
        Schema::dropIfExists('income_records');
        Schema::dropIfExists('funding_opportunities');
        DB::table('permissions')->whereIn('slug', array_keys(FundingAccess::PERMISSIONS))->delete();
    }
};
