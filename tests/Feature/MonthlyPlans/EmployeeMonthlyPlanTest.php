<?php

namespace Tests\Feature\MonthlyPlans;

use App\Authorization\DataScope;
use App\Models\EmployeeProfile;
use App\Models\MonthlyPlan;
use App\Models\OrganizationalUnit;
use App\Models\Project;
use App\Models\User;
use App\Services\MonthlyPlans\MonthlyPlanMetrics;
use App\Services\MonthlyPlans\MonthlyPlanService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Concerns\InteractsWithAccessControl;
use Tests\TestCase;

class EmployeeMonthlyPlanTest extends TestCase
{
    use InteractsWithAccessControl, RefreshDatabase;

    private const PERMISSIONS = [
        'monthly_plans.view',
        'monthly_plans.create',
        'monthly_plans.update',
        'monthly_plans.approve_plan',
        'monthly_plans.submit_commitment',
        'monthly_plans.review_commitment',
        'monthly_plans.close',
        'monthly_plans.manage_evidence',
    ];

    private OrganizationalUnit $unit;

    protected function setUp(): void
    {
        parent::setUp();

        $this->syncPermissions();
        $this->unit = OrganizationalUnit::factory()->create();
    }

    private function createEmployeeUser(string $name = 'Employee User'): User
    {
        $user = $this->userWithPermissions(self::PERMISSIONS, DataScope::All);
        $user->update(['name' => $name]);

        return $user;
    }

    public function test_employee_can_create_monthly_plan_with_expected_deliverables_and_daily_commitments(): void
    {
        $employee = $this->createEmployeeUser('Alice Engineer');
        $manager = $this->createEmployeeUser('Bob Manager');

        $monday = now()->startOfMonth();
        $friday = $monday->copy()->addDays(4);

        $payload = [
            'plan_scope' => 'employee',
            'title' => 'Sprint 42 Individual Plan',
            'notes' => 'Focusing on payments microservice integration.',
            'expected_monthly_deliverables' => '1. Complete Stripe integration\n2. Pass all webhook integration tests\n3. Deploy to staging',
            'period_start' => $monday->toDateString(),
            'period_end' => $friday->toDateString(),
            'organizational_unit_id' => $this->unit->id,
            'owner_user_id' => $employee->id,
            'reviewer_user_id' => $manager->id,
            'commitments' => [
                [
                    'title' => 'Design Stripe checkout session schema',
                    'expected_output' => 'Schema and migration merged',
                    'priority' => 'high',
                    'due_date' => $monday->toDateString(),
                    'estimated_hours' => '4.0',
                    'assignee_user_id' => $employee->id,
                    'requires_evidence' => false,
                ],
                [
                    'title' => 'Implement webhook listener',
                    'expected_output' => 'Passing end-to-end webhook tests',
                    'priority' => 'critical',
                    'due_date' => $monday->copy()->addDays(2)->toDateString(),
                    'estimated_hours' => '6.0',
                    'assignee_user_id' => $employee->id,
                    'requires_evidence' => true,
                ],
            ],
        ];

        $response = $this->actingAs($employee)->post('/monthly-plans', $payload);
        $response->assertRedirect();

        $plan = MonthlyPlan::query()->where('owner_user_id', $employee->id)->firstOrFail();

        $this->assertSame('employee', $plan->plan_scope);
        $this->assertTrue($plan->isEmployeePlan());
        $this->assertFalse($plan->isProjectPlan());
        $this->assertSame('1. Complete Stripe integration\n2. Pass all webhook integration tests\n3. Deploy to staging', $plan->expected_monthly_deliverables);
        $this->assertSame($manager->id, $plan->reviewer_user_id);
        $this->assertNull($plan->project_id);
        $this->assertSame(2, $plan->commitments()->count());

        $firstCommitment = $plan->commitments()->orderBy('due_date')->first();
        $this->assertSame('Design Stripe checkout session schema', $firstCommitment->title);
        $this->assertSame('Schema and migration merged', $firstCommitment->expected_output);
        $this->assertSame($monday->toDateString(), $firstCommitment->due_date?->toDateString());
    }

