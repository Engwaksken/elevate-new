<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * - Exit clearances follow a route: department by department (each head
 *   signs and passes it on), then the Programs Lead.
 * - An exit can carry an exit form sent to the leaver for e-signature.
 * - Staff complaints addressed to HR or the Executive Director.
 * - An "Executive Director" role to receive those complaints.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('exit_clearances') && ! Schema::hasColumn('exit_clearances', 'position')) {
            Schema::table('exit_clearances', function (Blueprint $table) {
                $table->foreignId('department_id')->nullable()->after('clearance_area')->constrained()->nullOnDelete();
                $table->unsignedSmallInteger('position')->default(0)->after('department_id');
                $table->timestamp('notified_at')->nullable()->after('remarks');
                $table->string('signed_name')->nullable()->after('cleared_at');
            });
        }

        if (Schema::hasTable('staff_exits') && ! Schema::hasColumn('staff_exits', 'exit_form_request_id')) {
            Schema::table('staff_exits', function (Blueprint $table) {
                $table->foreignId('programs_lead_user_id')->nullable()->after('handover_user_id')->constrained('users')->nullOnDelete();
                $table->foreignId('exit_form_request_id')->nullable()->after('programs_lead_user_id')->constrained('signature_requests')->nullOnDelete();
            });
        }

        if (! Schema::hasTable('staff_complaints')) {
            Schema::create('staff_complaints', function (Blueprint $table) {
                $table->id();
                $table->string('reference')->unique();
                $table->foreignId('user_id')->constrained()->cascadeOnDelete();
                $table->string('recipient', 40); // hr | executive_director
                $table->string('category', 60);
                $table->string('subject');
                $table->text('details');
                $table->string('attachment_path')->nullable();
                $table->string('status', 20)->default('submitted'); // submitted | in_review | resolved | closed
                $table->text('response')->nullable();
                $table->foreignId('responded_by')->nullable()->constrained('users')->nullOnDelete();
                $table->timestamp('responded_at')->nullable();
                $table->timestamps();
                $table->index(['recipient', 'status']);
            });
        }

        if (Schema::hasTable('roles') && ! DB::table('roles')->where('slug', 'executive-director')->exists()) {
            DB::table('roles')->insert([
                'name' => 'Executive Director',
                'slug' => 'executive-director',
                'description' => 'Receives staff complaints addressed to the Executive Director.',
                'is_system' => true,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('staff_complaints');

        if (Schema::hasTable('staff_exits') && Schema::hasColumn('staff_exits', 'exit_form_request_id')) {
            Schema::table('staff_exits', function (Blueprint $table) {
                $table->dropConstrainedForeignId('exit_form_request_id');
                $table->dropConstrainedForeignId('programs_lead_user_id');
            });
        }

        if (Schema::hasTable('exit_clearances') && Schema::hasColumn('exit_clearances', 'position')) {
            Schema::table('exit_clearances', function (Blueprint $table) {
                $table->dropConstrainedForeignId('department_id');
                $table->dropColumn(['position', 'notified_at', 'signed_name']);
            });
        }
    }
};
