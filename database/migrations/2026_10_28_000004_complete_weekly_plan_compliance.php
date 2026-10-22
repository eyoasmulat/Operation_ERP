<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('weekly_commitments', 'actual_output')) {
            Schema::table('weekly_commitments', function (Blueprint $table): void {
                $table->text('actual_output')->nullable()->after('expected_output');
                $table->date('actual_completed_date')->nullable()->after('actual_output');
                $table->index('actual_completed_date');
            });
        }

        Schema::create('weekly_commitment_assignees', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('weekly_commitment_id')->constrained('weekly_commitments')->cascadeOnDelete();
            $table->foreignId('user_id')->constrained('users')->restrictOnDelete();
            $table->timestamps();
            $table->unique(['weekly_commitment_id', 'user_id']);
            $table->index('user_id');
        });

        Schema::create('weekly_commitment_dependencies', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('weekly_commitment_id')->constrained('weekly_commitments')->cascadeOnDelete();
            $table->foreignId('depends_on_commitment_id')->constrained('weekly_commitments')->cascadeOnDelete();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->unique(['weekly_commitment_id', 'depends_on_commitment_id'], 'weekly_commitment_dependencies_unique');
            $table->index('depends_on_commitment_id');
        });

        Schema::create('weekly_plan_reports', function (Blueprint $table): void {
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

        Schema::create('weekly_plan_report_plans', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('weekly_plan_report_id')->constrained('weekly_plan_reports')->cascadeOnDelete();
            $table->foreignId('weekly_plan_id')->constrained('weekly_plans')->cascadeOnDelete();
            $table->timestamps();
            $table->unique(['weekly_plan_report_id', 'weekly_plan_id'], 'weekly_plan_report_plans_unique');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('weekly_plan_report_plans');
        Schema::dropIfExists('weekly_plan_reports');
        Schema::dropIfExists('weekly_commitment_dependencies');
        Schema::dropIfExists('weekly_commitment_assignees');
    }
};