    public function test_period_snaps_to_the_full_calendar_month(): void
    {
        $employee = $this->createEmployeeUser();
        $manager = $this->createEmployeeUser();

        // A mid-month start must still produce a full-month period.
        $midMonth = now()->startOfMonth()->addDays(10);

        $payload = [
            'plan_scope' => 'employee',
            'title' => 'Mid-month plan',
            'expected_monthly_deliverables' => 'Deliver the monthly milestone',
            'period_start' => $midMonth->toDateString(),
            'period_end' => $midMonth->copy()->addDays(3)->toDateString(),
            'organizational_unit_id' => $this->unit->id,
            'owner_user_id' => $employee->id,
            'reviewer_user_id' => $manager->id,
            'commitments' => [
                [
                    'title' => 'Monthly deployment and sanity check',
                    'expected_output' => 'Deployment verified live',
                    'priority' => 'critical',
                    'due_date' => $midMonth->toDateString(),
                    'estimated_hours' => '4.0',
                    'assignee_user_id' => $employee->id,
                ],
            ],
        ];

        $this->actingAs($employee)->post('/monthly-plans', $payload)->assertRedirect();

        $plan = MonthlyPlan::query()->where('owner_user_id', $employee->id)->firstOrFail();
        $this->assertSame(now()->startOfMonth()->toDateString(), $plan->period_start?->toDateString());
        // An explicit end inside the same month is kept as-is.
        $this->assertSame($midMonth->copy()->addDays(3)->toDateString(), $plan->period_end?->toDateString());
    }

    public function test_period_end_cannot_cross_into_the_next_month(): void
    {
        $employee = $this->createEmployeeUser();
        $manager = $this->createEmployeeUser();

        $payload = [
            'plan_scope' => 'employee',
            'title' => 'Spilling plan',
            'period_start' => now()->startOfMonth()->toDateString(),
            'period_end' => now()->endOfMonth()->copy()->addDay()->toDateString(),
            'organizational_unit_id' => $this->unit->id,
            'owner_user_id' => $employee->id,
            'reviewer_user_id' => $manager->id,
            'commitments' => [],
        ];

        $this->actingAs($employee)->post('/monthly-plans', $payload)->assertSessionHasErrors('period_end');
        $this->assertSame(0, MonthlyPlan::query()->where('owner_user_id', $employee->id)->count());
    }

    public function test_two_different_employees_in_same_unit_can_create_plans_for_the_same_week(): void
    {
        $employee1 = $this->createEmployeeUser('Employee One');
        $employee2 = $this->createEmployeeUser('Employee Two');
        $manager = $this->createEmployeeUser('Team Manager');

        $monday = now()->startOfMonth();

        // Employee 1 creates plan
        $this->actingAs($employee1)->post('/monthly-plans', [
            'plan_scope' => 'employee',
            'expected_monthly_deliverables' => 'Weekly tasks 1',
            'period_start' => $monday->toDateString(),
            'period_end' => $monday->copy()->addDays(4)->toDateString(),
            'organizational_unit_id' => $this->unit->id,
            'owner_user_id' => $employee1->id,
            'reviewer_user_id' => $manager->id,
            'commitments' => [
                [
                    'title' => 'Task for employee 1',
                    'expected_output' => 'Completed task 1',
                    'priority' => 'medium',
                    'assignee_user_id' => $employee1->id,
                    'due_date' => $monday->toDateString(),
                ],
            ],
        ])->assertRedirect();

        // Employee 2 creates plan for the same week in the same unit
        $this->actingAs($employee2)->post('/monthly-plans', [
            'plan_scope' => 'employee',
            'expected_monthly_deliverables' => 'Weekly tasks 2',
            'period_start' => $monday->toDateString(),
            'period_end' => $monday->copy()->addDays(4)->toDateString(),
            'organizational_unit_id' => $this->unit->id,
            'owner_user_id' => $employee2->id,
            'reviewer_user_id' => $manager->id,
            'commitments' => [
                [
                    'title' => 'Task for employee 2',
                    'expected_output' => 'Completed task 2',
                    'priority' => 'medium',
                    'assignee_user_id' => $employee2->id,
                    'due_date' => $monday->toDateString(),
                ],
            ],
        ])->assertRedirect();

        $this->assertSame(2, MonthlyPlan::query()->where('plan_scope', 'employee')->count());
    }

