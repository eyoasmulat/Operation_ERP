<?php

namespace Tests\Feature\Performance;

use App\Models\AuditLog;
use App\Models\PerformanceReview;
use App\Models\User;
use App\Services\Notifications\ReminderScanner;
use App\Services\Performance\ReviewWorkflow;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\BuildsPerformanceData;
use Tests\Concerns\InteractsWithAccessControl;
use Tests\TestCase;

class PerformanceAuditAndNotificationTest extends TestCase
{
    use BuildsPerformanceData;
    use InteractsWithAccessControl;
    use RefreshDatabase;

    public function test_narrative_text_never_reaches_the_audit_table_or_is_stored_in_clear(): void
    {
        $reviewer = $this->reviewer();
        $approver = $this->approver();
        $review = $this->newReview($this->profile(), $reviewer, PerformanceReview::MANAGER_ASSESSMENT, ['approver_id' => $approver->id]);
        $review->forceFill(['manager_summary' => 'TOP-SECRET-SUMMARY', 'manager_comments' => 'TOP-SECRET-COMMENT', 'self_summary' => 'TOP-SECRET-SELF'])->save();
        $this->fillManagerSide($review);
        app(ReviewWorkflow::class)->submitManager($review->refresh(), $reviewer);
        app(ReviewWorkflow::class)->returnToManager($review->refresh(), $approver, 'TOP-SECRET-RETURN-REASON');

        $audit = json_encode(AuditLog::query()->get()->map->getAttributes()->all());
        $tables = json_encode([
            DB::table('performance_reviews')->get(), DB::table('performance_review_snapshots')->get(), DB::table('performance_review_status_history')->get(), DB::table('performance_ratings')->get(),
        ]);

        foreach (['TOP-SECRET-SUMMARY', 'TOP-SECRET-COMMENT', 'TOP-SECRET-SELF', 'TOP-SECRET-RETURN-REASON', 'Weighed carefully'] as $secret) {
            $this->assertStringNotContainsString($secret, $audit, "{$secret} leaked into the audit trail.");
            $this->assertStringNotContainsString($secret, $tables, "{$secret} is stored unencrypted.");
        }

        $this->assertTrue(AuditLog::query()->where('event', 'performance_review.manager_submitted')->exists());
        $this->assertTrue(AuditLog::query()->where('event', 'performance_review.returned')->exists());
    }

    public function test_submitting_for_approval_notifies_only_the_approver_without_any_review_content(): void
    {
        $reviewer = $this->reviewer();
        $approver = $this->approver();
        $review = $this->fillManagerSide($this->newReview($this->profile(), $reviewer, PerformanceReview::MANAGER_ASSESSMENT, ['approver_id' => $approver->id]));

        app(ReviewWorkflow::class)->submitManager($review, $reviewer);

        $this->assertSame(1, $approver->notifications()->count());
        $this->assertSame(0, $reviewer->notifications()->count());
        $this->assertStringNotContainsString('rating', strtolower(json_encode($approver->notifications()->first()->data)));
    }

    public function test_release_notifies_the_employee(): void
    {
        $employeeUser = User::factory()->create();
        $reviewer = $this->reviewer();
        $approver = $this->approver();
        $review = $this->fillManagerSide($this->newReview($this->profile($employeeUser), $reviewer, PerformanceReview::MANAGER_ASSESSMENT, ['approver_id' => $approver->id]));
        $workflow = app(ReviewWorkflow::class);
        $workflow->submitManager($review, $reviewer);
        $workflow->approve($review->refresh(), $approver);
        $workflow->release($review->refresh(), $approver);

        $this->assertSame(1, $employeeUser->notifications()->count());
    }

    public function test_due_reminders_are_sent_once_per_day_however_often_the_scanner_runs(): void
    {
        $employeeUser = User::factory()->create();
        $this->newReview($this->profile($employeeUser), $this->reviewer(), PerformanceReview::SELF_ASSESSMENT, ['self_assessment_due' => now()->subDay()->toDateString()]);

        app(ReminderScanner::class)->run();
        $first = $employeeUser->notifications()->count();
        app(ReminderScanner::class)->run();

        $this->assertGreaterThanOrEqual(1, $first);
        $this->assertSame($first, $employeeUser->notifications()->count(), 'The scanner must not duplicate reminders.');
    }
}
