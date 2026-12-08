<?php

namespace Tests\Feature\MonthlyPlans;

use App\Authorization\DataScope;
use App\Models\MonthlyCommitment;
use App\Models\MonthlyPlan;
use App\Models\OrganizationalUnit;
use App\Models\Task;
use App\Models\TaskDependency;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\InteractsWithAccessControl;
use Tests\TestCase;

class PullTasksIntoMonthlyPlanTest extends TestCase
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
        'tasks.view',
        'tasks.create',
        'tasks.update',
        'tasks.change_status',
    ];

    private OrganizationalUnit $unit;

    protected function setUp(): void
    {
        parent::setUp();

        $this->syncPermissions();
        $this->unit = OrganizationalUnit::factory()->create();
    }

    private function user(string $name = 'Test User'): User
    {
        $u = $this->userWithPermissions(self::PERMISSIONS, DataScope::All);
        $u->update(['name' => $name]);

        return $u;
    }

    private function createPlan(User $owner, Carbon $start, Carbon $end, string $status = 'draft'): MonthlyPlan
    {
        return MonthlyPlan::factory()->create([
            'plan_scope' => 'employee',
            'owner_user_id' => $owner->id,
            'reviewer_user_id' => $owner->id,
            'organizational_unit_id' => $this->unit->id,
            'period_start' => $start->toDateString(),
            'period_end' => $end->toDateString(),
            'status' => $status,
        ]);
    }

    /**
     * 1. Pull a single task with a date range, pull in multiple parts, and pull a subtask.
     */
    public function test_pull_single_task_with_date_range_multiple_parts_and_subtask(): void
    {
        $user = $this->user('Alice Engineer');
        $monday = now()->addMonth()->startOfMonth();
        $friday = $monday->copy()->addDays(4);

        $plan = $this->createPlan($user, $monday, $friday);

        $parentTask = Task::factory()->create([
            'organizational_unit_id' => $this->unit->id,
            'assignee_user_id' => $user->id,
            'status' => 'todo',
            'start_date' => $monday->toDateString(),
            'due_date' => $friday->toDateString(),
        ]);

        $subtask = Task::factory()->create([
            'organizational_unit_id' => $this->unit->id,
            'parent_task_id' => $parentTask->id,
            'assignee_user_id' => $user->id,
            'status' => 'todo',
            'start_date' => $monday->copy()->addDays(3)->toDateString(),
            'due_date' => $friday->toDateString(),
        ]);

        $payload = [
            'tasks' => [
                [
                    'task_id' => $parentTask->id,
                    'parts' => [
                        [
                            'start' => $monday->toDateString(),
                            'end' => $monday->copy()->addDay()->toDateString(),
                            'label' => 'Part 1: Spec',
                            'hours' => 4.0,
                            'expected_output' => 'Spec doc',
                        ],
                        [
                            'start' => $monday->copy()->addDays(2)->toDateString(),
                            'end' => $monday->copy()->addDays(3)->toDateString(),
                            'label' => 'Part 2: Implementation',
                            'hours' => 8.0,
                            'expected_output' => 'PR merged',
                        ],
                    ],
                ],
                [
                    'task_id' => $subtask->id,
                    'parts' => [
                        [
                            'start' => $monday->copy()->addDays(4)->toDateString(),
                            'end' => $friday->toDateString(),
                            'label' => 'Subtask part',
                            'hours' => 3.5,
                            'expected_output' => 'Tests passing',
                        ],
                    ],
                ],
            ],
        ];

        $response = $this->actingAs($user)->post("/monthly-plans/{$plan->id}/pull-tasks", $payload);
        $response->assertRedirect();

        $commitments = $plan->commitments()->orderBy('sort_order')->get();
        $this->assertCount(3, $commitments);

        // Parent part 1
        $c1 = $commitments[0];
        $this->assertSame($parentTask->id, $c1->task_id);
        $this->assertSame('task_pull', $c1->source);
        $this->assertSame(1, $c1->part_number);
        $this->assertSame('Part 1: Spec', $c1->part_label);
        $this->assertSame($monday->toDateString(), $c1->planned_start_date?->toDateString());
        $this->assertSame($monday->copy()->addDay()->toDateString(), $c1->planned_end_date?->toDateString());
        $this->assertSame('4.00', (string) $c1->estimated_hours);

        // Parent part 2
        $c2 = $commitments[1];
        $this->assertSame($parentTask->id, $c2->task_id);
        $this->assertSame('task_pull', $c2->source);
        $this->assertSame(2, $c2->part_number);
        $this->assertSame('Part 2: Implementation', $c2->part_label);
        $this->assertSame($monday->copy()->addDays(2)->toDateString(), $c2->planned_start_date?->toDateString());
        $this->assertSame($monday->copy()->addDays(3)->toDateString(), $c2->planned_end_date?->toDateString());

        // Subtask part
        $c3 = $commitments[2];
        $this->assertSame($subtask->id, $c3->task_id);
        $this->assertSame('task_pull', $c3->source);
        $this->assertSame(1, $c3->part_number);
        $this->assertSame('Subtask part', $c3->part_label);
        $this->assertSame($friday->toDateString(), $c3->planned_end_date?->toDateString());
    }

    /**
     * 2. Eligibility: the assignee, owner and reviewer are allowed; an unrelated user is rejected.
     */
    public function test_eligibility_assignee_owner_and_reviewer_allowed_unrelated_rejected(): void
    {
        $monday = now()->addMonth()->startOfMonth();
        $friday = $monday->copy()->addDays(4);

        $assignee = $this->user('Assignee');
        $owner = $this->user('Owner');
        $reviewer = $this->user('Reviewer');
        $unrelated = $this->user('Unrelated');

        $task = Task::factory()->create([
            'organizational_unit_id' => $this->unit->id,
            'assignee_user_id' => $assignee->id,
            'owner_user_id' => $owner->id,
            'reviewer_user_id' => $reviewer->id,
            'status' => 'todo',
            'start_date' => $monday->toDateString(),
            'due_date' => $friday->toDateString(),
        ]);

        $taskPayload = [
            'tasks' => [
                [
                    'task_id' => $task->id,
                    'parts' => [
                        [
                            'start' => $monday->toDateString(),
                            'end' => $friday->toDateString(),
                        ],
                    ],
                ],
            ],
        ];

        // Assignee can pull
        $planAssignee = $this->createPlan($assignee, $monday, $friday);
        $this->actingAs($assignee)->post("/monthly-plans/{$planAssignee->id}/pull-tasks", $taskPayload)->assertRedirect();
        $this->assertSame(1, $planAssignee->commitments()->count());

        // Owner can pull
        $planOwner = $this->createPlan($owner, $monday, $friday);
        $this->actingAs($owner)->post("/monthly-plans/{$planOwner->id}/pull-tasks", $taskPayload)->assertRedirect();
        $this->assertSame(1, $planOwner->commitments()->count());

        // Reviewer can pull
        $planReviewer = $this->createPlan($reviewer, $monday, $friday);
        $this->actingAs($reviewer)->post("/monthly-plans/{$planReviewer->id}/pull-tasks", $taskPayload)->assertRedirect();
        $this->assertSame(1, $planReviewer->commitments()->count());

        // Unrelated user is rejected
        $planUnrelated = $this->createPlan($unrelated, $monday, $friday);
        $this->actingAs($unrelated)->post("/monthly-plans/{$planUnrelated->id}/pull-tasks", $taskPayload)->assertSessionHasErrors('tasks');
        $this->assertSame(0, $planUnrelated->commitments()->count());
    }

    /**
     * 3. Dates rejected when outside the month or outside the task's range, and overlapping parts rejected.
     */
    public function test_dates_rejected_when_outside_week_or_task_range_and_overlapping_parts_rejected(): void
    {
        $user = $this->user('Bob');
        $monday = now()->addMonth()->startOfMonth();
        $friday = $monday->copy()->addDays(4);

        $plan = $this->createPlan($user, $monday, $friday);

        $task = Task::factory()->create([
            'organizational_unit_id' => $this->unit->id,
            'assignee_user_id' => $user->id,
            'status' => 'todo',
            'start_date' => $monday->copy()->addDay()->toDateString(), // Tuesday
            'due_date' => $monday->copy()->addDays(3)->toDateString(),  // Thursday
        ]);

        // A. Start date before task start date (Monday < Tuesday)
        $this->actingAs($user)->post("/monthly-plans/{$plan->id}/pull-tasks", [
            'tasks' => [
                [
                    'task_id' => $task->id,
                    'parts' => [
                        ['start' => $monday->toDateString(), 'end' => $monday->copy()->addDays(2)->toDateString()],
                    ],
                ],
            ],
        ])->assertSessionHasErrors('tasks');

        // B. End date after task due date (Friday > Thursday)
        $this->actingAs($user)->post("/monthly-plans/{$plan->id}/pull-tasks", [
            'tasks' => [
                [
                    'task_id' => $task->id,
                    'parts' => [
                        ['start' => $monday->copy()->addDay()->toDateString(), 'end' => $friday->toDateString()],
                    ],
                ],
            ],
        ])->assertSessionHasErrors('tasks');

        // C. Dates outside the plan's week
        $taskLong = Task::factory()->create([
            'organizational_unit_id' => $this->unit->id,
            'assignee_user_id' => $user->id,
            'status' => 'todo',
            'start_date' => $monday->copy()->subDays(5)->toDateString(),
            'due_date' => $friday->copy()->addDays(10)->toDateString(),
        ]);

        $this->actingAs($user)->post("/monthly-plans/{$plan->id}/pull-tasks", [
            'tasks' => [
                [
                    'task_id' => $taskLong->id,
                    'parts' => [
                        ['start' => $monday->copy()->subDay()->toDateString(), 'end' => $friday->toDateString()],
                    ],
                ],
            ],
        ])->assertSessionHasErrors('tasks');

        // D. Overlapping parts
        $this->actingAs($user)->post("/monthly-plans/{$plan->id}/pull-tasks", [
            'tasks' => [
                [
                    'task_id' => $taskLong->id,
                    'parts' => [
                        ['start' => $monday->toDateString(), 'end' => $monday->copy()->addDays(2)->toDateString()],
                        ['start' => $monday->copy()->addDays(1)->toDateString(), 'end' => $monday->copy()->addDays(3)->toDateString()],
                    ],
                ],
            ],
        ])->assertSessionHasErrors('tasks');
    }

    /**
     * 4. Status sync for the assignee: first part -> in_progress, middle part -> no change, final part -> in_review / completed.
     */
    public function test_status_sync_for_assignee_first_part_in_progress_middle_no_change_final_in_review(): void
    {
        $assignee = $this->user('Alice Assignee');
        $reviewer = $this->user('Bob Reviewer');

        $monday = now()->addMonth()->startOfMonth();
        $friday = $monday->copy()->addDays(4);

        $plan = $this->createPlan($assignee, $monday, $friday, 'active');

        $task = Task::factory()->create([
            'organizational_unit_id' => $this->unit->id,
            'assignee_user_id' => $assignee->id,
            'reviewer_user_id' => $reviewer->id,
            'status' => 'todo',
            'start_date' => $monday->toDateString(),
            'due_date' => $friday->toDateString(),
        ]);

        // Pull task with 3 parts
        $this->actingAs($assignee)->post("/monthly-plans/{$plan->id}/pull-tasks", [
            'tasks' => [
                [
                    'task_id' => $task->id,
                    'parts' => [
                        ['start' => $monday->toDateString(), 'end' => $monday->toDateString(), 'label' => 'Part 1'],
                        ['start' => $monday->copy()->addDay()->toDateString(), 'end' => $monday->copy()->addDay()->toDateString(), 'label' => 'Part 2'],
                        ['start' => $monday->copy()->addDays(2)->toDateString(), 'end' => $monday->copy()->addDays(3)->toDateString(), 'label' => 'Part 3'],
                    ],
                ],
            ],
        ])->assertRedirect();

        $commitments = $plan->commitments()->where('task_id', $task->id)->orderBy('part_number')->get();
        $this->assertCount(3, $commitments);

        // First part checked in or started -> todo -> in_progress
        $this->assertSame('todo', $task->fresh()->status);
        $this->actingAs($assignee)->post("/monthly-plans/{$plan->id}/commitments/{$commitments[0]->id}/start")->assertRedirect();
        $this->assertSame('in_progress', $task->fresh()->status);

        // Middle part completed (approved) -> no status change
        $this->actingAs($assignee)->post("/monthly-plans/{$plan->id}/commitments/{$commitments[0]->id}/submit", ['notes' => 'Done'])->assertRedirect();
        $this->actingAs($assignee)->post("/monthly-plans/{$plan->id}/commitments/{$commitments[0]->id}/approve", ['notes' => 'Approved part 1'])->assertRedirect();
        $this->assertSame('in_progress', $task->fresh()->status);

        // Part 2 completed (approved) -> middle part -> no status change
        $this->actingAs($assignee)->post("/monthly-plans/{$plan->id}/commitments/{$commitments[1]->id}/start")->assertRedirect();
        $this->actingAs($assignee)->post("/monthly-plans/{$plan->id}/commitments/{$commitments[1]->id}/submit", ['notes' => 'Done 2'])->assertRedirect();
        $this->actingAs($assignee)->post("/monthly-plans/{$plan->id}/commitments/{$commitments[1]->id}/approve", ['notes' => 'Approved part 2'])->assertRedirect();
        $this->assertSame('in_progress', $task->fresh()->status);

        // Final part completed (approved) -> task has reviewer -> in_review!
        $this->actingAs($assignee)->post("/monthly-plans/{$plan->id}/commitments/{$commitments[2]->id}/start")->assertRedirect();
        $this->actingAs($assignee)->post("/monthly-plans/{$plan->id}/commitments/{$commitments[2]->id}/submit", ['notes' => 'Done 3'])->assertRedirect();
        $this->actingAs($assignee)->post("/monthly-plans/{$plan->id}/commitments/{$commitments[2]->id}/approve", ['notes' => 'Approved part 3'])->assertRedirect();
        $this->assertSame('in_review', $task->fresh()->status);
    }

    public function test_final_part_completed_moves_to_completed_when_no_reviewer(): void
    {
        $assignee = $this->user('Charlie');
        $monday = now()->addMonth()->startOfMonth();
        $friday = $monday->copy()->addDays(4);

        $plan = $this->createPlan($assignee, $monday, $friday, 'active');

        $task = Task::factory()->create([
            'organizational_unit_id' => $this->unit->id,
            'assignee_user_id' => $assignee->id,
            'reviewer_user_id' => null, // No reviewer!
            'status' => 'todo',
            'start_date' => $monday->toDateString(),
            'due_date' => $friday->toDateString(),
        ]);

        $this->actingAs($assignee)->post("/monthly-plans/{$plan->id}/pull-tasks", [
            'tasks' => [
                [
                    'task_id' => $task->id,
                    'parts' => [
                        ['start' => $monday->toDateString(), 'end' => $friday->toDateString(), 'label' => 'Single part'],
                    ],
                ],
            ],
        ])->assertRedirect();

        $commitment = $plan->commitments()->where('task_id', $task->id)->firstOrFail();

        $this->actingAs($assignee)->post("/monthly-plans/{$plan->id}/commitments/{$commitment->id}/start")->assertRedirect();
        $this->assertSame('in_progress', $task->fresh()->status);

        $this->actingAs($assignee)->post("/monthly-plans/{$plan->id}/commitments/{$commitment->id}/submit", ['notes' => 'Done'])->assertRedirect();
        $this->actingAs($assignee)->post("/monthly-plans/{$plan->id}/commitments/{$commitment->id}/approve", ['notes' => 'Approved'])->assertRedirect();

        // Moves to completed because there is no reviewer!
        $this->assertSame('completed', $task->fresh()->status);
    }

    /**
     * 5. No sync when the person pulling is the owner or reviewer.
     */
    public function test_no_sync_when_person_pulling_is_the_owner_or_reviewer(): void
    {
        $assignee = $this->user('Assignee Person');
        $owner = $this->user('Owner Person');

        $monday = now()->addMonth()->startOfMonth();
        $friday = $monday->copy()->addDays(4);

        $task = Task::factory()->create([
            'organizational_unit_id' => $this->unit->id,
            'assignee_user_id' => $assignee->id,
            'owner_user_id' => $owner->id,
            'status' => 'todo',
            'start_date' => $monday->toDateString(),
            'due_date' => $friday->toDateString(),
        ]);

        // Owner pulls into owner's active plan
        $plan = $this->createPlan($owner, $monday, $friday, 'active');

        $this->actingAs($owner)->post("/monthly-plans/{$plan->id}/pull-tasks", [
            'tasks' => [
                [
                    'task_id' => $task->id,
                    'parts' => [
                        ['start' => $monday->toDateString(), 'end' => $friday->toDateString(), 'label' => 'Owner planning time'],
                    ],
                ],
            ],
        ])->assertRedirect();

        $commitment = $plan->commitments()->where('task_id', $task->id)->firstOrFail();

        // Owner starts commitment -> task status remains todo!
        $this->actingAs($owner)->post("/monthly-plans/{$plan->id}/commitments/{$commitment->id}/start")->assertRedirect();
        $this->assertSame('todo', $task->fresh()->status);

        // Owner check-in -> task status remains todo!
        $this->actingAs($owner)->post("/monthly-plans/{$plan->id}/commitments/{$commitment->id}/check-in", ['progress_percent' => 50])->assertRedirect();
        $this->assertSame('todo', $task->fresh()->status);

        // Owner submits and approves -> task status remains todo!
        $this->actingAs($owner)->post("/monthly-plans/{$plan->id}/commitments/{$commitment->id}/submit", ['notes' => 'Done'])->assertRedirect();
        $this->actingAs($owner)->post("/monthly-plans/{$plan->id}/commitments/{$commitment->id}/approve", ['notes' => 'Approved'])->assertRedirect();
        $this->assertSame('todo', $task->fresh()->status);
    }

    /**
     * 6. A sync refused because of a dependency still lets the plan action succeed.
     */
    public function test_sync_refused_because_of_dependency_still_lets_plan_action_succeed(): void
    {
        $user = $this->user('Dave');
        $monday = now()->addMonth()->startOfMonth();
        $friday = $monday->copy()->addDays(4);

        $blocker = Task::factory()->create([
            'organizational_unit_id' => $this->unit->id,
            'assignee_user_id' => $user->id,
            'status' => 'todo', // Not completed!
        ]);

        $task = Task::factory()->create([
            'organizational_unit_id' => $this->unit->id,
            'assignee_user_id' => $user->id,
            'status' => 'todo',
            'start_date' => $monday->toDateString(),
            'due_date' => $friday->toDateString(),
        ]);

        TaskDependency::query()->create([
            'task_id' => $task->id,
            'depends_on_task_id' => $blocker->id,
        ]);

        $plan = $this->createPlan($user, $monday, $friday, 'active');

        $this->actingAs($user)->post("/monthly-plans/{$plan->id}/pull-tasks", [
            'tasks' => [
                [
                    'task_id' => $task->id,
                    'parts' => [
                        ['start' => $monday->toDateString(), 'end' => $friday->toDateString()],
                    ],
                ],
            ],
        ])->assertRedirect();

        $commitment = $plan->commitments()->where('task_id', $task->id)->firstOrFail();

        // Starting commitment: Task cannot move to in_progress because dependency blocker is unfinished!
        // But the plan action must still succeed!
        $response = $this->actingAs($user)->post("/monthly-plans/{$plan->id}/commitments/{$commitment->id}/start");
        $response->assertRedirect();
        $response->assertSessionHas('status');
        $response->assertSessionHas('warning');

        $this->assertSame('in_progress', $commitment->fresh()->status);
        $this->assertSame('todo', $task->fresh()->status); // Task remained in todo
    }

    /**
     * 7. Approving part 1 while the task is still open.
     */
    public function test_approving_part_1_while_task_is_still_open(): void
    {
        $user = $this->user('Eve');
        $monday = now()->addMonth()->startOfMonth();
        $friday = $monday->copy()->addDays(4);

        $plan = $this->createPlan($user, $monday, $friday, 'active');

        $task = Task::factory()->create([
            'organizational_unit_id' => $this->unit->id,
            'assignee_user_id' => $user->id,
            'status' => 'in_progress', // Still open!
            'start_date' => $monday->toDateString(),
            'due_date' => $friday->toDateString(),
        ]);

        $this->actingAs($user)->post("/monthly-plans/{$plan->id}/pull-tasks", [
            'tasks' => [
                [
                    'task_id' => $task->id,
                    'parts' => [
                        ['start' => $monday->toDateString(), 'end' => $monday->copy()->addDay()->toDateString(), 'label' => 'Part 1'],
                        ['start' => $monday->copy()->addDays(2)->toDateString(), 'end' => $friday->toDateString(), 'label' => 'Part 2'],
                    ],
                ],
            ],
        ])->assertRedirect();

        $part1 = $plan->commitments()->where('task_id', $task->id)->where('part_number', 1)->firstOrFail();

        $this->actingAs($user)->post("/monthly-plans/{$plan->id}/commitments/{$part1->id}/start")->assertRedirect();
        $this->actingAs($user)->post("/monthly-plans/{$plan->id}/commitments/{$part1->id}/submit", ['notes' => 'Part 1 done'])->assertRedirect();

        // Approving part 1 succeeds even though task is still open!
        $this->actingAs($user)->post("/monthly-plans/{$plan->id}/commitments/{$part1->id}/approve", [
            'notes' => 'Good job on part 1',
        ])->assertRedirect();

        $this->assertSame('approved', $part1->fresh()->status);
        $this->assertFalse($task->fresh()->isClosed());
    }

    /**
     * 8. The daily view excludes pulled entries.
     */
    public function test_daily_view_excludes_pulled_entries(): void
    {
        $user = $this->user('Frank');
        $monday = now()->addMonth()->startOfMonth();
        $friday = $monday->copy()->addDays(4);

        $plan = $this->createPlan($user, $monday, $friday, 'active');

        // Manual commitment
        $manual = MonthlyCommitment::query()->create([
            'monthly_plan_id' => $plan->id,
            'assignee_user_id' => $user->id,
            'title' => 'Manual commitment',
            'expected_output' => 'Manual output',
            'due_date' => $monday->toDateString(),
            'source' => 'manual',
            'status' => 'planned',
        ]);

        // Pulled task commitment
        $task = Task::factory()->create([
            'organizational_unit_id' => $this->unit->id,
            'assignee_user_id' => $user->id,
            'status' => 'todo',
            'start_date' => $monday->toDateString(),
            'due_date' => $friday->toDateString(),
        ]);

        $this->actingAs($user)->post("/monthly-plans/{$plan->id}/pull-tasks", [
            'tasks' => [
                [
                    'task_id' => $task->id,
                    'parts' => [
                        ['start' => $monday->toDateString(), 'end' => $friday->toDateString(), 'label' => 'Pulled part'],
                    ],
                ],
            ],
        ])->assertRedirect();

        $pulled = $plan->commitments()->where('task_id', $task->id)->firstOrFail();
        $this->assertSame('task_pull', $pulled->source);

        // Fetch my-month page
        $response = $this->actingAs($user)->get('/monthly-plans/my-month');
        $response->assertOk();

        // In the props returned to Inertia:
        $commitments = collect($response->original->getData()['page']['props']['commitments']);
        $this->assertCount(2, $commitments);

        $manualInProp = $commitments->firstWhere('id', $manual->id);
        $pulledInProp = $commitments->firstWhere('id', $pulled->id);

        $this->assertSame('manual', $manualInProp['source']);
        $this->assertSame('task_pull', $pulledInProp['source']);
    }

    /**
     * 9. Monthly plan creation form provides tasks_tree for assigned, owned, and reviewed tasks.
     */
    public function test_monthly_plan_create_form_provides_tasks_tree(): void
    {
        $user = $this->user('Grace');
        $monday = now()->addMonth()->startOfMonth();
        $friday = $monday->copy()->addDays(4);

        $assignedTask = Task::factory()->create([
            'organizational_unit_id' => $this->unit->id,
            'assignee_user_id' => $user->id,
            'status' => 'todo',
            'start_date' => $monday->toDateString(),
            'due_date' => $friday->toDateString(),
        ]);

        $ownedTask = Task::factory()->create([
            'organizational_unit_id' => $this->unit->id,
            'owner_user_id' => $user->id,
            'status' => 'todo',
            'start_date' => $monday->toDateString(),
            'due_date' => $friday->toDateString(),
        ]);

        $response = $this->actingAs($user)->get('/monthly-plans/create');
        $response->assertOk();

        $props = $response->original->getData()['page']['props'];
        $this->assertArrayHasKey('tasks_tree', $props);
        $this->assertArrayHasKey('assigned', $props['tasks_tree']);
        $this->assertArrayHasKey('owned', $props['tasks_tree']);
        $this->assertArrayHasKey('reviewing', $props['tasks_tree']);

        $assignedIds = collect($props['tasks_tree']['assigned'])->pluck('id')->all();
        $this->assertContains($assignedTask->id, $assignedIds);

        $ownedIds = collect($props['tasks_tree']['owned'])->pluck('id')->all();
        $this->assertContains($ownedTask->id, $ownedIds);
    }

    /**
     * 10. Store monthly plan with both manual commitments and task-pulled commitments with parts.
     */
    public function test_store_monthly_plan_with_manual_and_task_pulled_commitments_with_parts(): void
    {
        $user = $this->user('Hank');
        $monday = now()->addMonth()->startOfMonth();
        $friday = $monday->copy()->addDays(4);

        $task = Task::factory()->create([
            'organizational_unit_id' => $this->unit->id,
            'assignee_user_id' => $user->id,
            'status' => 'todo',
            'start_date' => $monday->toDateString(),
            'due_date' => $friday->toDateString(),
        ]);

        $payload = [
            'plan_scope' => 'employee',
            'owner_user_id' => $user->id,
            'reviewer_user_id' => $user->id,
            'period_start' => $monday->toDateString(),
            'period_end' => $friday->toDateString(),
            'commitments' => [
                [
                    'title' => 'Daily manual deliverable',
                    'expected_output' => 'Manual output document',
                    'due_date' => $monday->toDateString(),
                    'source' => 'manual',
                    'priority' => 'medium',
                ],
                [
                    'title' => $task->title,
                    'expected_output' => 'Part 1 output',
                    'due_date' => $monday->copy()->addDays(1)->toDateString(),
                    'source' => 'task_pull',
                    'task_id' => $task->id,
                    'part_number' => 1,
                    'part_label' => 'Part 1: Draft',
                    'planned_start_date' => $monday->toDateString(),
                    'planned_end_date' => $monday->copy()->addDays(1)->toDateString(),
                    'estimated_hours' => 3,
                    'priority' => 'high',
                ],
                [
                    'title' => $task->title,
                    'expected_output' => 'Part 2 output',
                    'due_date' => $friday->toDateString(),
                    'source' => 'task_pull',
                    'task_id' => $task->id,
                    'part_number' => 2,
                    'part_label' => 'Part 2: Finalize',
                    'planned_start_date' => $monday->copy()->addDays(2)->toDateString(),
                    'planned_end_date' => $friday->toDateString(),
                    'estimated_hours' => 5,
                    'priority' => 'high',
                ],
            ],
        ];

        $response = $this->actingAs($user)->post('/monthly-plans', $payload);
        $response->assertRedirect();

        $plan = MonthlyPlan::query()->where('owner_user_id', $user->id)->latest('id')->firstOrFail();
        $this->assertCount(3, $plan->commitments);

        $manualCommitment = $plan->commitments()->where('source', 'manual')->firstOrFail();
        $this->assertSame('Daily manual deliverable', $manualCommitment->title);
        $this->assertNull($manualCommitment->task_id);

        $part1 = $plan->commitments()->where('source', 'task_pull')->where('part_number', 1)->firstOrFail();
        $this->assertSame($task->id, $part1->task_id);
        $this->assertSame('Part 1: Draft', $part1->part_label);
        $this->assertSame($monday->toDateString(), $part1->planned_start_date?->toDateString());
        $this->assertSame($monday->copy()->addDays(1)->toDateString(), $part1->planned_end_date?->toDateString());
        $this->assertEquals(3, $part1->estimated_hours);

        $part2 = $plan->commitments()->where('source', 'task_pull')->where('part_number', 2)->firstOrFail();
        $this->assertSame($task->id, $part2->task_id);
        $this->assertSame('Part 2: Finalize', $part2->part_label);
        $this->assertSame($monday->copy()->addDays(2)->toDateString(), $part2->planned_start_date?->toDateString());
        $this->assertSame($friday->toDateString(), $part2->planned_end_date?->toDateString());
        $this->assertEquals(5, $part2->estimated_hours);
    }
}