    public function test_same_employee_cannot_create_duplicate_plan_for_the_same_week(): void
    {
        $employee = $this->createEmployeeUser();
        $manager = $this->createEmployeeUser();

        $monday = now()->startOfMonth();

        $payload = [
            'plan_scope' => 'employee',
            'title' => 'Initial Plan',
            'expected_monthly_deliverables' => 'Work',
            'period_start' => $monday->toDateString(),
            'period_end' => $monday->copy()->addDays(4)->toDateString(),
            'organizational_unit_id' => $this->unit->id,
            'owner_user_id' => $employee->id,
            'reviewer_user_id' => $manager->id,
            'commitments' => [
                [
                    'title' => 'Task',
                    'expected_output' => 'Output',
                    'priority' => 'medium',
                    'assignee_user_id' => $employee->id,
                    'due_date' => $monday->toDateString(),
                ],
            ],
        ];

        $this->actingAs($employee)->post('/monthly-plans', $payload)->assertRedirect();

        // Attempting to create a second plan for the same period as the same employee
        $response = $this->actingAs($employee)->post('/monthly-plans', $payload);
        $response->assertSessionHasErrors(['period_start']);
    }

    public function test_default_manager_resolution_from_reporting_manager_profile(): void
    {
        $managerUser = $this->createEmployeeUser('Reporting Manager');
        $employeeUser = $this->createEmployeeUser('Team Member');

        $managerProfile = EmployeeProfile::factory()->create([
            'user_id' => $managerUser->id,
            'organizational_unit_id' => $this->unit->id,
        ]);

        EmployeeProfile::factory()->create([
            'user_id' => $employeeUser->id,
            'organizational_unit_id' => $this->unit->id,
            'reporting_manager_id' => $managerProfile->id,
        ]);

        /** @var MonthlyPlanService $service */
        $service = app(MonthlyPlanService::class);
        $resolvedManagerId = $service->resolveDefaultManagerUserId($employeeUser);

        $this->assertSame($managerUser->id, $resolvedManagerId);
    }

    public function test_manager_can_review_and_approve_employee_monthly_plan(): void
    {
        $employee = $this->createEmployeeUser('Employee');
        $manager = $this->createEmployeeUser('Manager');

        $monday = now()->startOfMonth();

        $plan = MonthlyPlan::factory()->create([
            'plan_scope' => 'employee',
            'owner_user_id' => $employee->id,
            'reviewer_user_id' => $manager->id,
            'organizational_unit_id' => $this->unit->id,
            'project_id' => null,
            'period_start' => $monday->toDateString(),
            'period_end' => $monday->copy()->addDays(4)->toDateString(),
            'status' => 'draft',
        ]);

        $plan->commitments()->create([
            'title' => 'Draft commitment',
            'expected_output' => 'Draft output',
            'priority' => 'medium',
            'assignee_user_id' => $employee->id,
            'due_date' => $monday->toDateString(),
            'status' => 'planned',
        ]);

        // Employee submits plan
        $this->actingAs($employee)->post("/monthly-plans/{$plan->id}/submit")->assertRedirect();
        $this->assertSame('pending_approval', $plan->fresh()->status);

        // Manager approves plan
        $this->actingAs($manager)->post("/monthly-plans/{$plan->id}/approve")->assertRedirect();
        $this->assertSame('active', $plan->fresh()->status);
    }

