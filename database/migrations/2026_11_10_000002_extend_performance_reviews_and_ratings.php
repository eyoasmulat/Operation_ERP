<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Extends the MVP tables; nothing is dropped. Backfill (the only change to existing rows):
 *  - draft stays draft, in_progress becomes manager_assessment, completed becomes released (legacy = true);
 *  - narrative text (manager comments, rating comments) is encrypted at rest like the new narrative fields.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('performance_reviews', 'performance_cycle_id')) {
            Schema::table('performance_reviews', function (Blueprint $table) {
                $table->foreignId('performance_cycle_id')->nullable()->after('id')->constrained('performance_cycles')->restrictOnDelete();
                $table->foreignId('approver_id')->nullable()->after('reviewer_id')->constrained('users')->nullOnDelete();
                $table->date('self_assessment_due')->nullable();
                $table->date('manager_due')->nullable();
                $table->date('approval_due')->nullable();
                $table->boolean('legacy')->default(false);
                $table->text('self_summary')->nullable(); // encrypted by the model
                $table->timestamp('self_submitted_at')->nullable();
                $table->text('manager_summary')->nullable(); // encrypted
                $table->text('considerations')->nullable(); // encrypted JSON: the five factors the manager must weigh
                $table->timestamp('manager_submitted_at')->nullable();
                $table->foreignId('manager_submitted_by')->nullable()->constrained('users')->nullOnDelete();
                $table->timestamp('approved_at')->nullable();
                $table->foreignId('approved_by')->nullable()->constrained('users')->nullOnDelete();
                $table->timestamp('released_at')->nullable();
                $table->foreignId('released_by')->nullable()->constrained('users')->nullOnDelete();
                $table->timestamp('acknowledged_at')->nullable();
                $table->text('acknowledgement_comment')->nullable(); // encrypted
                $table->text('return_reason')->nullable(); // encrypted
                $table->timestamp('cancelled_at')->nullable();

                $table->unique(['performance_cycle_id', 'employee_profile_id'], 'performance_reviews_cycle_employee_unique');
                $table->index(['reviewer_id', 'status']);
                $table->index(['approver_id', 'status']);
            });
        }

        if (! Schema::hasColumn('performance_ratings', 'kind')) {
            Schema::table('performance_ratings', function (Blueprint $table) {
                $table->string('kind', 10)->default('manager')->after('performance_criterion_id'); // manager | self
            });
        }

        Schema::table('performance_ratings', function (Blueprint $table) {
            $table->unique(['performance_review_id', 'performance_criterion_id', 'kind'], 'performance_ratings_review_criterion_kind_unique');
            $table->dropUnique('performance_ratings_review_criterion_unique');
        });

        $this->backfill();
    }

    public function down(): void
    {
        Schema::table('performance_ratings', function (Blueprint $table) {
            $table->dropUnique('performance_ratings_review_criterion_kind_unique');
        });

        DB::table('performance_ratings')->where('kind', 'self')->delete();

        Schema::table('performance_ratings', function (Blueprint $table) {
            $table->unique(['performance_review_id', 'performance_criterion_id'], 'performance_ratings_review_criterion_unique');
            $table->dropColumn('kind');
        });

        Schema::table('performance_reviews', function (Blueprint $table) {
            $table->dropUnique('performance_reviews_cycle_employee_unique');
            $table->dropIndex(['reviewer_id', 'status']);
            $table->dropIndex(['approver_id', 'status']);
            $table->dropConstrainedForeignId('performance_cycle_id');
            $table->dropConstrainedForeignId('approver_id');
            $table->dropConstrainedForeignId('manager_submitted_by');
            $table->dropConstrainedForeignId('approved_by');
            $table->dropConstrainedForeignId('released_by');
            $table->dropColumn(['self_assessment_due', 'manager_due', 'approval_due', 'legacy', 'self_summary', 'self_submitted_at', 'manager_summary',
                'considerations', 'manager_submitted_at', 'approved_at', 'released_at', 'acknowledged_at', 'acknowledgement_comment', 'return_reason', 'cancelled_at']);
        });
    }

    private function backfill(): void
    {
        DB::table('performance_reviews')->where('status', 'in_progress')->update(['status' => 'manager_assessment']);

        DB::table('performance_reviews')->where('status', 'completed')->update([
            'status' => 'released',
            'legacy' => true,
            'manager_submitted_at' => DB::raw('completed_at'),
            'manager_submitted_by' => DB::raw('completed_by'),
            'approved_at' => DB::raw('completed_at'),
            'released_at' => DB::raw('completed_at'),
        ]);

        DB::table('performance_reviews')->whereNotNull('manager_comments')->orderBy('id')->each(function ($row): void {
            DB::table('performance_reviews')->where('id', $row->id)->update([
                'manager_comments' => Crypt::encryptString($row->manager_comments),
            ]);
        });

        DB::table('performance_ratings')->whereNotNull('comment')->orderBy('id')->each(function ($row): void {
            DB::table('performance_ratings')->where('id', $row->id)->update(['comment' => Crypt::encryptString($row->comment)]);
        });
    }
};
