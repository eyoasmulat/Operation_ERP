<?php

namespace Tests\Feature\Tasks;

use App\Authorization\DataScope;
use App\Models\EmployeeProfile;
use App\Models\OrganizationalMembership;
use App\Models\OrganizationalUnit;
use App\Models\Project;
use App\Models\Task;
use App\Models\TaskCategory;
use App\Models\User;
use App\Notifications\OperationalAlert;
use App\Services\Projects\ProjectProgress;
use Database\Seeders\RoleCatalogSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Concerns\InteractsWithAccessControl;
use Tests\TestCase;

class TaskEstimationArchitectureTest extends TestCase
{
    use InteractsWithAccessControl, RefreshDatabase;

    private OrganizationalUnit $unit;

    protected function setUp(): void
    {
        parent::setUp();

        $this->syncPermissions();
        $this->unit = OrganizationalUnit::factory()->create();
    }

    public function test_role_catalog_seeder_grants_assign_reviewer_and_estimate_permissions(): void
    {
        $this->seed(RoleCatalogSeeder::class);

        $this->assertDatabaseHas('permissions', ['name' => 'tasks.assign_reviewer']);
        $this->assertDatabaseHas('permissions', ['name' => 'tasks.estimate']);
    }

    public function test_weights_enforce_1_to_100_integer_bounds_across_tasks_milestones_and_deliverables(): void
    {
        $manager = $this->userWithPermissions([
            'projects.view',
            'projects.create',
            'projects.update',
            'projects.manage_scope',
            'tasks.view',
            'tasks.create',
            'tasks.update',
            'tasks.assign',
            'tasks.assign_reviewer',
            'tasks.estimate',
        ], DataScope::All);

        $project = Project::factory()->create([
            'organizational_unit_id' => $this->unit->id,
            'owner_user_id' => $manager->id,
            'lead_user_id' => $manager->id,
            'status' => 'active',
        ]);

        // Default weight = 1 keeps mode = 'count'
        $defaultTask = Task::factory()->create([
            'project_id' => $project->id,
            'organizational_unit_id' => $this->unit->id,
            'progress_weight' => 1,
        ]);
        $this->assertSame('count', app(ProjectProgress::class)->for($project->fresh())['mode']);

        // Invalid weights (0, 101, decimal) are rejected across tasks, milestones, and deliverables
        $this->actingAs($manager)->post("/tasks/{$defaultTask->id}/estimate", ['progress_weight' => 0])
            ->assertSessionHasErrors('progress_weight');
        $this->actingAs($manager)->post("/tasks/{$defaultTask->id}/estimate", ['progress_weight' => 101])
            ->assertSessionHasErrors('progress_weight');
        $this->actingAs($manager)->post("/tasks/{$defaultTask->id}/estimate", ['progress_weight' => 4.5])
            ->assertSessionHasErrors('progress_weight');

        $this->actingAs($manager)->post("/projects/{$project->id}/milestones", [
            'title' => 'M1',
            'progress_weight' => 150,
        ])->assertSessionHasErrors('progress_weight');

        $this->actingAs($manager)->post("/projects/{$project->id}/deliverables", [
            'title' => 'D1',
            'progress_weight' => 0,
        ])->assertSessionHasErrors('progress_weight');

        // Valid integer weight 1..100 succeeds and switches project progress mode to 'weighted'
        $this->actingAs($manager)->post("/tasks/{$defaultTask->id}/estimate", ['progress_weight' => 40])
            ->assertSessionHasNoErrors();

        $this->assertSame(40, $defaultTask->fresh()->progress_weight);
        $this->assertSame(Task::WEIGHT_SOURCE_MANUAL, $defaultTask->fresh()->weight_source);
        $this->assertSame('weighted', app(ProjectProgress::class)->for($project->fresh())['mode']);
    }

