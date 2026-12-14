<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('success_stories')) {
            Schema::create('success_stories', function (Blueprint $table) {
                $table->id();
                $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
                $table->string('participant_name')->nullable();
                $table->foreignId('programme_id')->nullable()->constrained()->nullOnDelete();
                $table->foreignId('project_id')->nullable()->constrained()->nullOnDelete();
                $table->foreignId('cohort_id')->nullable()->constrained()->nullOnDelete();
                $table->foreignId('course_id')->nullable()->constrained()->nullOnDelete();
                $table->foreignId('participant_outcome_id')->nullable()->constrained()->nullOnDelete();
                $table->string('title');
                $table->text('summary')->nullable();
                $table->text('before_situation')->nullable();
                $table->text('support_received')->nullable();
                $table->text('change_achieved');
                $table->text('quote')->nullable();
                $table->date('story_date')->nullable();
                $table->string('location')->nullable();
                $table->boolean('consent_obtained')->default(false);
                $table->date('consent_date')->nullable();
                $table->enum('consent_scope', ['internal', 'donors', 'public'])->default('internal');
                $table->boolean('anonymise')->default(false);
                $table->enum('status', ['submitted', 'approved', 'rejected'])->default('submitted');
                $table->foreignId('submitted_by')->nullable()->constrained('users')->nullOnDelete();
                $table->foreignId('reviewed_by')->nullable()->constrained('users')->nullOnDelete();
                $table->timestamp('reviewed_at')->nullable();
                $table->text('review_note')->nullable();
                $table->timestamps();
                $table->softDeletes();

                $table->index(['status', 'story_date']);
            });
        }

        if (! Schema::hasTable('meal_reports')) {
            Schema::create('meal_reports', function (Blueprint $table) {
                $table->id();
                $table->string('type', 40);
                $table->string('title');
                $table->date('period_start')->nullable();
                $table->date('period_end')->nullable();
                $table->string('period_label')->nullable();
                $table->json('filters')->nullable();
                $table->longText('data')->nullable();
                $table->json('narrative')->nullable();
                $table->enum('status', ['draft', 'approved'])->default('draft');
                $table->boolean('auto_generated')->default(false);
                $table->foreignId('generated_by')->nullable()->constrained('users')->nullOnDelete();
                $table->timestamp('generated_at')->nullable();
                $table->foreignId('approved_by')->nullable()->constrained('users')->nullOnDelete();
                $table->timestamp('approved_at')->nullable();
                $table->timestamps();

                $table->index(['type', 'period_start']);
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('meal_reports');
        Schema::dropIfExists('success_stories');
    }
};