    public function test_employee_can_record_actual_output_and_submit_commitment(): void
    {
        $employee = $this->createEmployeeUser('Developer');
        $manager = $this->createEmployeeUser('Lead');

        $monday = now()->startOfMonth();

        $plan = MonthlyPlan::factory()->create([
            'plan_scope' => 'employee',
            'owner_user_id' => $employee->id,
            'reviewer_user_id' => $manager->id,
            'organizational_unit_id' => $this->unit->id,
            'status' => 'active',
            'period_start' => $monday->toDateString(),
            'period_end' => $monday->copy()->addDays(4)->toDateString(),
        ]);

        $commitment = $plan->commitments()->create([
            'title' => 'Build Docker compose',
            'assignee_user_id' => $employee->id,
            'status' => 'planned',
            'expected_output' => 'Docker compose file ready',
            'priority' => 'medium',
            'due_date' => $monday->toDateString(),
            'requires_evidence' => false,
        ]);

        // Start commitment
        $this->actingAs($employee)->post("/monthly-plans/{$plan->id}/commitments/{$commitment->id}/start")->assertRedirect();
        $this->assertSame('in_progress', $commitment->fresh()->status);

        // Record actual output
        $this->actingAs($employee)->post("/monthly-plans/{$plan->id}/commitments/{$commitment->id}/actual", [
            'actual_output' => 'Docker compose tested with Redis and Postgres containers',
            'actual_completed_date' => $monday->toDateString(),
        ])->assertRedirect();

        $this->assertSame('Docker compose tested with Redis and Postgres containers', $commitment->fresh()->actual_output);

        // Submit commitment to manager with required notes
        $this->actingAs($employee)->post("/monthly-plans/{$plan->id}/commitments/{$commitment->id}/submit", [
            'notes' => 'Ready for code review',
        ])->assertRedirect();

        $this->assertSame('submitted', $commitment->fresh()->status);

        // Manager reviews and approves
        $this->actingAs($manager)->post("/monthly-plans/{$plan->id}/commitments/{$commitment->id}/approve", [
            'notes' => 'Great work!',
        ])->assertRedirect();

        $this->assertSame('approved', $commitment->fresh()->status);
    }

    public function test_metrics_summarises_commitments_without_a_daily_breakdown(): void
    {
        $employee = $this->createEmployeeUser();

        $plan = MonthlyPlan::factory()->create([
            'plan_scope' => 'employee',
            'owner_user_id' => $employee->id,
            'period_start' => now()->startOfMonth()->toDateString(),
            'period_end' => now()->endOfMonth()->toDateString(),
            'status' => 'active',
        ]);

        $plan->commitments()->create([
            'title' => 'Task A',
            'expected_output' => 'Output A',
            'priority' => 'high',
            'due_date' => now()->startOfMonth()->toDateString(),
            'status' => 'planned',
            'estimated_hours' => 4.0,
        ]);
        $plan->commitments()->create([
            'title' => 'Task B',
            'expected_output' => 'Output B',
            'priority' => 'medium',
            'due_date' => now()->startOfMonth()->copy()->addDays(3)->toDateString(),
            'status' => 'approved',
            'estimated_hours' => 2.0,
        ]);

        /** @var MonthlyPlanMetrics $metricsService */
        $metricsService = app(MonthlyPlanMetrics::class);
        $metrics = $metricsService->for($plan);

        // Monthly plans have no day columns: the breakdown is gone entirely.
        $this->assertArrayNotHasKey('daily_breakdown', $metrics);
        $this->assertSame(2, $metrics['total']);
        $this->assertSame(2, $metrics['planned']); // 'planned' is the running count of all commitments
        $this->assertSame(1, $metrics['approved']);
        $this->assertSame(6.0, (float) $metrics['estimated_hours']);
    }

    public function test_user_without_project_or_department_permissions_has_plan_options_gated_in_form(): void
    {
        $basicUser = $this->userWithPermissions([
            'monthly_plans.view',
            'monthly_plans.create',
            'monthly_plans.update',
        ], DataScope::All);

        $response = $this->actingAs($basicUser)->get('/monthly-plans/create');
        $response->assertOk();

        $response->assertInertia(fn (Assert $page) => $page
            ->component('monthly-plans/form')
            ->where('can.planProject', false)
            ->where('can.planDepartment', false)
            ->where('defaults.plan_scope', 'employee')
        );
    }

