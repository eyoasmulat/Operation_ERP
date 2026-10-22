<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('weekly_plans', function (Blueprint $table) {
            $table->id();
            $table->string('plan_number')->unique();
            $table->string('title')->nullable();
            $table->text('notes')->nullable();
            $table->date('period_start');
            $table->date('period_end');
            // Exactly one of unit or project is set (enforced in the service).
            $table->foreignId('organizational_unit_id')->nullable()->constrained('organizational_units')->nullOnDelete();
            $table->foreignId('project_id')->nullable()->constrained('projects')->nullOnDelete();
            $table->foreignId('owner_user_id')->constrained('users')->restrictOnDelete();
            $table->foreignId('reviewer_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->decimal('capacity_hours_per_assignee', 8, 2)->nullable();
            $table->string('status', 50);
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('closed_at')->nullable();
            $table->timestamps();

            $table->index('status');
            $table->index('period_start');
            $table->index('organizational_unit_id');
            $table->index('project_id');
            $table->index('owner_user_id');
            $table->index('reviewer_user_id');
        });

        Schema::create('weekly_commitments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('weekly_plan_id')->constrained('weekly_plans')->cascadeOnDelete();
            $table->string('title');
            $table->text('description')->nullable();
            $table->text('expected_output')->nullable();
            $table->text('actual_output')->nullable();
            $table->date('actual_completed_date')->nullable();
            $table->foreignId('assignee_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('priority', 20)->default('medium');
            $table->date('due_date')->nullable();
            $table->foreignId('task_id')->nullable()->constrained('tasks')->nullOnDelete();
            $table->foreignId('project_deliverable_id')->nullable()->constrained('project_deliverables')->nullOnDelete();
            $table->boolean('requires_evidence')->default(false);
            $table->string('status', 50)->default('planned');
            $table->text('submission_notes')->nullable();
            $table->timestamp('submitted_at')->nullable();
            $table->foreignId('submitted_by')->nullable()->constrained('users')->nullOnDelete();
            $table->text('review_notes')->nullable();
            $table->timestamp('reviewed_at')->nullable();
            $table->foreignId('reviewed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->text('variance_reason')->nullable();
            $table->foreignId('carried_from_commitment_id')->nullable()->constrained('weekly_commitments')->nullOnDelete();
            $table->decimal('estimated_hours', 8, 2)->nullable();
            $table->unsignedTinyInteger('progress_percent')->nullable();
            $table->text('check_in_notes')->nullable();
            $table->timestamp('checked_in_at')->nullable();
            $table->text('amendment_note')->nullable();
            $table->foreignId('carried_to_commitment_id')->nullable()->constrained('weekly_commitments')->nullOnDelete();
            $table->timestamp('evidence_acknowledged_at')->nullable();
            $table->foreignId('evidence_acknowledged_by')->nullable()->constrained('users')->nullOnDelete();
            $table->unsignedInteger('sort_order')->default(0);
            $table->timestamps();

            $table->index(['weekly_plan_id', 'status']);
            $table->index('assignee_user_id');
            $table->index('task_id');
            $table->index('project_deliverable_id');
        });

        Schema::create('weekly_commitment_evidence', function (Blueprint $table) {
            $table->id();
            $table->foreignId('weekly_commitment_id')->constrained('weekly_commitments')->cascadeOnDelete();
            $table->string('title');
            $table->string('path');
            $table->string('original_name');
            $table->string('mime', 100)->nullable();
            $table->unsignedBigInteger('size')->default(0);
            $table->foreignId('uploaded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->softDeletes();

            $table->index('weekly_commitment_id');
        });

        Schema::create('weekly_plan_status_histories', function (Blueprint $table) {
            $table->id();
            $table->foreignId('weekly_plan_id')->constrained('weekly_plans')->cascadeOnDelete();
            $table->string('from_status', 50)->nullable();
            $table->string('to_status', 50);
            $table->text('reason')->nullable();
            $table->foreignId('changed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['weekly_plan_id', 'id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('weekly_plan_status_histories');
        Schema::dropIfExists('weekly_commitment_evidence');
        Schema::dropIfExists('weekly_commitments');
        Schema::dropIfExists('weekly_plans');
    }
};
