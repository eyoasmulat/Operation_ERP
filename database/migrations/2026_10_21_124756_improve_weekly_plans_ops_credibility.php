<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('weekly_plans', function (Blueprint $table) {
            // Per-plan capacity (hours an assignee is expected to have this week). Null = no capacity checks.
            $table->decimal('capacity_hours_per_assignee', 8, 2)->nullable()->after('reviewer_user_id');
        });

        Schema::table('weekly_commitments', function (Blueprint $table) {
            $table->decimal('estimated_hours', 8, 2)->nullable()->after('due_date');
            $table->unsignedTinyInteger('progress_percent')->nullable()->after('estimated_hours');
            $table->text('check_in_notes')->nullable()->after('progress_percent');
            $table->timestamp('checked_in_at')->nullable()->after('check_in_notes');
            $table->foreignId('meeting_id')->nullable()->after('project_deliverable_id')->constrained('meetings')->nullOnDelete();
            $table->text('amendment_note')->nullable()->after('variance_reason');
            $table->foreignId('carried_to_commitment_id')->nullable()->after('carried_from_commitment_id')->constrained('weekly_commitments')->nullOnDelete();
            $table->timestamp('evidence_acknowledged_at')->nullable()->after('reviewed_by');
            $table->foreignId('evidence_acknowledged_by')->nullable()->after('evidence_acknowledged_at')->constrained('users')->nullOnDelete();

            $table->index('meeting_id');
        });
    }

    public function down(): void
    {
        Schema::table('weekly_commitments', function (Blueprint $table) {
            $table->dropConstrainedForeignId('evidence_acknowledged_by');
            $table->dropColumn('evidence_acknowledged_at');
            $table->dropConstrainedForeignId('carried_to_commitment_id');
            $table->dropColumn('amendment_note');
            $table->dropConstrainedForeignId('meeting_id');
            $table->dropColumn(['checked_in_at', 'check_in_notes', 'progress_percent', 'estimated_hours']);
        });

        Schema::table('weekly_plans', function (Blueprint $table) {
            $table->dropColumn('capacity_hours_per_assignee');
        });
    }
};
