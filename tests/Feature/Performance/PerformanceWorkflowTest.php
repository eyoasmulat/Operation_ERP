<?php

namespace Tests\Feature\Performance;

use App\Models\PerformanceReview;
use App\Models\PerformanceReviewSnapshot;
use App\Models\User;
use App\Services\Performance\ReviewWorkflow;
use DomainException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Concerns\BuildsPerformanceData;
use Tests\Concerns\InteractsWithAccessControl;
use Tests\TestCase;

class PerformanceWorkflowTest extends TestCase
{
    use BuildsPerformanceData;
    use InteractsWithAccessControl;
    use RefreshDatabase;

    private function submitted(): array
    {
        $employeeUser = User::factory()->create();
        $employee = $this->profile($employeeUser);
        $reviewer = $this->reviewer();
        $approver = $this->approver();
        $review = $this->fillManagerSide($this->newReview($employee, $reviewer, PerformanceReview::MANAGER_ASSESSMENT, ['approver_id' => $approver->id]));
        app(ReviewWorkflow::class)->submitManager($review, $reviewer);

        return [$review->fresh(), $employeeUser, $reviewer, $approver];
    }

    public function test_the_full_path_from_self_assessment_to_acknowledgement_keeps_every_version(): void
    {
        $cycle = $this->cycle(['status' => 'open']);
        $employeeUser = User::factory()->create();
        $employee = $this->profile($employeeUser);
        $reviewer = $this->reviewer();
        $approver = $this->approver();
        $review = $this->newReview($employee, $reviewer, PerformanceReview::SELF_ASSESSMENT, ['performance_cycle_id' => $cycle->id, 'approver_id' => $approver->id]);
        $workflow = app(ReviewWorkflow::class);

        $workflow->submitSelf($this->fillSelfSide($review)->refresh(), $employeeUser);
        $this->assertSame('manager_assessment', $review->refresh()->status);

        $this->fillManagerSide($review);
        $workflow->submitManager($review->refresh(), $reviewer);
        $this->assertSame('pending_approval', $review->refresh()->status);

        $workflow->approve($review, $approver);
        $workflow->release($review->refresh(), $approver);
        $workflow->acknowledge($review->refresh(), $employeeUser, 'Thanks');

        $review->refresh();
        $this->assertSame('released', $review->status);
        $this->assertNotNull($review->acknowledged_at);
        $this->assertSame(['self_submitted', 'manager_submitted', 'approved', 'released'], PerformanceReviewSnapshot::query()->where('performance_review_id', $review->id)->orderBy('version')->pluck('event')->all());
        $this->assertSame(4, $review->statusHistory()->count());
    }

    public function test_the_reviewer_cannot_approve_their_own_assessment_and_the_employee_cannot_approve_at_all(): void
    {
        [$review, $employeeUser, $reviewer, $approver] = $this->submitted();

        $this->assertFalse($reviewer->can('approve', $review));
        $this->assertFalse($employeeUser->can('approve', $review));
        $this->assertTrue($approver->can('approve', $review));

        $this->expectException(DomainException::class);
        app(ReviewWorkflow::class)->approve($review, $reviewer);
    }

    public function test_reviewer_and_approver_must_be_different_people_and_never_the_employee(): void
    {
        $employeeUser = User::factory()->create();
        $employee = $this->profile($employeeUser);
        $reviewer = $this->reviewer();
        $review = $this->newReview($employee, $reviewer);
        $workflow = app(ReviewWorkflow::class);

        $errors = fn (callable $call) => rescue(fn () => $call() ?? [], fn ($e) => $e instanceof ValidationException ? $e->errors() : throw $e, false);

        $this->assertArrayHasKey('reviewer', $errors(fn () => $workflow->reassign($review, $reviewer, $employeeUser->id, null)));
        $this->assertArrayHasKey('approver', $errors(fn () => $workflow->reassign($review, $reviewer, $reviewer->id, $reviewer->id)));
        $this->assertArrayHasKey('approver', $errors(fn () => $workflow->reassign($review, $reviewer, null, $employeeUser->id)));
    }

