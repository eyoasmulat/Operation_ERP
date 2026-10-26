<?php

namespace Tests\Concerns;

use App\Models\EmployeeProfile;
use App\Models\PerformanceCycle;
use App\Models\PerformanceRating;
use App\Models\PerformanceReview;
use App\Models\User;
use App\Services\Performance\ReviewAssessmentService;

/** Builders for the performance tests (no factories exist for these models). Needs InteractsWithAccessControl. */
trait BuildsPerformanceData
{
    protected function profile(?User $user = null, array $attributes = []): EmployeeProfile
    {
        $user ??= User::factory()->create();

        return EmployeeProfile::factory()->create(['user_id' => $user->id, ...$attributes]);
    }

    /** A manager who can act as reviewer (has an employee record too). */
    protected function reviewer(): User
    {
        $user = $this->userWithPermissions(['performance.view', 'performance.create', 'performance.update']);
        $this->profile($user);

        return $user;
    }

    protected function approver(): User
    {
        $user = $this->userWithPermissions(['performance.view', 'performance.approve']);
        $this->profile($user);

        return $user;
    }

    protected function cycle(array $attributes = []): PerformanceCycle
    {
        return PerformanceCycle::query()->create([
            'name' => 'FY test '.uniqid(),
            'period_start' => '2026-01-01',
            'period_end' => '2026-12-31',
            'self_assessment_due' => now()->addDays(10)->toDateString(),
            'manager_due' => now()->addDays(20)->toDateString(),
            'approval_due' => now()->addDays(30)->toDateString(),
            'requires_self_assessment' => true,
            'status' => 'draft',
            'scope_type' => 'all',
            ...$attributes,
        ]);
    }

    protected function newReview(EmployeeProfile $employee, ?User $reviewer, string $status = PerformanceReview::MANAGER_ASSESSMENT, array $attributes = []): PerformanceReview
    {
        return PerformanceReview::query()->create([
            'employee_profile_id' => $employee->id,
            'reviewer_id' => $reviewer?->id,
            'title' => 'Review '.uniqid(),
            'period_start' => '2026-01-01',
            'period_end' => '2026-12-31',
            'due_date' => now()->addDays(20)->toDateString(),
            'manager_due' => now()->addDays(20)->toDateString(),
            'approval_due' => now()->addDays(30)->toDateString(),
            'self_assessment_due' => now()->addDays(10)->toDateString(),
            'status' => $status,
            ...$attributes,
        ]);
    }

    /** Fills everything the manager must provide, as a person would (explicit ratings and written considerations). */
    protected function fillManagerSide(PerformanceReview $review, int $overall = 4): PerformanceReview
    {
        $service = app(ReviewAssessmentService::class);
        $ratings = $service->criteriaFor($review, PerformanceRating::MANAGER)->mapWithKeys(fn ($c) => [$c->id => ['rating' => 4, 'comment' => null]])->all();
        $text = 'Weighed carefully against the agreed targets.';

        return $service->saveManager($review, $ratings, $overall, 'A clear summary that explains the rating.', [
            'agreed_targets' => $text, 'complexity' => $text, 'quality' => $text, 'scope_changes' => 'none', 'context' => $text,
        ]);
    }

    protected function fillSelfSide(PerformanceReview $review): PerformanceReview
    {
        $service = app(ReviewAssessmentService::class);
        $ratings = $service->criteriaFor($review, PerformanceRating::SELF)->mapWithKeys(fn ($c) => [$c->id => ['rating' => 3, 'comment' => null]])->all();

        return $service->saveSelf($review, $ratings, 'My own summary of the year.');
    }
}
