<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('project_task_escalations', function (Blueprint $table): void {
            $table->id();
            $table->string('escalation_number', 32)->unique();
            $table->foreignId('project_id')->constrained('projects')->cascadeOnDelete();
            $table->foreignId('task_id')->constrained('tasks')->cascadeOnDelete();
            $table->foreignId('submitted_by')->constrained('users')->restrictOnDelete();
            $table->string('curated_title', 255);
            $table->text('summary');
            $table->string('urgency', 24)->default('normal');
            $table->string('status', 24)->default('submitted');
            $table->foreignId('reviewed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('reviewed_at')->nullable();
            $table->text('review_note')->nullable();
            $table->timestamps();

            $table->index(['status', 'created_at'], 'project_task_escalations_status_created_idx');
            $table->index(['project_id', 'status'], 'project_task_escalations_project_status_idx');
            $table->index(['task_id', 'status'], 'project_task_escalations_task_status_idx');
            $table->index('submitted_by', 'project_task_escalations_submitter_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('project_task_escalations');
    }
};