    public function test_manager_submission_needs_every_consideration_and_every_rating(): void
    {
        $employee = $this->profile();
        $reviewer = $this->reviewer();
        $this->approver();
        $review = $this->newReview($employee, $reviewer);

        try {
            app(ReviewWorkflow::class)->submitManager($review, $reviewer);
            $this->fail('An empty assessment must not be submittable.');
        } catch (ValidationException $e) {
            $keys = array_keys($e->errors());
            $this->assertContains('ratings', $keys);
            $this->assertContains('overall_rating', $keys);
            foreach (['agreed_targets', 'complexity', 'quality', 'scope_changes', 'context'] as $factor) {
                $this->assertContains("considerations.{$factor}", $keys);
            }
        }

        $filled = $this->fillManagerSide($review);
        $filled->forceFill(['considerations' => [...$filled->considerations, 'quality' => 'too short']])->save();

        $this->expectException(ValidationException::class);
        app(ReviewWorkflow::class)->submitManager($filled->refresh(), $reviewer);
    }

    public function test_return_needs_a_reason_and_the_manager_can_resubmit(): void
    {
        [$review, , $reviewer, $approver] = $this->submitted();
        $workflow = app(ReviewWorkflow::class);

        try {
            $workflow->returnToManager($review, $approver, '');
            $this->fail('A reason is required.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('reason', $e->errors());
        }

        $workflow->returnToManager($review, $approver, 'Please explain the complexity more.');
        $this->assertSame('returned', $review->refresh()->status);
        $this->assertTrue($reviewer->can('update', $review));

        $workflow->submitManager($review, $reviewer);
        $this->assertSame('pending_approval', $review->refresh()->status);
    }

    public function test_a_released_review_is_locked_and_an_amendment_keeps_the_released_version(): void
    {
        [$review, , $reviewer, $approver] = $this->submitted();
        $workflow = app(ReviewWorkflow::class);
        $workflow->approve($review, $approver);
        $workflow->release($review->refresh(), $approver);
        $review->refresh();

        $this->assertFalse($reviewer->can('update', $review));
        $this->actingAs($reviewer)->put(route('performance.update', $review), ['manager_summary' => 'Sneaky change'])->assertForbidden();

        try {
            $workflow->amend($review, $approver, 'short', 3, null);
            $this->fail('A real reason is required.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('reason', $e->errors());
        }

        $workflow->amend($review, $approver, 'Correcting a data-entry error in the rating.', 3, null);
        $versions = PerformanceReviewSnapshot::query()->where('performance_review_id', $review->id)->orderBy('version')->get();

        $this->assertSame('amended', $versions->last()->event);
        $this->assertSame(4, $versions->firstWhere('event', 'released')->payload['review']['overall_rating']);
        $this->assertSame(3, $versions->last()->payload['review']['overall_rating']);
    }

    public function test_a_stale_transition_is_refused(): void
    {
        [$review, , , $approver] = $this->submitted();
        $workflow = app(ReviewWorkflow::class);
        $copy = PerformanceReview::query()->findOrFail($review->id);

        $workflow->approve($review, $approver);

        $this->expectException(DomainException::class);
        $workflow->approve($copy, $approver);
    }

    public function test_the_employee_never_receives_manager_content_before_release(): void
    {
        [$review, $employeeUser, , $approver] = $this->submitted();
        $review->forceFill(['return_reason' => 'Private return reason'])->save();

        $this->actingAs($employeeUser)->get(route('performance.show', $review))->assertOk()
            ->assertInertia(fn (Assert $page) => $page->where('review.manager', null)->where('review.evidence', [])->where('review.approver', null));

        app(ReviewWorkflow::class)->approve($review, $approver);
        app(ReviewWorkflow::class)->release($review->refresh(), $approver);

        $this->actingAs($employeeUser)->get(route('performance.show', $review))->assertOk()
            ->assertInertia(fn (Assert $page) => $page->where('review.manager.overall_rating', 4)->where('review.can.acknowledge', true));
    }

    public function test_the_overall_rating_is_never_filled_in_for_the_manager(): void
    {
        $review = $this->newReview($this->profile(), $this->reviewer());

        $this->assertNull($review->overall_rating);
        $this->assertNull($review->refresh()->overall_rating);
    }
}