    public function test_task_category_freezes_weight_snapshot_and_blocks_hard_delete_when_linked(): void
    {
        $settingsAdmin = $this->userWithPermissions(['tasks.view', 'tasks.manage_settings'], DataScope::All);
        $plainUser = $this->userWithPermissions(['tasks.view'], DataScope::Own);

        $this->actingAs($plainUser)->get('/tasks/categories')->assertForbidden();

        $this->actingAs($settingsAdmin)->post('/tasks/categories', [
            'name' => 'Feature Module',
            'weight' => 25,
            'sort_order' => 1,
        ])->assertSessionHasNoErrors();

        $category = TaskCategory::query()->where('name', 'Feature Module')->firstOrFail();
        $this->assertSame(25, $category->weight);

        $reviewer = $this->userWithPermissions(['tasks.view', 'tasks.review', 'tasks.estimate'], DataScope::All);
        $assignee = User::factory()->create();
        $task = Task::factory()->create([
            'organizational_unit_id' => $this->unit->id,
            'assignee_user_id' => $assignee->id,
            'reviewer_user_id' => $reviewer->id,
        ]);

        // Reviewer selects category -> freezes weight 25 onto task
        $this->actingAs($reviewer)->post("/tasks/{$task->id}/estimate", [
            'task_category_id' => $category->id,
        ])->assertSessionHasNoErrors();

        $task->refresh();
        $this->assertSame($category->id, $task->task_category_id);
        $this->assertSame(25, $task->progress_weight);
        $this->assertSame(Task::WEIGHT_SOURCE_CATEGORY, $task->weight_source);

        // Admin later changes category weight 25 -> 70; historical task stays frozen at 25!
        $this->actingAs($settingsAdmin)->put("/tasks/categories/{$category->id}", [
            'name' => 'Feature Module',
            'weight' => 70,
            'sort_order' => 1,
            'is_active' => true,
        ])->assertSessionHasNoErrors();

        $this->assertSame(70, $category->fresh()->weight);
        $this->assertSame(25, $task->fresh()->progress_weight);

        // Hard-deleting a linked category is blocked to preserve provenance
        $this->actingAs($settingsAdmin)->delete("/tasks/categories/{$category->id}")
            ->assertSessionHasErrors('category');
        $this->assertDatabaseHas('task_categories', ['id' => $category->id]);
    }

