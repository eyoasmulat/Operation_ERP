<?php

namespace Tests\Feature\WeeklyPlans;

use App\Authorization\DataScope;
use App\Models\EmployeeProfile;
use App\Models\OrganizationalUnit;
use App\Models\Project;
use App\Models\User;
use App\Models\WeeklyPlan;
use App\Services\WeeklyPlans\WeeklyPlanMetrics;
use App\Services\WeeklyPlans\WeeklyPlanService;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Concerns\InteractsWithAccessControl;
use Tests\TestCase;

class EmployeeWeeklyPlanTest extends TestCase
{
    use InteractsWithAccessControl, RefreshDatabase;

    private const PERMISSIONS = [
        'weekly_plans.view',
        'weekly_plans.create',
        'weekly_plans.update',
        'weekly_plans.approve_plan',
        'weekly_plans.submit_commitment',
        'weekly_plans.review_commitment',
        'weekly_plans.close',
        'weekly_plans.manage_evidence',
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

    public function test_employee_can_create_weekly_plan_with_expected_deliverables_and_daily_commitments(): void
    {
        $employee = $this->createEmployeeUser('Alice Engineer');
        $manager = $this->createEmployeeUser('Bob Manager');

        $monday = Carbon::parse('next monday');
        $friday = $monday->copy()->addDays(4);

        $payload = [
            'plan_scope' => 'employee',
            'title' => 'Sprint 42 Individual Plan',
            'notes' => 'Focusing on payments microservice integration.',
            'expected_weekly_deliverables' => '1. Complete Stripe integration\n2. Pass all webhook integration tests\n3. Deploy to staging',
            'include_saturday' => false,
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

        $response = $this->actingAs($employee)->post('/weekly-plans', $payload);
        $response->assertRedirect();

        $plan = WeeklyPlan::query()->where('owner_user_id', $employee->id)->firstOrFail();

        $this->assertSame('employee', $plan->plan_scope);
        $this->assertTrue($plan->isEmployeePlan());
        $this->assertFalse($plan->isProjectPlan());
        $this->assertFalse($plan->include_saturday);
        $this->assertSame('1. Complete Stripe integration\n2. Pass all webhook integration tests\n3. Deploy to staging', $plan->expected_weekly_deliverables);
        $this->assertSame($manager->id, $plan->reviewer_user_id);
        $this->assertNull($plan->project_id);
        $this->assertSame(2, $plan->commitments()->count());

        $firstCommitment = $plan->commitments()->orderBy('due_date')->first();
        $this->assertSame('Design Stripe checkout session schema', $firstCommitment->title);
        $this->assertSame('Schema and migration merged', $firstCommitment->expected_output);
        $this->assertSame($monday->toDateString(), $firstCommitment->due_date?->toDateString());
    }

    public function test_employee_plan_with_include_saturday_sets_period_end_to_saturday(): void
    {
        $employee = $this->createEmployeeUser();
        $manager = $this->createEmployeeUser();

        $monday = Carbon::parse('next monday');
        $saturday = $monday->copy()->addDays(5);

        $payload = [
            'plan_scope' => 'employee',
            'title' => 'Six-Day Work Week Plan',
            'expected_weekly_deliverables' => 'Deliver on Saturday maintenance window',
            'include_saturday' => true,
            'period_start' => $monday->toDateString(),
            'period_end' => $saturday->toDateString(),
            'organizational_unit_id' => $this->unit->id,
            'owner_user_id' => $employee->id,
            'reviewer_user_id' => $manager->id,
            'commitments' => [
                [
                    'title' => 'Saturday deployment and sanity check',
                    'expected_output' => 'Deployment verified live',
                    'priority' => 'critical',
                    'due_date' => $saturday->toDateString(),
                    'estimated_hours' => '4.0',
                    'assignee_user_id' => $employee->id,
                ],
            ],
        ];

        $this->actingAs($employee)->post('/weekly-plans', $payload)->assertRedirect();

        $plan = WeeklyPlan::query()->where('owner_user_id', $employee->id)->firstOrFail();
        $this->assertTrue($plan->include_saturday);
        $this->assertSame($saturday->toDateString(), $plan->period_end?->toDateString());
    }

    public function test_two_different_employees_in_same_unit_can_create_plans_for_the_same_week(): void
    {
        $employee1 = $this->createEmployeeUser('Employee One');
        $employee2 = $this->createEmployeeUser('Employee Two');
        $manager = $this->createEmployeeUser('Team Manager');

        $monday = Carbon::parse('next monday');

        // Employee 1 creates plan
        $this->actingAs($employee1)->post('/weekly-plans', [
            'plan_scope' => 'employee',
            'expected_weekly_deliverables' => 'Weekly tasks 1',
            'include_saturday' => false,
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
        $this->actingAs($employee2)->post('/weekly-plans', [
            'plan_scope' => 'employee',
            'expected_weekly_deliverables' => 'Weekly tasks 2',
            'include_saturday' => false,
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

        $this->assertSame(2, WeeklyPlan::query()->where('plan_scope', 'employee')->count());
    }

    public function test_same_employee_cannot_create_duplicate_plan_for_the_same_week(): void
    {
        $employee = $this->createEmployeeUser();
        $manager = $this->createEmployeeUser();

        $monday = Carbon::parse('next monday');

        $payload = [
            'plan_scope' => 'employee',
            'title' => 'Initial Plan',
            'expected_weekly_deliverables' => 'Work',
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

        $this->actingAs($employee)->post('/weekly-plans', $payload)->assertRedirect();

        // Attempting to create a second plan for the same period as the same employee
        $response = $this->actingAs($employee)->post('/weekly-plans', $payload);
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

        /** @var WeeklyPlanService $service */
        $service = app(WeeklyPlanService::class);
        $resolvedManagerId = $service->resolveDefaultManagerUserId($employeeUser);

        $this->assertSame($managerUser->id, $resolvedManagerId);
    }

    public function test_manager_can_review_and_approve_employee_weekly_plan(): void
    {
        $employee = $this->createEmployeeUser('Employee');
        $manager = $this->createEmployeeUser('Manager');

        $monday = Carbon::parse('next monday');

        $plan = WeeklyPlan::factory()->create([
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
        $this->actingAs($employee)->post("/weekly-plans/{$plan->id}/submit")->assertRedirect();
        $this->assertSame('pending_approval', $plan->fresh()->status);

        // Manager approves plan
        $this->actingAs($manager)->post("/weekly-plans/{$plan->id}/approve")->assertRedirect();
        $this->assertSame('active', $plan->fresh()->status);
    }

    public function test_employee_can_record_actual_output_and_submit_commitment(): void
    {
        $employee = $this->createEmployeeUser('Developer');
        $manager = $this->createEmployeeUser('Lead');

        $monday = Carbon::parse('next monday');

        $plan = WeeklyPlan::factory()->create([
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
        $this->actingAs($employee)->post("/weekly-plans/{$plan->id}/commitments/{$commitment->id}/start")->assertRedirect();
        $this->assertSame('in_progress', $commitment->fresh()->status);

        // Record actual output
        $this->actingAs($employee)->post("/weekly-plans/{$plan->id}/commitments/{$commitment->id}/actual", [
            'actual_output' => 'Docker compose tested with Redis and Postgres containers',
            'actual_completed_date' => $monday->toDateString(),
        ])->assertRedirect();

        $this->assertSame('Docker compose tested with Redis and Postgres containers', $commitment->fresh()->actual_output);

        // Submit commitment to manager with required notes
        $this->actingAs($employee)->post("/weekly-plans/{$plan->id}/commitments/{$commitment->id}/submit", [
            'notes' => 'Ready for code review',
        ])->assertRedirect();

        $this->assertSame('submitted', $commitment->fresh()->status);

        // Manager reviews and approves
        $this->actingAs($manager)->post("/weekly-plans/{$plan->id}/commitments/{$commitment->id}/approve", [
            'notes' => 'Great work!',
        ])->assertRedirect();

        $this->assertSame('approved', $commitment->fresh()->status);
    }

    public function test_metrics_computes_daily_breakdown(): void
    {
        $employee = $this->createEmployeeUser();
        $monday = Carbon::parse('next monday');

        $plan = WeeklyPlan::factory()->create([
            'plan_scope' => 'employee',
            'owner_user_id' => $employee->id,
            'period_start' => $monday->toDateString(),
            'period_end' => $monday->copy()->addDays(4)->toDateString(),
            'include_saturday' => false,
            'status' => 'active',
        ]);

        // 2 commitments on Monday (1 planned 4h, 1 approved 2h)
        $plan->commitments()->create([
            'title' => 'Task A',
            'expected_output' => 'Output A',
            'priority' => 'high',
            'due_date' => $monday->toDateString(),
            'status' => 'planned',
            'estimated_hours' => 4.0,
        ]);
        $plan->commitments()->create([
            'title' => 'Task B',
            'expected_output' => 'Output B',
            'priority' => 'medium',
            'due_date' => $monday->toDateString(),
            'status' => 'approved',
            'estimated_hours' => 2.0,
        ]);

        /** @var WeeklyPlanMetrics $metricsService */
        $metricsService = app(WeeklyPlanMetrics::class);
        $metrics = $metricsService->for($plan);

        $this->assertArrayHasKey('daily_breakdown', $metrics);
        $this->assertCount(5, $metrics['daily_breakdown']); // Mon to Fri

        $mondayMetrics = $metrics['daily_breakdown'][0];
        $this->assertSame('Monday', $mondayMetrics['day_name']);
        $this->assertSame($monday->toDateString(), $mondayMetrics['date']);
        $this->assertSame(1, $mondayMetrics['counts']['planned']);
        $this->assertSame(1, $mondayMetrics['counts']['approved']);
        $this->assertSame(6.0, $mondayMetrics['estimated_hours']);
    }

    public function test_user_without_project_or_department_permissions_has_plan_options_gated_in_form(): void
    {
        $basicUser = $this->userWithPermissions([
            'weekly_plans.view',
            'weekly_plans.create',
            'weekly_plans.update',
        ], DataScope::All);

        $response = $this->actingAs($basicUser)->get('/weekly-plans/create');
        $response->assertOk();

        $response->assertInertia(fn (Assert $page) => $page
            ->component('weekly-plans/form')
            ->where('can.planProject', false)
            ->where('can.planDepartment', false)
            ->where('defaults.plan_scope', 'employee')
        );
    }

    public function test_user_without_project_permission_cannot_submit_project_weekly_plan(): void
    {
        $basicUser = $this->userWithPermissions([
            'weekly_plans.view',
            'weekly_plans.create',
            'weekly_plans.update',
            'projects.view',
        ], DataScope::All);

        $project = Project::factory()->create([
            'organizational_unit_id' => $this->unit->id,
            'status' => 'active',
        ]);

        $payload = [
            'plan_scope' => 'project',
            'project_id' => $project->id,
            'period_start' => now()->startOfWeek()->toDateString(),
            'period_end' => now()->endOfWeek()->toDateString(),
            'owner_user_id' => $basicUser->id,
            'reviewer_user_id' => $basicUser->id,
            'commitments' => [
                [
                    'title' => 'Project milestone task',
                    'expected_output' => 'Completed',
                    'due_date' => now()->endOfWeek()->toDateString(),
                ],
            ],
        ];

        $response = $this->actingAs($basicUser)->post('/weekly-plans', $payload);
        $response->assertSessionHasErrors(['plan_scope']);
    }

    public function test_user_without_department_permission_cannot_submit_department_weekly_plan(): void
    {
        $basicUser = $this->userWithPermissions([
            'weekly_plans.view',
            'weekly_plans.create',
            'weekly_plans.update',
        ], DataScope::All);

        $payload = [
            'plan_scope' => 'unit',
            'organizational_unit_id' => $this->unit->id,
            'period_start' => now()->startOfWeek()->toDateString(),
            'period_end' => now()->endOfWeek()->toDateString(),
            'owner_user_id' => $basicUser->id,
            'reviewer_user_id' => $basicUser->id,
            'commitments' => [
                [
                    'title' => 'Department task',
                    'expected_output' => 'Completed',
                    'due_date' => now()->endOfWeek()->toDateString(),
                ],
            ],
        ];

        $response = $this->actingAs($basicUser)->post('/weekly-plans', $payload);
        $response->assertSessionHasErrors(['plan_scope']);
    }

    public function test_user_with_project_permission_can_submit_project_weekly_plan(): void
    {
        $projectManager = $this->userWithPermissions([
            'weekly_plans.view',
            'weekly_plans.create',
            'weekly_plans.update',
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
            'period_start' => now()->startOfWeek()->toDateString(),
            'period_end' => now()->endOfWeek()->toDateString(),
            'owner_user_id' => $projectManager->id,
            'reviewer_user_id' => $projectManager->id,
            'commitments' => [
                [
                    'title' => 'Project milestone task',
                    'expected_output' => 'Completed',
                    'due_date' => now()->endOfWeek()->toDateString(),
                ],
            ],
        ];

        $response = $this->actingAs($projectManager)->post('/weekly-plans', $payload);
        $response->assertSessionDoesntHaveErrors();
        $response->assertRedirect();
    }

    public function test_user_with_department_permission_can_submit_department_weekly_plan(): void
    {
        $deptLead = $this->userWithPermissions([
            'weekly_plans.view',
            'weekly_plans.create',
            'weekly_plans.update',
            'organizational_units.update',
        ], DataScope::All);

        $payload = [
            'plan_scope' => 'unit',
            'organizational_unit_id' => $this->unit->id,
            'period_start' => now()->startOfWeek()->toDateString(),
            'period_end' => now()->endOfWeek()->toDateString(),
            'owner_user_id' => $deptLead->id,
            'reviewer_user_id' => $deptLead->id,
            'commitments' => [
                [
                    'title' => 'Department task',
                    'expected_output' => 'Completed',
                    'due_date' => now()->endOfWeek()->toDateString(),
                ],
            ],
        ];

        $response = $this->actingAs($deptLead)->post('/weekly-plans', $payload);
        $response->assertSessionDoesntHaveErrors();
        $response->assertRedirect();
    }
}
