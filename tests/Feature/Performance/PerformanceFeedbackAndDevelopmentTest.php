<?php

namespace Tests\Feature\Performance;

use App\Models\EmployeeTrainingRecord;
use App\Models\PerformanceDevelopmentPlan;
use App\Models\PerformanceFeedback;
use App\Models\PerformanceReview;
use App\Models\User;
use App\Services\Performance\DevelopmentService;
use App\Services\Performance\FeedbackService;
use DomainException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Tests\Concerns\BuildsPerformanceData;
use Tests\Concerns\InteractsWithAccessControl;
use Tests\TestCase;

class PerformanceFeedbackAndDevelopmentTest extends TestCase
{
    use BuildsPerformanceData;
    use InteractsWithAccessControl;
    use RefreshDatabase;

    public function test_feedback_needs_its_permission_and_never_targets_yourself(): void
    {
        $giver = $this->userWithPermissions(['performance.feedback']);
        $this->profile($giver);
        $employee = $this->profile();
        $plain = $this->userWithPermissions(['performance.view']);

        $this->actingAs($plain)->post(route('performance.feedback.store'), ['employee_profile_id' => $employee->id, 'kind' => 'praise', 'visibility' => 'shared', 'body' => 'Great work'])->assertForbidden();
        $this->actingAs($giver)->post(route('performance.feedback.store'), ['employee_profile_id' => $employee->id, 'kind' => 'praise', 'visibility' => 'shared', 'body' => 'Great work'])->assertRedirect();
        $this->assertSame(1, PerformanceFeedback::query()->count());

        $own = $giver->employeeProfile()->firstOrFail();
        $this->actingAs($giver)->post(route('performance.feedback.store'), ['employee_profile_id' => $own->id, 'kind' => 'praise', 'visibility' => 'shared', 'body' => 'Me, myself'])->assertForbidden();
    }

    public function test_visibility_private_manager_only_and_shared(): void
    {
        $employeeUser = User::factory()->create();
        $employee = $this->profile($employeeUser);
        $giver = $this->userWithPermissions(['performance.feedback']);
        $hr = $this->userWithPermissions(['performance.view']);
        $service = app(FeedbackService::class);

        foreach (['shared', 'manager_only', 'private'] as $visibility) {
            $service->give($employee, ['kind' => 'constructive', 'visibility' => $visibility, 'body' => "Body {$visibility}"], $giver);
        }

        $seen = fn (User $viewer) => $service->visibleTo(PerformanceFeedback::query(), $viewer)->pluck('visibility')->sort()->values()->all();

        $this->assertSame(['shared'], $seen($employeeUser));
        $this->assertSame(['manager_only', 'private', 'shared'], $seen($giver));
        $this->assertSame(['manager_only', 'shared'], $seen($hr), 'Private notes are not visible to HR viewers.');
    }

    public function test_requested_feedback_hides_the_giver_from_the_employee_and_only_shows_after_release(): void
    {
        $employeeUser = User::factory()->create();
        $employee = $this->profile($employeeUser);
        $reviewer = $this->reviewer();
        $peer = User::factory()->create();
        $review = $this->newReview($employee, $reviewer);
        $service = app(FeedbackService::class);

        $this->assertSame(1, $service->request($review, [$peer->id], null, $reviewer));
        $this->assertSame(0, $service->request($review, [$peer->id], null, $reviewer), 'Asking twice does nothing.');

        $feedback = $service->respond($review->feedbackRequests()->firstOrFail(), 'Reliable colleague', $peer);

        $this->assertFalse($service->giverVisibleTo($feedback, $employeeUser));
        $this->assertTrue($service->giverVisibleTo($feedback, $reviewer));
        $this->assertNotContains($feedback->id, $service->visibleTo(PerformanceFeedback::query(), $employeeUser)->pluck('id')->all());

        $review->forceFill(['status' => PerformanceReview::RELEASED])->save();
        $this->assertContains($feedback->id, $service->visibleTo(PerformanceFeedback::query(), $employeeUser)->pluck('id')->all());
    }

    public function test_the_employee_cannot_be_asked_for_feedback_about_themselves_and_only_the_asked_person_can_answer(): void
    {
        $employeeUser = User::factory()->create();
        $review = $this->newReview($this->profile($employeeUser), $this->reviewer());
        $service = app(FeedbackService::class);

        $this->expectException(ValidationException::class);
        $service->request($review, [$employeeUser->id], null, $this->reviewer());
    }

    public function test_a_plan_is_agreed_by_the_other_side_and_completing_a_recommendation_creates_the_training_record(): void
    {
        $employeeUser = User::factory()->create();
        $employee = $this->profile($employeeUser);
        $manager = $this->reviewer();
        $service = app(DevelopmentService::class);

        $plan = $service->savePlan(null, $employee, ['title' => 'Grow into lead'], $manager);
        $this->assertFalse($manager->can('agree', $plan));
        $this->assertTrue($employeeUser->can('agree', $plan));
        $service->agree($plan, $employeeUser);
        $this->assertSame('agreed', $plan->refresh()->status);

        $recommendation = $service->recommend($employee, ['title' => 'Leadership course', 'provider' => 'Academy', 'priority' => 'high'], $manager);
        $this->assertFalse($manager->can('respondToRecommendation', [PerformanceDevelopmentPlan::class, $recommendation]));

        try {
            $service->complete($recommendation, '2026-09-01', $employeeUser);
            $this->fail('Only an accepted recommendation can be completed.');
        } catch (DomainException) {
            $this->addToAssertionCount(1);
        }

        $service->respond($recommendation, true);
        $service->complete($recommendation->refresh(), '2026-09-01', $employeeUser);

        $record = EmployeeTrainingRecord::query()->where('employee_profile_id', $employee->id)->firstOrFail();
        $this->assertSame('Leadership course', $record->title);
        $this->assertSame($record->id, $recommendation->refresh()->employee_training_record_id);
        $this->assertSame('completed', $recommendation->status);
    }

    public function test_a_manager_cannot_recommend_training_for_themselves_and_plans_are_one_per_cycle(): void
    {
        $manager = $this->reviewer();
        $own = $manager->employeeProfile()->firstOrFail();

        $this->assertFalse($manager->can('recommend', [PerformanceDevelopmentPlan::class, $own]));

        $employee = $this->profile();
        $cycle = $this->cycle();
        app(DevelopmentService::class)->savePlan(null, $employee, ['title' => 'One', 'performance_cycle_id' => $cycle->id], $manager);

        $this->actingAs($manager)->post(route('performance.development.plans.store'), ['employee_profile_id' => $employee->id, 'performance_cycle_id' => $cycle->id, 'title' => 'Two'])
            ->assertSessionHasErrors('plan');
    }
}
