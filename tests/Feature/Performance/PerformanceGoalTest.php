<?php

namespace Tests\Feature\Performance;

use App\Models\OrganizationalUnit;
use App\Models\PerformanceGoal;
use App\Models\User;
use App\Services\Performance\GoalService;
use DomainException;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Tests\Concerns\BuildsPerformanceData;
use Tests\Concerns\InteractsWithAccessControl;
use Tests\TestCase;

class PerformanceGoalTest extends TestCase
{
    use BuildsPerformanceData;
    use InteractsWithAccessControl;
    use RefreshDatabase;

    private function goalData(array $overrides = []): array
    {
        return ['goal_type' => 'employee', 'title' => 'Reduce ticket backlog', 'measure_type' => 'numeric', 'baseline' => 0, 'target_value' => 10, 'unit' => 'tickets', 'deadline' => now()->addMonths(3)->toDateString(), ...$overrides];
    }

    public function test_a_goal_is_proposed_by_one_side_and_agreed_by_the_other_never_the_proposer(): void
    {
        $employeeUser = User::factory()->create();
        $employee = $this->profile($employeeUser);
        $manager = $this->reviewer();
        $service = app(GoalService::class);

        $goal = $service->create($this->goalData(['employee_profile_id' => $employee->id]), $employeeUser);
        $service->propose($goal, $employeeUser, $manager);

        $this->assertFalse($employeeUser->can('agree', $goal), 'The proposer cannot agree their own goal.');
        $this->assertTrue($manager->can('agree', $goal));

        try {
            $service->agree($goal, $employeeUser);
            $this->fail('The proposer agreed their own goal.');
        } catch (DomainException) {
            $this->addToAssertionCount(1);
        }

        $service->agree($goal->refresh(), $manager);
        $this->assertSame('agreed', $goal->refresh()->status);
        $this->assertNotNull($goal->agreed_at);
    }

    public function test_progress_is_derived_from_updates_and_updates_are_append_only(): void
    {
        $employeeUser = User::factory()->create();
        $employee = $this->profile($employeeUser);
        $manager = $this->reviewer();
        $service = app(GoalService::class);
        $goal = $service->create($this->goalData(['employee_profile_id' => $employee->id]), $employeeUser);
        $service->propose($goal, $employeeUser, $manager);
        $service->agree($goal->refresh(), $manager);

        $service->recordProgress($goal->refresh(), 5, 'Halfway', $employeeUser);
        $this->assertSame(50, $goal->refresh()->progressPercent());

        $service->recordProgress($goal, 20, null, $employeeUser);
        $this->assertSame(100, $goal->refresh()->progressPercent(), 'Progress is capped at 100.');
        $this->assertSame(2, $goal->updates()->count());

        if (DB::getDriverName() !== 'pgsql') {
            return;
        }

        DB::beginTransaction();

        try {
            DB::table('performance_goal_updates')->update(['value' => 0]);
            $this->fail('Progress history must be append-only.');
        } catch (QueryException) {
            $this->addToAssertionCount(1);
        } finally {
            DB::rollBack();
        }
    }

    public function test_progress_cannot_be_recorded_on_a_goal_that_is_not_agreed(): void
    {
        $employeeUser = User::factory()->create();
        $employee = $this->profile($employeeUser);
        $goal = app(GoalService::class)->create($this->goalData(['employee_profile_id' => $employee->id]), $employeeUser);

        $this->assertFalse($employeeUser->can('recordProgress', $goal));
        $this->expectException(DomainException::class);
        app(GoalService::class)->recordProgress($goal, 3, null, $employeeUser);
    }

