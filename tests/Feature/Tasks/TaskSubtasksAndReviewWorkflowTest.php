<?php

namespace Tests\Feature\Tasks;

use App\Authorization\DataScope;
use App\Models\OrganizationalUnit;
use App\Models\Project;
use App\Models\Task;
use App\Models\User;
use App\Services\Tasks\TaskProgress;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\InteractsWithAccessControl;
use Tests\TestCase;

/** Subtask hierarchy rules and the In Review -> Reviewed -> Completed / Rejected workflow. */
class TaskSubtasksAndReviewWorkflowTest extends TestCase
{
    use InteractsWithAccessControl, RefreshDatabase;

    private const ALL = ['projects.view', 'tasks.view', 'tasks.create', 'tasks.update', 'tasks.assign', 'tasks.change_status'];

    private OrganizationalUnit $unit;

    protected function setUp(): void
    {
        parent::setUp();

        $this->syncPermissions();
        $this->unit = OrganizationalUnit::factory()->create();
    }

    private function d(int $days): string
    {
        return now()->addDays($days)->toDateString();
    }

    private function admin(array $extra = []): User
    {
        return $this->userWithPermissions([...self::ALL, ...$extra], DataScope::All);
    }

    private function task(array $overrides = []): Task
    {
        return Task::factory()->create(['organizational_unit_id' => $this->unit->id, ...$overrides]);
    }

    private function payload(array $overrides = []): array
    {
        return ['title' => 'Sub', 'priority' => 'medium', 'due_date' => $this->d(10), 'expected_output' => 'Something', 'organizational_unit_id' => $this->unit->id, ...$overrides];
    }

    // ---- subtasks --------------------------------------------------------------------------------------

    public function test_a_subtask_is_created_under_a_parent_and_cannot_be_due_after_it(): void
    {
        $admin = $this->admin();
        $parent = $this->task(['due_date' => $this->d(20)]);

        $this->actingAs($admin)->post('/tasks', $this->payload(['parent_task_id' => $parent->id, 'due_date' => $this->d(25)]))->assertSessionHasErrors('due_date');
        $this->actingAs($admin)->post('/tasks', $this->payload(['parent_task_id' => $parent->id, 'due_date' => $this->d(15)]))->assertRedirect();

        $this->assertSame($parent->id, Task::query()->where('title', 'Sub')->firstOrFail()->parent_task_id);
    }

    public function test_a_subtask_must_stay_in_the_same_project_or_unit(): void
    {
        $admin = $this->admin();
        $project = Project::factory()->create(['organizational_unit_id' => $this->unit->id, 'status' => 'active']);
        $parent = $this->task(['project_id' => $project->id, 'due_date' => $this->d(20)]);
        $otherUnit = OrganizationalUnit::factory()->create();
        $standalone = $this->task(['due_date' => $this->d(20)]);

        // A standalone task cannot be a child of a project task, nor a task of another unit a child of this one.
        $this->actingAs($admin)->post('/tasks', $this->payload(['parent_task_id' => $parent->id]))->assertSessionHasErrors('parent_task_id');
        $this->actingAs($admin)->post('/tasks', $this->payload(['parent_task_id' => $standalone->id, 'organizational_unit_id' => $otherUnit->id]))->assertSessionHasErrors('parent_task_id');
        $this->actingAs($admin)->post('/tasks', $this->payload(['parent_task_id' => $standalone->id]))->assertRedirect();
    }

    public function test_a_task_cannot_be_its_own_parent_or_move_under_its_own_descendant(): void
    {
        $admin = $this->admin();
        $top = $this->task(['due_date' => $this->d(30)]);
        $child = $this->task(['parent_task_id' => $top->id, 'due_date' => $this->d(20)]);

        $this->actingAs($admin)->put("/tasks/{$top->id}", ['title' => $top->title, 'priority' => 'medium', 'due_date' => $this->d(30), 'parent_task_id' => $top->id])->assertSessionHasErrors('parent_task_id');
        $this->actingAs($admin)->put("/tasks/{$top->id}", ['title' => $top->title, 'priority' => 'medium', 'due_date' => $this->d(30), 'parent_task_id' => $child->id])->assertSessionHasErrors('parent_task_id');
        $this->assertNull($top->fresh()->parent_task_id);
    }

    public function test_nesting_is_limited_in_depth(): void
    {
        $admin = $this->admin();
        config(['tasks.subtasks.max_depth' => 2]);
        $top = $this->task(['due_date' => $this->d(30)]);
        $child = $this->task(['parent_task_id' => $top->id, 'due_date' => $this->d(20)]);

        $this->actingAs($admin)->post('/tasks', $this->payload(['parent_task_id' => $child->id, 'due_date' => $this->d(10)]))->assertSessionHasErrors('parent_task_id');
    }

    public function test_a_parent_cannot_be_completed_while_a_subtask_is_open(): void
    {
        $admin = $this->admin();
        $parent = $this->task(['status' => 'in_progress']);
        $child = $this->task(['parent_task_id' => $parent->id, 'status' => 'in_progress']);

        $this->actingAs($admin)->post("/tasks/{$parent->id}/status", ['status' => 'completed'])->assertSessionHasErrors('status');

        $child->update(['status' => 'completed', 'completed_at' => now()]);
        $this->actingAs($admin)->post("/tasks/{$parent->id}/status", ['status' => 'completed'])->assertRedirect();
        $this->assertSame('completed', $parent->fresh()->status);
    }

