<?php

namespace Tests\Feature\Performance;

use App\Models\EmployeeProfile;
use App\Models\OrganizationalUnit;
use App\Models\PerformanceReview;
use App\Models\User;
use App\Services\Performance\CycleService;
use DomainException;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\BuildsPerformanceData;
use Tests\Concerns\InteractsWithAccessControl;
use Tests\TestCase;

class PerformanceCycleTest extends TestCase
{
    use BuildsPerformanceData;
    use InteractsWithAccessControl;
    use RefreshDatabase;

    private function team(): array
    {
        $managerUser = User::factory()->create();
        $manager = $this->profile($managerUser);
        $employeeUser = User::factory()->create();
        $employee = $this->profile($employeeUser, ['reporting_manager_id' => $manager->id]);

        return [$manager, $employee, $managerUser, $employeeUser];
    }

    public function test_opening_a_cycle_creates_one_review_per_eligible_employee_and_never_duplicates(): void
    {
        [$manager, $employee] = $this->team();
        $admin = $this->userWithPermissions(['performance.configure']);
        $cycle = $this->cycle(['scope_type' => 'employees']);
        $cycle->participants()->create(['employee_profile_id' => $employee->id]);

        $first = app(CycleService::class)->open($cycle, $admin);
        $second = app(CycleService::class)->open($cycle->refresh(), $admin);

        $this->assertSame(1, $first['created']);
        $this->assertSame(0, $second['created']);
        $this->assertSame(1, $second['existing']);
        $this->assertSame(1, PerformanceReview::query()->where('performance_cycle_id', $cycle->id)->count());

        $review = PerformanceReview::query()->where('employee_profile_id', $employee->id)->firstOrFail();
        $this->assertSame('self_assessment', $review->status);
        $this->assertSame($manager->user_id, $review->reviewer_id);
        $this->assertSame('open', $cycle->refresh()->status);
    }

    public function test_employees_without_a_reviewer_or_an_account_are_reported_not_silently_skipped(): void
    {
        $orphan = EmployeeProfile::factory()->create(['user_id' => User::factory()->create()->id]);
        $noAccount = EmployeeProfile::factory()->create(['user_id' => null]);
        $admin = $this->userWithPermissions(['performance.configure']);
        $cycle = $this->cycle(['scope_type' => 'employees']);
        $cycle->participants()->createMany([['employee_profile_id' => $orphan->id], ['employee_profile_id' => $noAccount->id]]);

        $preview = app(CycleService::class)->preview($cycle);
        $report = app(CycleService::class)->open($cycle, $admin);

        $this->assertCount(2, $preview['blocked']);
        $this->assertSame(0, $report['created']);
        $this->assertCount(2, $report['skipped']);
        $this->assertSame(0, PerformanceReview::query()->count());
    }

    public function test_a_unit_lead_is_the_reviewer_when_there_is_no_reporting_manager(): void
    {
        $leadUser = User::factory()->create();
        $lead = $this->profile($leadUser);
        $unit = OrganizationalUnit::factory()->create(['lead_employee_profile_id' => $lead->id]);
        $employee = $this->profile(null, ['organizational_unit_id' => $unit->id]);
        $cycle = $this->cycle(['scope_type' => 'units']);
        $cycle->participants()->create(['organizational_unit_id' => $unit->id]);

        app(CycleService::class)->open($cycle, $this->userWithPermissions(['performance.configure']));

        $this->assertSame($leadUser->id, PerformanceReview::query()->where('employee_profile_id', $employee->id)->value('reviewer_id'));
    }

    public function test_a_cycle_cannot_be_closed_while_reviews_are_unfinished_and_a_closed_cycle_stays_closed(): void
    {
        [, $employee] = $this->team();
        $admin = $this->userWithPermissions(['performance.configure']);
        $cycle = $this->cycle(['scope_type' => 'employees']);
        $cycle->participants()->create(['employee_profile_id' => $employee->id]);
        app(CycleService::class)->open($cycle, $admin);

        try {
            app(CycleService::class)->close($cycle->refresh(), $admin);
            $this->fail('Unfinished reviews must block closing.');
        } catch (DomainException) {
            $this->addToAssertionCount(1);
        }

        PerformanceReview::query()->update(['status' => 'cancelled']);
        app(CycleService::class)->close($cycle->refresh(), $admin);

        $this->expectException(DomainException::class);
        app(CycleService::class)->open($cycle->refresh(), $admin);
    }