    public function test_weights_of_agreed_goals_in_a_cycle_cannot_exceed_one_hundred(): void
    {
        $employeeUser = User::factory()->create();
        $employee = $this->profile($employeeUser);
        $manager = $this->reviewer();
        $cycle = $this->cycle();
        $service = app(GoalService::class);

        foreach ([60, 40] as $weight) {
            $goal = $service->create($this->goalData(['employee_profile_id' => $employee->id, 'performance_cycle_id' => $cycle->id, 'weight' => $weight]), $employeeUser);
            $service->propose($goal, $employeeUser, $manager);
            $service->agree($goal->refresh(), $manager);
        }

        $extra = $service->create($this->goalData(['employee_profile_id' => $employee->id, 'performance_cycle_id' => $cycle->id, 'weight' => 10]), $employeeUser);
        $service->propose($extra, $employeeUser, $manager);

        $this->expectException(ValidationException::class);
        $service->agree($extra->refresh(), $manager);
    }

    public function test_only_agreed_goals_count_in_a_review(): void
    {
        $employeeUser = User::factory()->create();
        $employee = $this->profile($employeeUser);
        $manager = $this->reviewer();
        $review = $this->newReview($employee, $manager);
        $service = app(GoalService::class);

        $agreed = $service->create($this->goalData(['employee_profile_id' => $employee->id, 'performance_review_id' => $review->id, 'title' => 'Agreed one']), $manager);
        $service->propose($agreed, $manager, $employeeUser);
        $service->agree($agreed->refresh(), $employeeUser);
        $service->create($this->goalData(['employee_profile_id' => $employee->id, 'performance_review_id' => $review->id, 'title' => 'Still a draft']), $manager);

        $this->assertSame(['Agreed one'], $service->forReview($review)->pluck('title')->all());
        $this->assertSame(['Still a draft'], $service->pendingForReview($review)->pluck('title')->all());
    }

    public function test_an_employee_cannot_declare_their_own_goal_achieved_and_a_changed_target_needs_new_agreement(): void
    {
        $employeeUser = User::factory()->create();
        $employee = $this->profile($employeeUser);
        $manager = $this->reviewer();
        $service = app(GoalService::class);
        $goal = $service->create($this->goalData(['employee_profile_id' => $employee->id]), $employeeUser);
        $service->propose($goal, $employeeUser, $manager);
        $service->agree($goal->refresh(), $manager);

        $this->assertFalse($employeeUser->can('finish', $goal));
        $this->assertTrue($manager->can('finish', $goal));

        $service->update($goal->refresh(), ['target_value' => 99], $manager);
        $this->assertSame('proposed', $goal->refresh()->status);
        $this->assertNull($goal->agreed_at);
    }

    public function test_team_objectives_are_visible_to_unit_members_but_not_to_other_units(): void
    {
        $unit = OrganizationalUnit::factory()->create();
        $otherUnit = OrganizationalUnit::factory()->create();
        $memberUser = User::factory()->create();
        $this->profile($memberUser, ['organizational_unit_id' => $unit->id]);
        $outsiderUser = User::factory()->create();
        $this->profile($outsiderUser, ['organizational_unit_id' => $otherUnit->id]);
        $goal = PerformanceGoal::query()->create(['goal_type' => 'team', 'organizational_unit_id' => $unit->id, 'title' => 'Team goal', 'measure_type' => 'boolean', 'deadline' => '2026-12-31', 'status' => 'agreed', 'agreed_at' => now()]);

        $this->assertTrue($memberUser->can('view', $goal));
        $this->assertFalse($outsiderUser->can('view', $goal));
    }

    public function test_the_database_requires_an_owner_for_every_goal(): void
    {
        if (DB::getDriverName() !== 'pgsql') {
            $this->markTestSkipped('Needs PostgreSQL: owner CHECK constraint is Postgres-only.');
        }

        $this->expectException(QueryException::class);
        PerformanceGoal::query()->create(['goal_type' => 'employee', 'title' => 'Orphan', 'measure_type' => 'boolean', 'deadline' => '2026-12-31', 'status' => 'draft']);
    }

    public function test_a_percentage_target_must_be_between_one_and_one_hundred(): void
    {
        $this->expectException(ValidationException::class);
        app(GoalService::class)->create($this->goalData(['employee_profile_id' => $this->profile()->id, 'measure_type' => 'percentage', 'target_value' => 150]), User::factory()->create());
    }
}
