<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('tasks', function (Blueprint $table) {
            $table->id();
            $table->string('task_number')->unique();
            // A task normally belongs to a project; standalone tasks have no project.
            $table->foreignId('project_id')->nullable()->constrained('projects')->restrictOnDelete();
            $table->foreignId('milestone_id')->nullable()->constrained('project_milestones')->nullOnDelete();
            // The project deliverable this task contributes to.
            $table->foreignId('deliverable_id')->nullable()->constrained('project_deliverables')->nullOnDelete();
            $table->string('title');
            $table->text('description')->nullable();
            // Copied from the project for project tasks (kept in sync by ProjectService); chosen for standalone tasks.
            $table->foreignId('organizational_unit_id')->constrained('organizational_units')->restrictOnDelete();
            // owner = accountable person (the creator by default); assignee = the person doing the work.
            $table->foreignId('owner_user_id')->constrained('users')->restrictOnDelete();
            $table->foreignId('assignee_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('priority', 20)->default('medium');
            // Key of a configured status of type "task" (statuses table).
            $table->string('status', 50);
            $table->date('start_date')->nullable();
            $table->date('due_date');
            $table->timestamp('completed_at')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index('project_id');
            $table->index('organizational_unit_id');
            $table->index('owner_user_id');
            $table->index('assignee_user_id');
            $table->index(['status', 'due_date']);
        });

        Schema::create('task_checklist_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('task_id')->constrained('tasks')->cascadeOnDelete();
            $table->string('title');
            $table->boolean('is_done')->default(false);
            $table->unsignedInteger('sort_order')->default(0);
            $table->timestamps();

            $table->index('task_id');
        });

        Schema::create('task_dependencies', function (Blueprint $table) {
            $table->id();
            $table->foreignId('task_id')->constrained('tasks')->cascadeOnDelete();
            $table->foreignId('depends_on_task_id')->constrained('tasks')->cascadeOnDelete();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->unique(['task_id', 'depends_on_task_id']);
            $table->index('depends_on_task_id');
        });

        Schema::create('task_status_histories', function (Blueprint $table) {
            $table->id();
            $table->foreignId('task_id')->constrained('tasks')->cascadeOnDelete();
            $table->string('from_status', 50)->nullable();
            $table->string('to_status', 50);
            $table->text('reason')->nullable();
            $table->foreignId('changed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index('task_id');
        });

        if (DB::getDriverName() === 'pgsql') {
            DB::statement('ALTER TABLE tasks ADD CONSTRAINT tasks_dates_check CHECK (start_date IS NULL OR due_date >= start_date)');
            DB::statement('ALTER TABLE task_dependencies ADD CONSTRAINT task_dependencies_not_self_check CHECK (task_id <> depends_on_task_id)');
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('task_status_histories');
        Schema::dropIfExists('task_dependencies');
        Schema::dropIfExists('task_checklist_items');
        Schema::dropIfExists('tasks');
    }
};