    public function test_filtered_reviewer_dropdown_assign_reviewer_lock_and_assignee_self_sizing_block(): void
    {
        $projectOwner = User::factory()->create();
        $project = Project::factory()->create([
            'organizational_unit_id' => $this->unit->id,
            'owner_user_id' => $projectOwner->id,
            'lead_user_id' => $projectOwner->id,
            'status' => 'active',
            'start_date' => now()->toDateString(),
            'planned_end_date' => now()->addDays(60)->toDateString(),
        ]);

        // Creator: Project Member style (tasks.create + tasks.update + tasks.assign_reviewer, NO tasks.assign, NO tasks.estimate)
        $creator = $this->userWithPermissions([
            'projects.view',
            'tasks.view',
            'tasks.create',
            'tasks.update',
            'tasks.assign_reviewer',
            'tasks.change_status',
        ], DataScope::Own);
        $empCreator = EmployeeProfile::factory()->create(['user_id' => $creator->id, 'organizational_unit_id' => $this->unit->id]);
        OrganizationalMembership::query()->create([
            'employee_profile_id' => $empCreator->id,
            'organizational_unit_id' => $this->unit->id,
            'is_primary' => true,
            'started_at' => now(),
        ]);

        // Eligible reviewer on the project (holds tasks.estimate)
        $eligibleReviewer = $this->userWithPermissions(['projects.view', 'tasks.view', 'tasks.review', 'tasks.estimate'], DataScope::Unit);
        // Plain teammate on the project (NO tasks.estimate)
        $plainTeammate = $this->userWithPermissions(['projects.view', 'tasks.view', 'tasks.update'], DataScope::Own);

        $project->members()->createMany([
            ['user_id' => $creator->id],
            ['user_id' => $eligibleReviewer->id],
            ['user_id' => $plainTeammate->id],
        ]);
        $this->flushAccess();

        // 1. Create form's reviewer dropdown ONLY includes eligible estimators (eligibleReviewer + projectOwner), NOT plainTeammate
        $this->actingAs($creator)
            ->get("/tasks/create?project={$project->id}")
            ->assertOk()
            ->assertInertia(function (Assert $page) use ($project, $eligibleReviewer, $projectOwner, $plainTeammate): void {
                $projects = $page->toArray()['props']['projects'];
                $projEntry = collect($projects)->firstWhere('id', $project->id);
                $this->assertContains($eligibleReviewer->id, $projEntry['reviewers']);
                $this->assertContains($projectOwner->id, $projEntry['reviewers']);
                $this->assertNotContains($plainTeammate->id, $projEntry['reviewers']);
            });

        // 2. Trying to force plainTeammate as reviewer_user_id is rejected by backend validation
        $this->actingAs($creator)->post('/tasks', [
            'title' => 'Build API endpoint',
            'project_id' => $project->id,
            'reviewer_user_id' => $plainTeammate->id,
            'expected_output' => 'Working endpoint',
            'priority' => 'medium',
            'due_date' => now()->addDays(10)->toDateString(),
        ])->assertSessionHasErrors('reviewer_user_id');

        // 3. Creator CAN name eligibleReviewer on creation (assignee defaults to creator)
        $this->actingAs($creator)->post('/tasks', [
            'title' => 'Build API endpoint',
            'project_id' => $project->id,
            'reviewer_user_id' => $eligibleReviewer->id,
            'expected_output' => 'Working endpoint',
            'priority' => 'medium',
            'due_date' => now()->addDays(10)->toDateString(),
        ])->assertRedirect();

        $task = Task::query()->where('title', 'Build API endpoint')->firstOrFail();
        $this->assertSame($creator->id, $task->assignee_user_id);
        $this->assertSame($eligibleReviewer->id, $task->reviewer_user_id);
        $this->assertNull($task->weight_source);

        // 4. Assignee (creator) CANNOT size their own task!
        $this->actingAs($creator)->post("/tasks/{$task->id}/estimate", [
            'progress_weight' => 50,
        ])->assertForbidden();

        // 5. Named reviewer CAN size the task via dedicated /estimate endpoint
        $this->actingAs($eligibleReviewer)->post("/tasks/{$task->id}/estimate", [
            'progress_weight' => 35,
            'estimated_hours' => 6.5,
        ])->assertRedirect();

        $task->refresh();
        $this->assertSame(35, $task->progress_weight);
        $this->assertSame(Task::WEIGHT_SOURCE_MANUAL, $task->weight_source);
        $this->assertSame('6.50', $task->estimated_hours);

        // 6. Once sized (weight_source !== null), non-assign creator is locked from swapping the reviewer
        $this->actingAs($creator)->put("/tasks/{$task->id}", [
            'title' => 'Build API endpoint',
            'reviewer_user_id' => $projectOwner->id,
            'expected_output' => 'Working endpoint',
            'priority' => 'medium',
        ])->assertForbidden();
    }

    public function test_parent_task_clears_direct_weight_rejects_edits_and_rolls_up_leaf_subtasks(): void
    {
        $manager = $this->userWithPermissions([
            'projects.view',
            'tasks.view',
            'tasks.create',
            'tasks.update',
            'tasks.assign',
            'tasks.assign_reviewer',
            'tasks.estimate',
            'tasks.change_status',
            'tasks.review',
            'tasks.approve',
        ], DataScope::All);

        $project = Project::factory()->create([
            'organizational_unit_id' => $this->unit->id,
            'owner_user_id' => $manager->id,
            'lead_user_id' => $manager->id,
            'status' => 'active',
            'start_date' => now()->toDateString(),
            'planned_end_date' => now()->addDays(60)->toDateString(),
        ]);

        $assignee = User::factory()->create();
        $project->members()->create(['user_id' => $assignee->id]);

        $parent = Task::factory()->create([
            'project_id' => $project->id,
            'organizational_unit_id' => $this->unit->id,
            'owner_user_id' => $manager->id,
            'assignee_user_id' => $assignee->id,
            'reviewer_user_id' => $manager->id,
            'progress_weight' => 50,
            'weight_source' => Task::WEIGHT_SOURCE_MANUAL,
            'due_date' => now()->addDays(20)->toDateString(),
        ]);

        // Creating first subtask clears parent's own direct weight to 1 / null
        $this->actingAs($manager)->post('/tasks', [
            'title' => 'Subtask 1',
            'project_id' => $project->id,
            'parent_task_id' => $parent->id,
            'assignee_user_id' => $assignee->id,
            'reviewer_user_id' => $manager->id,
            'progress_weight' => 20,
            'expected_output' => 'Part 1',
            'priority' => 'medium',
            'due_date' => now()->addDays(10)->toDateString(),
        ])->assertRedirect();

        $parent->refresh();
        $this->assertSame(1, $parent->progress_weight);
        $this->assertNull($parent->weight_source);

        $sub2 = Task::factory()->create([
            'project_id' => $project->id,
            'parent_task_id' => $parent->id,
            'organizational_unit_id' => $this->unit->id,
            'assignee_user_id' => $assignee->id,
            'reviewer_user_id' => $manager->id,
            'progress_weight' => 30,
            'weight_source' => Task::WEIGHT_SOURCE_MANUAL,
            'status' => 'completed',
            'completed_at' => now(),
            'due_date' => now()->addDays(12)->toDateString(),
        ]);
        $this->assertSame(30, $sub2->progress_weight);

        // Direct weight edits on parent are rejected
        $this->actingAs($manager)->post("/tasks/{$parent->id}/estimate", [
            'progress_weight' => 80,
        ])->assertSessionHasErrors('progress_weight');

        // Rollup reflects 30 done / 50 total across 2 leaf subtasks
        $rollup = $parent->fresh()->leafWeightRollup();
        $this->assertTrue($rollup['is_parent']);
        $this->assertSame(30, $rollup['done']);
        $this->assertSame(50, $rollup['total']);
        $this->assertSame(2, $rollup['leaf_count']);
    }

