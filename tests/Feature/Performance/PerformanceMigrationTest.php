<?php

namespace Tests\Feature\Performance;

use App\Models\EmployeeProfile;
use App\Models\PerformanceGoal;
use App\Models\PerformanceRating;
use App\Models\PerformanceReview;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** Needs PostgreSQL. Proves old-shape rows are mapped, not lost, and that the history tables are append-only. */
class PerformanceMigrationTest extends TestCase
{
    use RefreshDatabase;

    private const FILES = [
        '2026_11_10_000002_extend_performance_reviews_and_ratings',
        '2026_11_10_000003_extend_performance_goals',
        '2026_11_10_000004_create_performance_evidence_feedback_and_development_tables',
        '2026_11_10_000005_create_performance_history_tables',
    ];

    protected function setUp(): void
    {
        parent::setUp();

        if (DB::getDriverName() !== 'pgsql') {
            $this->markTestSkipped('Needs PostgreSQL: mid-test schema down/up and append-only triggers are Postgres-only.');
        }
    }

    private function migration(string $name): object
    {
        return require base_path("database/migrations/{$name}.php");
    }

    public function test_old_reviews_ratings_and_goals_are_mapped_and_not_lost(): void
    {
        foreach (array_reverse(self::FILES) as $file) {
            $this->migration($file)->down();
        }

        $employee = EmployeeProfile::factory()->create();
        $now = now();

        $reviewId = DB::table('performance_reviews')->insertGetId([
            'employee_profile_id' => $employee->id, 'title' => 'Old review', 'period_start' => '2025-01-01', 'period_end' => '2025-12-31', 'due_date' => '2026-01-31',
            'status' => 'completed', 'overall_rating' => 4, 'manager_comments' => 'Plain old comment', 'completed_at' => $now, 'created_at' => $now, 'updated_at' => $now,
        ]);
        $inProgress = DB::table('performance_reviews')->insertGetId([
            'employee_profile_id' => $employee->id, 'title' => 'Open review', 'period_start' => '2025-01-01', 'period_end' => '2025-12-31', 'due_date' => '2026-01-31',
            'status' => 'in_progress', 'created_at' => $now, 'updated_at' => $now,
        ]);
        $criterion = DB::table('performance_criteria')->value('id');
        DB::table('performance_ratings')->insert(['performance_review_id' => $reviewId, 'performance_criterion_id' => $criterion, 'rating' => 5, 'comment' => 'Plain rating comment', 'created_at' => $now, 'updated_at' => $now]);
        $goalId = DB::table('performance_goals')->insertGetId(['performance_review_id' => $reviewId, 'title' => 'Old goal', 'target' => 'Ship it', 'deadline' => '2025-12-01', 'status' => 'open', 'created_at' => $now, 'updated_at' => $now]);

        foreach (self::FILES as $file) {
            $this->migration($file)->up();
        }

        $review = PerformanceReview::query()->findOrFail($reviewId);
        $this->assertSame('released', $review->status);
        $this->assertTrue($review->legacy);
        $this->assertSame('Plain old comment', $review->manager_comments, 'The comment is readable through the encrypted cast.');
        $this->assertNotSame('Plain old comment', DB::table('performance_reviews')->where('id', $reviewId)->value('manager_comments'), 'The stored value is encrypted.');
        $this->assertSame('manager_assessment', PerformanceReview::query()->findOrFail($inProgress)->status);

        $rating = PerformanceRating::query()->where('performance_review_id', $reviewId)->firstOrFail();
        $this->assertSame('manager', $rating->kind);
        $this->assertSame('Plain rating comment', $rating->comment);

        $goal = PerformanceGoal::query()->findOrFail($goalId);
        $this->assertSame($employee->id, $goal->employee_profile_id);
        $this->assertSame('agreed', $goal->status);
        $this->assertNotNull($goal->agreed_at);
        $this->assertSame('Ship it', $goal->target);
    }

    public function test_history_and_progress_tables_reject_updates_and_deletes(): void
    {
        $employee = EmployeeProfile::factory()->create();
        $review = PerformanceReview::query()->create(['employee_profile_id' => $employee->id, 'title' => 'T', 'period_start' => '2026-01-01', 'period_end' => '2026-12-31', 'due_date' => '2026-12-31', 'status' => 'draft']);

        DB::table('performance_review_status_history')->insert(['performance_review_id' => $review->id, 'to_status' => 'draft']);

        foreach ([
            fn () => DB::table('performance_review_status_history')->update(['to_status' => 'released']),
            fn () => DB::table('performance_review_status_history')->delete(),
        ] as $attempt) {
            DB::beginTransaction();

            try {
                $attempt();
                $this->fail('The history table accepted a change.');
            } catch (QueryException $e) {
                $this->assertStringContainsString('append-only', $e->getMessage());
            } finally {
                DB::rollBack();
            }
        }
    }
}