    public function test_only_people_with_the_configure_permission_can_manage_cycles(): void
    {
        $plain = $this->userWithPermissions(['performance.view']);
        $admin = $this->userWithPermissions(['performance.configure']);
        $payload = ['name' => 'FY27', 'period_start' => '2027-01-01', 'period_end' => '2027-12-31', 'self_assessment_due' => '2027-12-10', 'manager_due' => '2027-12-20',
            'approval_due' => '2027-12-31', 'requires_self_assessment' => true, 'scope_type' => 'all'];

        $this->actingAs($plain)->post(route('performance.cycles.store'), $payload)->assertForbidden();
        $this->actingAs($admin)->post(route('performance.cycles.store'), $payload)->assertRedirect();
        $this->assertDatabaseHas('performance_cycles', ['name' => 'FY27', 'status' => 'draft']);
    }

    public function test_one_review_per_employee_per_cycle_is_enforced_by_the_database(): void
    {
        [, $employee] = $this->team();
        $cycle = $this->cycle();
        $this->newReview($employee, null, 'draft', ['performance_cycle_id' => $cycle->id]);

        $this->expectException(UniqueConstraintViolationException::class);
        $this->newReview($employee, null, 'draft', ['performance_cycle_id' => $cycle->id]);
    }

    public function test_creating_a_review_with_a_cycle_uses_cycle_dates_and_workflow_not_an_adhoc_draft(): void
    {
        [$manager, $employee] = $this->team();
        $actor = $this->userWithPermissions(['performance.view', 'performance.create', 'performance.configure']);
        $cycle = $this->cycle(['scope_type' => 'employees', 'status' => 'draft']);
        $cycle->participants()->create(['employee_profile_id' => $employee->id]);

        $this->actingAs($actor)
            ->post(route('performance.store'), [
                'performance_cycle_id' => $cycle->id,
                'employee_profile_id' => $employee->id,
            ])
            ->assertRedirect();

        $review = PerformanceReview::query()->where('performance_cycle_id', $cycle->id)->where('employee_profile_id', $employee->id)->firstOrFail();
        $this->assertSame('self_assessment', $review->status);
        $this->assertSame($cycle->name, $review->title);
        $this->assertNotSame(PerformanceReview::DRAFT, $review->status);
        $this->assertSame($manager->user_id, $review->reviewer_id);
        $this->assertSame('open', $cycle->refresh()->status);
    }

    public function test_creating_a_cycle_review_rejects_employees_outside_scope_or_duplicates(): void
    {
        [, $employee] = $this->team();
        $outsider = $this->profile();
        $actor = $this->userWithPermissions(['performance.view', 'performance.create', 'performance.configure']);
        $cycle = $this->cycle(['scope_type' => 'employees', 'status' => 'open', 'opened_at' => now()]);
        $cycle->participants()->create(['employee_profile_id' => $employee->id]);
        app(CycleService::class)->open($cycle, $actor);

        $this->actingAs($actor)
            ->from(route('performance.create', ['cycle_id' => $cycle->id]))
            ->post(route('performance.store'), [
                'performance_cycle_id' => $cycle->id,
                'employee_profile_id' => $outsider->id,
            ])
            ->assertRedirect()
            ->assertSessionHasErrors('employee_profile_id');

        $this->actingAs($actor)
            ->from(route('performance.create', ['cycle_id' => $cycle->id]))
            ->post(route('performance.store'), [
                'performance_cycle_id' => $cycle->id,
                'employee_profile_id' => $employee->id,
            ])
            ->assertRedirect()
            ->assertSessionHasErrors('employee_profile_id');
    }
}