    public function test_unestimated_completion_sets_default_source_and_in_review_computes_active_duration_excluding_blocked_and_review_wait(): void
    {
        $this->travelTo('2026-12-08 08:00:00');

        $assignee = $this->userWithPermissions(['tasks.view', 'tasks.change_status'], DataScope::Own);
        $reviewer = $this->userWithPermissions(['tasks.view', 'tasks.change_status', 'tasks.review', 'tasks.approve', 'tasks.estimate'], DataScope::All);

        $task = Task::factory()->create([
            'organizational_unit_id' => $this->unit->id,
            'owner_user_id' => $reviewer->id,
            'assignee_user_id' => $assignee->id,
            'reviewer_user_id' => $reviewer->id,
            'status' => 'todo',
            'progress_weight' => 1,
            'weight_source' => null,
            'estimated_hours' => null,
            'expected_output' => 'Deliverable',
            'due_date' => '2026-12-20',
        ]);

        // Sit in todo backlog for 4 hours (08:00 -> 12:00) — must NOT count against active duration
        $this->travelTo('2026-12-08 12:00:00');
        $this->actingAs($assignee)->post("/tasks/{$task->id}/status", ['status' => 'in_progress'])->assertRedirect();

        // Work 2 hours (12:00 -> 14:00), then block
        $this->travelTo('2026-12-08 14:00:00');
        $this->actingAs($assignee)->post("/tasks/{$task->id}/status", ['status' => 'blocked', 'reason' => 'Waiting on API key'])->assertRedirect();

        // Blocked for 3 hours (14:00 -> 17:00) — must NOT count
        $this->travelTo('2026-12-08 17:00:00');
        $this->actingAs($assignee)->post("/tasks/{$task->id}/status", ['status' => 'in_progress'])->assertRedirect();

        // Work 1.5 hours (17:00 -> 18:30), submit to in_review => 3.50 hours
        $this->travelTo('2026-12-08 18:30:00');
        $this->actingAs($assignee)->post("/tasks/{$task->id}/status", ['status' => 'in_review'])->assertRedirect();

        $task->refresh();
        $this->assertSame('3.50', $task->actual_duration_hours);
        $this->assertNull($task->estimated_hours);

        // Sit in reviewer queue overnight for 14.5 hours (18:30 -> next day 09:00), then returned for rework
        $this->travelTo('2026-12-09 09:00:00');
        $this->actingAs($reviewer)->post("/tasks/{$task->id}/status", ['status' => 'in_progress', 'reason' => 'Add unit test'])->assertRedirect();

        // Work 0.5 hours (09:00 -> 09:30), resubmit to in_review => 3.50 + 0.50 = 4.00 hours!
        $this->travelTo('2026-12-09 09:30:00');
        $this->actingAs($assignee)->post("/tasks/{$task->id}/status", ['status' => 'in_review'])->assertRedirect();
        $this->assertSame('4.00', $task->fresh()->actual_duration_hours);

        // Reviewer reviews and approves without ever setting a weight -> completes with weight=1, weight_source='default', estimated_hours still NULL
        $this->travelTo('2026-12-09 11:00:00');
        $this->actingAs($reviewer)->post("/tasks/{$task->id}/status", ['status' => 'reviewed'])->assertRedirect();
        $this->actingAs($reviewer)->post("/tasks/{$task->id}/status", ['status' => 'completed'])->assertRedirect();

        $task->refresh();
        $this->assertSame('completed', $task->status);
        $this->assertSame(1, $task->progress_weight);
        $this->assertSame(Task::WEIGHT_SOURCE_DEFAULT, $task->weight_source);
        $this->assertNull($task->estimated_hours);
        $this->assertSame('4.00', $task->actual_duration_hours);
    }

