<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('tasks', function (Blueprint $table) {
            $table->foreignId('reviewer_user_id')->nullable()->after('assignee_user_id')->constrained('users')->nullOnDelete();
            $table->decimal('estimated_hours', 7, 2)->nullable()->after('priority');
            $table->text('expected_output')->nullable()->after('description');
            // The deadline the task was created with; due_date is the current approved one.
            $table->date('original_due_date')->nullable()->after('due_date');
            $table->text('delay_reason')->nullable()->after('completed_at');

            $table->index('reviewer_user_id');
        });

        DB::table('tasks')->whereNull('original_due_date')->update(['original_due_date' => DB::raw('due_date')]);

        Schema::table('task_status_histories', function (Blueprint $table) {
            // submitted | approved | returned for review-related moves, null otherwise.
            $table->string('decision', 20)->nullable()->after('reason');
        });

        Schema::create('task_collaborators', function (Blueprint $table) {
            $table->id();
            $table->foreignId('task_id')->constrained('tasks')->cascadeOnDelete();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->timestamps();

            $table->unique(['task_id', 'user_id']);
            $table->index('user_id');
        });

        Schema::create('task_comments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('task_id')->constrained('tasks')->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->text('body');
            $table->timestamps();

            $table->index('task_id');
        });

        Schema::create('task_deadline_changes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('task_id')->constrained('tasks')->cascadeOnDelete();
            $table->date('from_date');
            $table->date('to_date');
            $table->text('reason');
            // pending | approved | rejected
            $table->string('status', 20)->default('pending');
            $table->foreignId('requested_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('decided_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('decided_at')->nullable();
            $table->text('decision_note')->nullable();
            $table->timestamps();

            $table->index(['task_id', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('task_deadline_changes');
        Schema::dropIfExists('task_comments');
        Schema::dropIfExists('task_collaborators');

        Schema::table('task_status_histories', function (Blueprint $table) {
            $table->dropColumn('decision');
        });

        Schema::table('tasks', function (Blueprint $table) {
            $table->dropConstrainedForeignId('reviewer_user_id');
            $table->dropColumn(['estimated_hours', 'expected_output', 'original_due_date', 'delay_reason']);
        });
    }
};
