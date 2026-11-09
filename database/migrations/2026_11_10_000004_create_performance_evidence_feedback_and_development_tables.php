<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('performance_evidence', function (Blueprint $table) {
            $table->id();
            $table->foreignId('performance_review_id')->constrained('performance_reviews')->cascadeOnDelete();
            $table->foreignId('performance_goal_id')->nullable()->constrained('performance_goals')->nullOnDelete();
            $table->string('source_type', 40); // task | project_deliverable | weekly_commitment | ticket | training_record
            $table->unsignedBigInteger('source_id');
            $table->text('snapshot'); // encrypted JSON snapshot of the approved work and its context
            $table->text('note')->nullable(); // encrypted
            $table->foreignId('added_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->unique(['performance_review_id', 'source_type', 'source_id'], 'performance_evidence_unique_source');
        });

        Schema::create('performance_feedback_requests', function (Blueprint $table) {
            $table->id();
            $table->foreignId('performance_review_id')->constrained('performance_reviews')->cascadeOnDelete();
            $table->foreignId('employee_profile_id')->constrained('employee_profiles')->restrictOnDelete();
            $table->foreignId('requested_from_user_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('requested_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('status', 10)->default('pending'); // pending | answered | declined
            $table->date('due_date')->nullable();
            $table->timestamp('answered_at')->nullable();
            $table->timestamps();

            $table->unique(['performance_review_id', 'requested_from_user_id'], 'performance_feedback_requests_unique');
            $table->index(['requested_from_user_id', 'status'], 'pfr_requested_status_idx');
        });

        Schema::create('performance_feedback', function (Blueprint $table) {
            $table->id();
            $table->foreignId('employee_profile_id')->constrained('employee_profiles')->restrictOnDelete(); // the recipient
            $table->foreignId('giver_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('performance_review_id')->nullable()->constrained('performance_reviews')->nullOnDelete();
            $table->foreignId('performance_goal_id')->nullable()->constrained('performance_goals')->nullOnDelete();
            $table->foreignId('performance_feedback_request_id')->nullable()->constrained('performance_feedback_requests')->nullOnDelete();
            $table->string('kind', 12); // praise | constructive | requested
            $table->string('visibility', 12)->default('shared'); // private | shared | manager_only
            $table->text('body'); // encrypted
            $table->timestamps();

            $table->index(['employee_profile_id', 'created_at']);
            $table->index(['giver_user_id', 'created_at']);
        });

        Schema::create('performance_development_plans', function (Blueprint $table) {
            $table->id();
            $table->foreignId('employee_profile_id')->constrained('employee_profiles')->restrictOnDelete();
            $table->foreignId('performance_cycle_id')->nullable()->constrained('performance_cycles')->nullOnDelete();
            $table->foreignId('performance_review_id')->nullable()->constrained('performance_reviews')->nullOnDelete();
            $table->string('title', 150);
            $table->string('status', 12)->default('draft'); // draft | agreed | in_progress | completed | cancelled
            $table->text('summary')->nullable(); // encrypted
            $table->timestamp('agreed_at')->nullable();
            $table->foreignId('agreed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->unique(['employee_profile_id', 'performance_cycle_id'], 'performance_development_plans_cycle_unique');
            $table->index(['employee_profile_id', 'status']);
        });

        Schema::create('performance_development_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('performance_development_plan_id')->constrained('performance_development_plans', indexName: 'pdi_plan_id_fk')->cascadeOnDelete();
            $table->string('area', 150);
            $table->string('action', 255);
            $table->string('item_type', 16); // training | mentoring | stretch | certification | course
            $table->date('target_date')->nullable();
            $table->string('status', 12)->default('planned'); // planned | in_progress | done | dropped
            $table->text('notes')->nullable(); // encrypted
            $table->timestamp('completed_at')->nullable();
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->timestamps();

            $table->index(['performance_development_plan_id', 'sort_order'], 'performance_development_items_plan_index');
        });

        Schema::create('performance_training_recommendations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('employee_profile_id')->constrained('employee_profiles')->restrictOnDelete();
            $table->foreignId('performance_review_id')->nullable()->constrained('performance_reviews', indexName: 'ptr_review_id_fk')->nullOnDelete();
            $table->foreignId('performance_development_item_id')->nullable()->constrained('performance_development_items', indexName: 'ptr_dev_item_id_fk')->nullOnDelete();
            $table->string('title', 150);
            $table->string('provider', 150)->nullable();
            $table->text('rationale')->nullable(); // encrypted
            $table->string('priority', 8)->default('medium'); // low | medium | high
            $table->string('status', 12)->default('recommended'); // recommended | accepted | declined | completed
            $table->foreignId('recommended_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('decided_at')->nullable();
            $table->date('completed_on')->nullable();
            $table->foreignId('employee_training_record_id')->nullable()->constrained('employee_training_records', indexName: 'ptr_training_record_id_fk')->nullOnDelete();
            $table->timestamps();

            $table->index(['employee_profile_id', 'status'], 'performance_training_recommendations_employee_index');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('performance_training_recommendations');
        Schema::dropIfExists('performance_development_items');
        Schema::dropIfExists('performance_development_plans');
        Schema::dropIfExists('performance_feedback');
        Schema::dropIfExists('performance_feedback_requests');
        Schema::dropIfExists('performance_evidence');
    }
};
