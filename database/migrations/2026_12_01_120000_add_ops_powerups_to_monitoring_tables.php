<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('project_task_escalations', function (Blueprint $table): void {
            if (! Schema::hasColumn('project_task_escalations', 'is_pinned')) {
                $table->boolean('is_pinned')->default(false)->after('status');
            }
            if (! Schema::hasColumn('project_task_escalations', 'pinned_at')) {
                $table->timestamp('pinned_at')->nullable()->after('is_pinned');
            }
            if (! Schema::hasColumn('project_task_escalations', 'ops_private_note')) {
                $table->text('ops_private_note')->nullable()->after('review_note');
            }

            $table->index(['is_pinned', 'status'], 'pte_pinned_status_idx');
        });

        Schema::table('project_monitoring_questions', function (Blueprint $table): void {
            if (! Schema::hasColumn('project_monitoring_questions', 'question_type')) {
                $table->string('question_type', 32)->default('info_request')->after('asked_by');
            }
            if (! Schema::hasColumn('project_monitoring_questions', 'suggested_user_id')) {
                $table->foreignId('suggested_user_id')->nullable()->after('question_type')->constrained('users')->nullOnDelete();
            }
        });
    }

    public function down(): void
    {
        Schema::table('project_monitoring_questions', function (Blueprint $table): void {
            if (Schema::hasColumn('project_monitoring_questions', 'suggested_user_id')) {
                $table->dropConstrainedForeignId('suggested_user_id');
            }
            if (Schema::hasColumn('project_monitoring_questions', 'question_type')) {
                $table->dropColumn('question_type');
            }
        });

        Schema::table('project_task_escalations', function (Blueprint $table): void {
            $table->dropIndex('pte_pinned_status_idx');
            foreach (['ops_private_note', 'pinned_at', 'is_pinned'] as $col) {
                if (Schema::hasColumn('project_task_escalations', $col)) {
                    $table->dropColumn($col);
                }
            }
        });
    }
};
