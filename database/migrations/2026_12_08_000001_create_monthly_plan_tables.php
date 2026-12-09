<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Monthly planning tables, created in final state in one migration.
 *
 * Deliberately distinct from weekly_plans/weekly_commitments: monthly plans are a separate
 * aggregate with their own lifecycle, sequences and permissions. There is no day-level
 * column (no include_saturday, no day_of_week) — a monthly commitment is scoped by its
 * planned/due dates only, not by a weekday slot.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('monthly_plans', function (Blueprint $table): void {
            $table->id();
            $table->string('plan_number')->unique();
            // Exactly one of unit/project/employee, decided by the service.
            $table->string('plan_scope', 24)->default('unit')->index();
            $table->string('title')->nullable();
            $table->text('notes')->nullable();
            $table->text('expected_monthly_deliverables')->nullable();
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

        Schema::create('monthly_commitments', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('monthly_plan_id')->constrained('monthly_plans')->cascadeOnDelete();
            $table->string('title');
            $table->text('description')->nullable();
            $table->text('expected_output')->nullable();
            $table->text('actual_output')->nullable();
            $table->date('actual_completed_date')->nullable();
            $table->foreignId('assignee_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('priority', 20)->default('medium');
            $table->date('due_date')->nullable();
            $table->string('source', 30)->default('manual');
            $table->date('planned_start_date')->nullable();
            $table->date('planned_end_date')->nullable();
            $table->unsignedSmallInteger('part_number')->nullable();
            $table->string('part_label')->nullable();
            $table->foreignId('task_id')->nullable()->constrained('tasks')->nullOnDelete();
            $table->foreignId('project_deliverable_id')->nullable()->constrained('project_deliverables')->nullOnDelete();
            $table->foreignId('meeting_id')->nullable()->constrained('meetings')->nullOnDelete();
            $table->boolean('requires_evidence')->default(false);
            $table->string('status', 50)->default('planned');
            $table->text('submission_notes')->nullable();
            $table->timestamp('submitted_at')->nullable();
            $table->foreignId('submitted_by')->nullable()->constrained('users')->nullOnDelete();
            $table->text('review_notes')->nullable();
            $table->timestamp('reviewed_at')->nullable();
            $table->foreignId('reviewed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->text('variance_reason')->nullable();
            $table->foreignId('carried_from_commitment_id')->nullable()->constrained('monthly_commitments')->nullOnDelete();
            $table->decimal('estimated_hours', 8, 2)->nullable();
            $table->unsignedTinyInteger('progress_percent')->nullable();
            $table->text('check_in_notes')->nullable();
            $table->timestamp('checked_in_at')->nullable();
            $table->text('amendment_note')->nullable();
            $table->foreignId('carried_to_commitment_id')->nullable()->constrained('monthly_commitments')->nullOnDelete();
            $table->timestamp('evidence_acknowledged_at')->nullable();
            $table->foreignId('evidence_acknowledged_by')->nullable()->constrained('users')->nullOnDelete();
            $table->unsignedInteger('sort_order')->default(0);
            $table->timestamps();

            $table->index(['monthly_plan_id', 'status']);
            $table->index('assignee_user_id');
            $table->index('task_id');
            $table->index('project_deliverable_id');
            $table->index('actual_completed_date');
            $table->index('meeting_id');
            $table->unique(['monthly_plan_id', 'task_id', 'part_number'], 'monthly_commitments_plan_task_part_unique');
        });

        Schema::create('monthly_commitment_assignees', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('monthly_commitment_id')->constrained('monthly_commitments')->cascadeOnDelete();
            $table->foreignId('user_id')->constrained('users')->restrictOnDelete();
            $table->timestamps();

            $table->unique(['monthly_commitment_id', 'user_id'], 'mca_commitment_user_unique');
            $table->index('user_id');
        });

        Schema::create('monthly_commitment_dependencies', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('monthly_commitment_id')->constrained('monthly_commitments')->cascadeOnDelete();
            $table->foreignId('depends_on_commitment_id')->constrained('monthly_commitments')->cascadeOnDelete();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->unique(['monthly_commitment_id', 'depends_on_commitment_id'], 'monthly_commitment_dependencies_unique');
            $table->index('depends_on_commitment_id');
        });

        Schema::create('monthly_commitment_evidence', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('monthly_commitment_id')->constrained('monthly_commitments')->cascadeOnDelete();
            $table->string('title');
            $table->string('path');
            $table->string('original_name');
            $table->string('mime', 100)->nullable();
            $table->unsignedBigInteger('size')->default(0);
            $table->foreignId('uploaded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->softDeletes();

            $table->index('monthly_commitment_id');
        });

        Schema::create('monthly_plan_status_histories', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('monthly_plan_id')->constrained('monthly_plans')->cascadeOnDelete();
            $table->string('from_status', 50)->nullable();
            $table->string('to_status', 50);
            $table->text('reason')->nullable();
            $table->foreignId('changed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['monthly_plan_id', 'id']);
        });

        Schema::create('monthly_plan_reports', function (Blueprint $table): void {
            $table->id();
            $table->string('report_number')->unique();
            $table->date('period_start');
            $table->date('period_end');
            $table->foreignId('organizational_unit_id')->nullable()->constrained('organizational_units')->nullOnDelete();
            $table->foreignId('project_id')->nullable()->constrained('projects')->nullOnDelete();
            $table->foreignId('owner_user_id')->constrained('users')->restrictOnDelete();
            $table->foreignId('submitted_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('reviewer_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('status', 50)->default('draft');
            $table->text('summary')->nullable();
            $table->json('metrics_snapshot');
            $table->timestamp('submitted_at')->nullable();
            $table->timestamp('reviewed_at')->nullable();
            $table->text('review_notes')->nullable();
            $table->timestamps();

            $table->index(['period_start', 'period_end']);
            $table->index(['status', 'reviewer_user_id']);
            $table->index('organizational_unit_id');
            $table->index('project_id');
        });

        Schema::create('monthly_plan_report_plans', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('monthly_plan_report_id')->constrained('monthly_plan_reports')->cascadeOnDelete();
            $table->foreignId('monthly_plan_id')->constrained('monthly_plans')->cascadeOnDelete();
            $table->timestamps();

            $table->unique(['monthly_plan_report_id', 'monthly_plan_id'], 'monthly_plan_report_plans_unique');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('monthly_plan_report_plans');
        Schema::dropIfExists('monthly_plan_reports');
        Schema::dropIfExists('monthly_plan_status_histories');
        Schema::dropIfExists('monthly_commitment_evidence');
        Schema::dropIfExists('monthly_commitment_dependencies');
        Schema::dropIfExists('monthly_commitment_assignees');
        Schema::dropIfExists('monthly_commitments');
        Schema::dropIfExists('monthly_plans');
    }
};