    public function test_user_without_project_permission_cannot_submit_project_monthly_plan(): void
    {
        $basicUser = $this->userWithPermissions([
            'monthly_plans.view',
            'monthly_plans.create',
            'monthly_plans.update',
            'projects.view',
        ], DataScope::All);

        $project = Project::factory()->create([
            'organizational_unit_id' => $this->unit->id,
            'status' => 'active',
        ]);

        $payload = [
            'plan_scope' => 'project',
            'project_id' => $project->id,
            'period_start' => now()->startOfMonth()->toDateString(),
            'period_end' => now()->endOfMonth()->toDateString(),
            'owner_user_id' => $basicUser->id,
            'reviewer_user_id' => $basicUser->id,
            'commitments' => [
                [
                    'title' => 'Project milestone task',
                    'expected_output' => 'Completed',
                    'due_date' => now()->endOfMonth()->toDateString(),
                ],
            ],
        ];

        $response = $this->actingAs($basicUser)->post('/monthly-plans', $payload);
        $response->assertSessionHasErrors(['plan_scope']);
    }

    public function test_user_without_department_permission_cannot_submit_department_monthly_plan(): void
    {
        $basicUser = $this->userWithPermissions([
            'monthly_plans.view',
            'monthly_plans.create',
            'monthly_plans.update',
        ], DataScope::All);

        $payload = [
            'plan_scope' => 'unit',
            'organizational_unit_id' => $this->unit->id,
            'period_start' => now()->startOfMonth()->toDateString(),
            'period_end' => now()->endOfMonth()->toDateString(),
            'owner_user_id' => $basicUser->id,
            'reviewer_user_id' => $basicUser->id,
            'commitments' => [
                [
                    'title' => 'Department task',
                    'expected_output' => 'Completed',
                    'due_date' => now()->endOfMonth()->toDateString(),
                ],
            ],
        ];

        $response = $this->actingAs($basicUser)->post('/monthly-plans', $payload);
        $response->assertSessionHasErrors(['plan_scope']);
    }

    public function test_user_with_project_permission_can_submit_project_monthly_plan(): void
    {
        $projectManager = $this->userWithPermissions([
            'monthly_plans.view',
            'monthly_plans.create',
            'monthly_plans.update',
            'projects.view',
            'projects.update',
        ], DataScope::All);

        $project = Project::factory()->create([
            'organizational_unit_id' => $this->unit->id,
            'status' => 'active',
        ]);

        $payload = [
            'plan_scope' => 'project',
            'project_id' => $project->id,
            'period_start' => now()->startOfMonth()->toDateString(),
            'period_end' => now()->endOfMonth()->toDateString(),
            'owner_user_id' => $projectManager->id,
            'reviewer_user_id' => $projectManager->id,
            'commitments' => [
                [
                    'title' => 'Project milestone task',
                    'expected_output' => 'Completed',
                    'due_date' => now()->endOfMonth()->toDateString(),
                ],
            ],
        ];

        $response = $this->actingAs($projectManager)->post('/monthly-plans', $payload);
        $response->assertSessionDoesntHaveErrors();
        $response->assertRedirect();
    }

    public function test_user_with_department_permission_can_submit_department_monthly_plan(): void
    {
        $deptLead = $this->userWithPermissions([
            'monthly_plans.view',
            'monthly_plans.create',
            'monthly_plans.update',
            'organizational_units.update',
        ], DataScope::All);

        $payload = [
            'plan_scope' => 'unit',
            'organizational_unit_id' => $this->unit->id,
            'period_start' => now()->startOfMonth()->toDateString(),
            'period_end' => now()->endOfMonth()->toDateString(),
            'owner_user_id' => $deptLead->id,
            'reviewer_user_id' => $deptLead->id,
            'commitments' => [
                [
                    'title' => 'Department task',
                    'expected_output' => 'Completed',
                    'due_date' => now()->endOfMonth()->toDateString(),
                ],
            ],
        ];

        $response = $this->actingAs($deptLead)->post('/monthly-plans', $payload);
        $response->assertSessionDoesntHaveErrors();
        $response->assertRedirect();
    }
}
