<?php

namespace Tests\Feature\Performance;

use App\Models\AuditLog;
use App\Models\PerformanceReview;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\BuildsPerformanceData;
use Tests\Concerns\InteractsWithAccessControl;
use Tests\TestCase;

class PerformanceVisibilityTest extends TestCase
{
    use BuildsPerformanceData;
    use InteractsWithAccessControl;
    use RefreshDatabase;

    public function test_the_employee_sees_their_own_review_only_once_the_employee_stage_started(): void
    {
        $employeeUser = User::factory()->create();
        $employee = $this->profile($employeeUser);
        $review = $this->newReview($employee, $this->reviewer(), PerformanceReview::DRAFT);

        $this->actingAs($employeeUser)->get(route('performance.show', $review))->assertForbidden();

        $review->forceFill(['status' => PerformanceReview::SELF_ASSESSMENT])->save();
        $this->actingAs($employeeUser)->get(route('performance.show', $review))->assertOk();
    }

    public function test_other_employees_and_people_without_permission_cannot_open_a_review(): void
    {
        $review = $this->newReview($this->profile(), $this->reviewer(), PerformanceReview::SELF_ASSESSMENT);
        $colleague = User::factory()->create();
        $this->profile($colleague);
        $nobody = $this->userWithPermissions(['employees.view']);

        $this->actingAs($colleague)->get(route('performance.show', $review))->assertForbidden();
        $this->actingAs($nobody)->get(route('performance.show', $review))->assertForbidden();
    }

    public function test_the_assigned_reviewer_and_a_viewer_with_scope_can_open_it_and_nobody_sees_their_own_as_reviewer(): void
    {
        $reviewerUser = User::factory()->create();
        $reviewerProfile = $this->profile($reviewerUser);
        $review = $this->newReview($this->profile(), $reviewerUser, PerformanceReview::MANAGER_ASSESSMENT);
        $hr = $this->userWithPermissions(['performance.view']);

        $this->actingAs($reviewerUser)->get(route('performance.show', $review))->assertOk();
        $this->actingAs($hr)->get(route('performance.show', $review))->assertOk();

        $own = $this->newReview($reviewerProfile, $this->reviewer(), PerformanceReview::DRAFT);
        $this->assertFalse($reviewerUser->can('start', $own));
        $this->assertFalse($reviewerUser->can('update', $own));
    }

    public function test_the_list_only_contains_reviews_the_viewer_may_see(): void
    {
        $employeeUser = User::factory()->create();
        $employeeProfile = $this->profile($employeeUser);
        $mine = $this->newReview($employeeProfile, $this->reviewer(), PerformanceReview::SELF_ASSESSMENT);
        $draftOfMine = $this->newReview($employeeProfile, $this->reviewer(), PerformanceReview::DRAFT);
        $other = $this->newReview($this->profile(), $this->reviewer(), PerformanceReview::SELF_ASSESSMENT);

        $ids = PerformanceReview::query()->visibleTo($employeeUser)->pluck('id')->all();

        $this->assertContains($mine->id, $ids);
        $this->assertNotContains($draftOfMine->id, $ids);
        $this->assertNotContains($other->id, $ids);

        $this->actingAs($employeeUser)->getJson(route('performance.data', ['draw' => 1, 'start' => 0, 'length' => 25]))
            ->assertOk()->assertJsonPath('recordsFiltered', 1);
    }

    public function test_viewing_a_review_is_audited_once_and_all_performance_entries_are_sensitive(): void
    {
        $viewer = $this->userWithPermissions(['performance.view']);
        $review = $this->newReview($this->profile(), $this->reviewer());

        $this->actingAs($viewer)->get(route('performance.show', $review))->assertOk();
        $this->actingAs($viewer)->get(route('performance.show', $review))->assertOk();

        $this->assertSame(1, AuditLog::query()->where('event', 'performance_review.viewed')->where('causer_id', $viewer->id)->count());
        $this->assertTrue(AuditLog::query()->where('event', 'performance_review.created')->firstOrFail()->is_sensitive);
    }
}
