<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('project_monitoring_questions', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('escalation_id')->constrained('project_task_escalations')->cascadeOnDelete();
            $table->foreignId('asked_by')->constrained('users')->restrictOnDelete();
            $table->text('question');
            $table->text('answer')->nullable();
            $table->foreignId('answered_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('answered_at')->nullable();
            $table->timestamps();

            $table->index(['escalation_id', 'answered_at'], 'pmq_escalation_answered_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('project_monitoring_questions');
    }
};