    public function test_task_progress_follows_the_subtasks(): void
    {
        $parent = $this->task(['status' => 'in_progress']);
        $this->task(['parent_task_id' => $parent->id, 'status' => 'completed']);
        $this->task(['parent_task_id' => $parent->id, 'status' => 'todo']);
        $this->task(['parent_task_id' => $parent->id, 'status' => 'cancelled']);

        $progress = app(TaskProgress::class)->for($parent);

        $this->assertSame(50, $progress['percent']);
        $this->assertSame('subtasks', $progress['basis']);
    }

    // ---- review workflow -------------------------------------------------------------------------------

    public function test_rejecting_needs_a_reason_goes_back_to_work_and_is_recorded(): void
    {
        $assignee = User::factory()->create();
        $reviewer = $this->userWithPermissions(['tasks.view', 'tasks.change_status'], DataScope::All);
        $task = $this->task(['assignee_user_id' => $assignee->id, 'reviewer_user_id' => $reviewer->id, 'status' => 'in_review']);

        $this->actingAs($reviewer)->post("/tasks/{$task->id}/status", ['status' => 'rejected'])->assertSessionHasErrors('reason');
        $this->actingAs($reviewer)->post("/tasks/{$task->id}/status", ['status' => 'rejected', 'reason' => 'Wrong template'])->assertRedirect();

        $this->assertSame('rejected', $task->fresh()->status);
        $this->assertSame('rejected', $task->statusHistory()->first()->decision);

        $this->actingAs($assignee)->post("/tasks/{$task->id}/status", ['status' => 'in_progress'])->assertRedirect();
        $this->assertSame('in_progress', $task->fresh()->status);
    }

    public function test_someone_assigned_to_a_task_can_never_review_it_even_with_the_review_permission(): void
    {
        $assignee = $this->admin(['tasks.review', 'tasks.approve']);
        $reviewer = User::factory()->create();
        $task = $this->task(['assignee_user_id' => $assignee->id, 'reviewer_user_id' => $reviewer->id, 'status' => 'in_review']);

        $this->actingAs($assignee)->post("/tasks/{$task->id}/status", ['status' => 'reviewed'])->assertSessionHasErrors('access');
        $this->assertSame('in_review', $task->fresh()->status);
    }

    public function test_a_manager_with_the_review_and_approve_permissions_can_decide_for_the_reviewer(): void
    {
        $reviewer = User::factory()->create();
        $manager = $this->userWithPermissions(['tasks.view', 'tasks.change_status', 'tasks.review', 'tasks.approve'], DataScope::All);
        $task = $this->task(['reviewer_user_id' => $reviewer->id, 'status' => 'in_review']);

        $this->actingAs($manager)->post("/tasks/{$task->id}/status", ['status' => 'reviewed'])->assertRedirect();
        $this->actingAs($manager)->post("/tasks/{$task->id}/status", ['status' => 'completed'])->assertRedirect();
        $this->assertSame('completed', $task->fresh()->status);
    }

    public function test_someone_with_only_change_status_cannot_review(): void
    {
        $reviewer = User::factory()->create();
        $worker = $this->userWithPermissions(['tasks.view', 'tasks.change_status'], DataScope::All);
        $task = $this->task(['reviewer_user_id' => $reviewer->id, 'status' => 'in_review']);

        $this->actingAs($worker)->post("/tasks/{$task->id}/status", ['status' => 'reviewed'])->assertSessionHasErrors('access');
    }

    public function test_reopening_a_closed_task_needs_a_reason_and_is_recorded(): void
    {
        $admin = $this->admin();
        $task = $this->task(['status' => 'completed', 'completed_at' => now()]);

        $this->actingAs($admin)->post("/tasks/{$task->id}/status", ['status' => 'in_progress'])->assertSessionHasErrors('reason');
        $this->actingAs($admin)->post("/tasks/{$task->id}/status", ['status' => 'in_progress', 'reason' => 'Found a defect'])->assertRedirect();

        $task->refresh();
        $this->assertSame('in_progress', $task->status);
        $this->assertNull($task->completed_at);
        $this->assertSame('reopened', $task->statusHistory()->first()->decision);
    }

    public function test_a_project_task_is_hidden_from_someone_who_cannot_see_the_project(): void
    {
        // Unit-visible project: projects.view is enough to see it; tasks.view alone is not.
        $project = Project::factory()->create(['organizational_unit_id' => $this->unit->id, 'status' => 'active']);
        $task = $this->task(['project_id' => $project->id]);
        $viewer = $this->userWithPermissions(['projects.view', 'tasks.view'], DataScope::All);
        $stranger = $this->userWithPermissions(['tasks.view'], DataScope::All);

        $this->assertContains($task->id, Task::query()->visibleTo($viewer)->pluck('tasks.id')->all());
        $this->assertNotContains($task->id, Task::query()->visibleTo($stranger)->pluck('tasks.id')->all());
        $this->actingAs($stranger)->get("/tasks/{$task->id}")->assertForbidden();

        // The assignee still reaches their own task.
        $task->update(['assignee_user_id' => $stranger->id]);
        $this->flushAccess();
        $this->actingAs($stranger)->get("/tasks/{$task->id}")->assertOk();
    }
}