    public function test_reviewer_assignment_change_and_sizing_dispatch_notifications_and_log_to_task_activity_timeline(): void
    {
        Notification::fake();

        $creator = $this->userWithPermissions([
            'tasks.view',
            'tasks.create',
            'tasks.update',
            'tasks.assign',
            'tasks.assign_reviewer',
        ], DataScope::All);
        $assignee = $this->userWithPermissions(['tasks.view', 'tasks.change_status'], DataScope::Own);
        $reviewerOne = $this->userWithPermissions(['tasks.view', 'tasks.review', 'tasks.estimate'], DataScope::All);
        $reviewerTwo = $this->userWithPermissions(['tasks.view', 'tasks.review', 'tasks.estimate'], DataScope::All);

        $category = TaskCategory::query()->create([
            'name' => 'Integration Work',
            'weight' => 35,
            'is_active' => true,
            'sort_order' => 1,
        ]);

        // 1. Create task naming reviewerOne -> reviewerOne gets task.reviewer_assigned notification
        $this->actingAs($creator)->post('/tasks', [
            'title' => 'Sync payment gateway webhooks',
            'organizational_unit_id' => $this->unit->id,
            'owner_user_id' => $creator->id,
            'assignee_user_id' => $assignee->id,
            'reviewer_user_id' => $reviewerOne->id,
            'priority' => 'high',
            'expected_output' => 'Verified webhook handler',
            'due_date' => now()->addDays(7)->toDateString(),
        ])->assertRedirect();

        $task = Task::query()->where('title', 'Sync payment gateway webhooks')->firstOrFail();

        Notification::assertSentTo($reviewerOne, OperationalAlert::class, function (OperationalAlert $alert) use ($task): bool {
            return $alert->eventKey === 'task.reviewer_assigned'
                && str_contains($alert->title, $task->task_number);
        });

        // Self-reviewer assignment must NOT self-notify
        $selfReviewer = $this->userWithPermissions([
            'tasks.view',
            'tasks.create',
            'tasks.assign_reviewer',
            'tasks.review',
            'tasks.estimate',
        ], DataScope::All);

        $this->actingAs($selfReviewer)->post('/tasks', [
            'title' => 'Self-reviewed spec',
            'organizational_unit_id' => $this->unit->id,
            'owner_user_id' => $selfReviewer->id,
            'assignee_user_id' => $assignee->id,
            'reviewer_user_id' => $selfReviewer->id,
            'priority' => 'medium',
            'due_date' => now()->addDays(5)->toDateString(),
        ])->assertRedirect();

        Notification::assertNotSentTo($selfReviewer, OperationalAlert::class, fn (OperationalAlert $alert): bool => $alert->eventKey === 'task.reviewer_assigned');

        // 2. Reassign reviewerOne -> reviewerTwo on update -> reviewerTwo gets notified
        $this->actingAs($creator)->put("/tasks/{$task->id}", [
            'title' => $task->title,
            'owner_user_id' => $creator->id,
            'assignee_user_id' => $assignee->id,
            'reviewer_user_id' => $reviewerTwo->id,
            'priority' => 'high',
            'expected_output' => 'Verified webhook handler',
        ])->assertRedirect();

        Notification::assertSentTo($reviewerTwo, OperationalAlert::class, fn (OperationalAlert $alert): bool => $alert->eventKey === 'task.reviewer_assigned');

        // 3. reviewerTwo sizes the task
        $this->actingAs($reviewerTwo)->post("/tasks/{$task->id}/estimate", [
            'task_category_id' => $category->id,
            'estimated_hours' => 6.5,
        ])->assertRedirect();

        // 4. Ordinary assignee WITHOUT audit_logs.view sees full reviewer assignment, notification, and sizing history on tasks/show
        $this->assertFalse($assignee->can('audit_logs.view'));

        $this->actingAs($assignee)->get("/tasks/{$task->id}")
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('tasks/show')
                ->where('activity_timeline', function ($timeline) use ($reviewerOne, $reviewerTwo): bool {
                    $items = collect($timeline);
                    $hasInitialAssign = $items->contains(fn ($item): bool => $item['kind'] === 'reviewer'
                        && str_contains($item['title'], "Reviewer assigned: {$reviewerOne->name}")
                        && $item['badge'] === 'Reviewer notified');
                    $hasChange = $items->contains(fn ($item): bool => $item['kind'] === 'reviewer'
                        && str_contains($item['title'], "Reviewer changed: {$reviewerOne->name} → {$reviewerTwo->name}")
                        && $item['badge'] === 'Reviewer notified');
                    $hasSizing = $items->contains(fn ($item): bool => $item['kind'] === 'estimate'
                        && str_contains((string) $item['details'], 'Category: Integration Work')
                        && str_contains((string) $item['details'], 'Weight: 35/100')
                        && str_contains((string) $item['details'], 'Estimated effort: 6.50 h'));

                    return $hasInitialAssign && $hasChange && $hasSizing;
                })
            );
    }

    public function test_review_submission_and_decisions_notify_reviewer_and_assignee_without_self_notifications(): void
    {
        Notification::fake();

        $assignee = $this->userWithPermissions(['tasks.view', 'tasks.change_status'], DataScope::Own);
        $reviewer = $this->userWithPermissions(['tasks.view', 'tasks.change_status', 'tasks.review', 'tasks.approve', 'tasks.estimate'], DataScope::All);

        $task = Task::factory()->create([
            'organizational_unit_id' => $this->unit->id,
            'owner_user_id' => $reviewer->id,
            'assignee_user_id' => $assignee->id,
            'reviewer_user_id' => $reviewer->id,
            'status' => 'in_progress',
            'progress_weight' => 1,
            'weight_source' => null,
            'expected_output' => 'Signed API contract',
            'due_date' => now()->addDays(5)->toDateString(),
        ]);

        // Submit to in_review -> notifies reviewer (noting unsized category/weight)
        $this->actingAs($assignee)->post("/tasks/{$task->id}/status", [
            'status' => 'in_review',
        ])->assertRedirect();

        Notification::assertSentTo($reviewer, OperationalAlert::class, function (OperationalAlert $alert): bool {
            return $alert->eventKey === 'task.submitted_for_review'
                && str_contains($alert->body, 'not been sized yet');
        });

        // Reviewer returns task -> notifies assignee, NOT reviewer (even though reviewer is also task owner)
        $this->actingAs($reviewer)->post("/tasks/{$task->id}/status", [
            'status' => 'in_progress',
            'reason' => 'Add error codes table',
        ])->assertRedirect();

        Notification::assertSentTo($assignee, OperationalAlert::class, function (OperationalAlert $alert): bool {
            return $alert->eventKey === 'task.review_decided'
                && ($alert->meta['decision'] ?? null) === 'returned'
                && str_contains($alert->body, 'Add error codes table');
        });
        Notification::assertNotSentTo($reviewer, OperationalAlert::class, fn (OperationalAlert $alert): bool => $alert->eventKey === 'task.review_decided');

        // Resubmit, review, and approve -> notifies assignee of approval
        $this->actingAs($assignee)->post("/tasks/{$task->id}/status", ['status' => 'in_review'])->assertRedirect();
        $this->actingAs($reviewer)->post("/tasks/{$task->id}/status", ['status' => 'reviewed'])->assertRedirect();
        $this->actingAs($reviewer)->post("/tasks/{$task->id}/status", ['status' => 'completed'])->assertRedirect();

        Notification::assertSentTo($assignee, OperationalAlert::class, function (OperationalAlert $alert): bool {
            return $alert->eventKey === 'task.review_decided'
                && ($alert->meta['decision'] ?? null) === 'approved';
        });
    }
}
