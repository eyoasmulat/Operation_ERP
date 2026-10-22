<?php

namespace Tests\Feature\Tasks;

use App\Authorization\DataScope;
use App\Models\OrganizationalUnit;
use App\Models\Task;
use App\Models\TaskDeadlineChange;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\InteractsWithAccessControl;
use Tests\TestCase;

/** Reviewer / approval flow, deadline tracking, delay reasons, collaborators and comments (SRS 7.1-7.3). */
class TaskReviewAndDeadlineTest extends TestCase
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

    /** A date this many days from today, so the tests do not age. */
    private function d(int $days): string
    {
        return now()->addDays($days)->toDateString();
    }

    private function admin(): User
    {
        return $this->userWithPermissions(self::ALL, DataScope::All);
    }

    private function task(array $overrides = []): Task
    {
        return Task::factory()->create(['organizational_unit_id' => $this->unit->id, ...$overrides]);
    }

    private function payload(array $overrides = []): array
    {
        return [
            'title' => 'Write the spec',
            'expected_output' => 'A signed-off spec',
            'priority' => 'high',
            'start_date' => $this->d(10),
            'due_date' => $this->d(30),
            ...$overrides,
        ];
    }

    public function test_creating_a_task_stores_the_original_deadline_and_the_new_fields(): void
    {
        $admin = $this->admin();
        $reviewer = User::factory()->create();
        $helper = User::factory()->create();

        $this->actingAs($admin)->post('/tasks', $this->payload([
            'organizational_unit_id' => $this->unit->id,
            'reviewer_user_id' => $reviewer->id,
            'collaborator_ids' => [$helper->id],
            'estimated_hours' => 12.5,
            'expected_output' => 'A signed-off spec',
        ]))->assertRedirect();

        $task = Task::query()->firstOrFail();
        $this->assertSame($this->d(30), $task->original_due_date->toDateString());
        $this->assertSame($reviewer->id, $task->reviewer_user_id);
        $this->assertSame('12.50', $task->estimated_hours);
        $this->assertSame([$helper->id], $task->collaborators()->pluck('users.id')->all());
    }

    public function test_the_reviewer_cannot_be_the_assignee(): void
    {
        $admin = $this->admin();
        $user = User::factory()->create();

        $this->actingAs($admin)->post('/tasks', $this->payload([
            'organizational_unit_id' => $this->unit->id,
            'assignee_user_id' => $user->id,
            'reviewer_user_id' => $user->id,
        ]))->assertSessionHasErrors('reviewer_user_id');
    }

    public function test_editing_the_deadline_needs_a_reason_and_is_recorded(): void
    {
        $admin = $this->admin();
        $task = $this->task(['due_date' => $this->d(30)]);

        $this->actingAs($admin)->put("/tasks/{$task->id}", $this->payload(['due_date' => $this->d(45)]))
            ->assertSessionHasErrors('deadline_change_reason');
        $this->assertSame($this->d(30), $task->fresh()->due_date->toDateString());

        $this->actingAs($admin)->put("/tasks/{$task->id}", $this->payload(['due_date' => $this->d(45), 'deadline_change_reason' => 'Client moved the review']))
            ->assertRedirect();

        $task->refresh();
        $this->assertSame($this->d(45), $task->due_date->toDateString());
        $this->assertSame($this->d(30), $task->original_due_date->toDateString());

        $change = $task->deadlineChanges()->firstOrFail();
        $this->assertSame(TaskDeadlineChange::APPROVED, $change->status);
        $this->assertSame($admin->id, $change->requested_by);
        $this->assertSame($admin->id, $change->decided_by);
        $this->assertSame('Client moved the review', $change->reason);
    }

    public function test_an_assignee_requests_a_deadline_change_and_an_editor_decides_it(): void
    {
        $assignee = User::factory()->create();
        $task = $this->task(['assignee_user_id' => $assignee->id, 'due_date' => $this->d(30)]);
        $admin = $this->admin();

        $this->actingAs($assignee)->post("/tasks/{$task->id}/deadline-changes", ['to_date' => $this->d(50)])->assertSessionHasErrors('reason');
        $this->actingAs($assignee)->post("/tasks/{$task->id}/deadline-changes", ['to_date' => $this->d(50), 'reason' => 'Waiting on data'])->assertRedirect();

        $change = $task->deadlineChanges()->firstOrFail();
        $this->assertSame(TaskDeadlineChange::PENDING, $change->status);
        $this->assertSame($this->d(30), $task->fresh()->due_date->toDateString());

        // A second open request is refused; the assignee cannot decide their own request.
        $this->actingAs($assignee)->post("/tasks/{$task->id}/deadline-changes", ['to_date' => $this->d(54), 'reason' => 'More'])->assertSessionHasErrors('to_date');
        $this->actingAs($assignee)->post("/tasks/{$task->id}/deadline-changes/{$change->id}/decision", ['decision' => 'approve'])->assertForbidden();

        $this->actingAs($admin)->post("/tasks/{$task->id}/deadline-changes/{$change->id}/decision", ['decision' => 'approve', 'note' => 'OK'])->assertRedirect();

        $this->assertSame($this->d(50), $task->fresh()->due_date->toDateString());
        $change->refresh();
        $this->assertSame(TaskDeadlineChange::APPROVED, $change->status);
        $this->assertSame($admin->id, $change->decided_by);
        $this->assertSame($assignee->id, $change->requested_by);

        $this->actingAs($admin)->post("/tasks/{$task->id}/deadline-changes/{$change->id}/decision", ['decision' => 'reject'])->assertSessionHasErrors('decision');
    }

    public function test_a_rejected_request_leaves_the_deadline_alone(): void
    {
        $assignee = User::factory()->create();
        $task = $this->task(['assignee_user_id' => $assignee->id, 'due_date' => $this->d(30)]);

        $this->actingAs($assignee)->post("/tasks/{$task->id}/deadline-changes", ['to_date' => $this->d(50), 'reason' => 'Busy']);
        $change = $task->deadlineChanges()->firstOrFail();

        $this->actingAs($this->admin())->post("/tasks/{$task->id}/deadline-changes/{$change->id}/decision", ['decision' => 'reject', 'note' => 'No'])->assertRedirect();

        $this->assertSame($this->d(30), $task->fresh()->due_date->toDateString());
        $this->assertSame(TaskDeadlineChange::REJECTED, $change->fresh()->status);
    }

    public function test_submitting_for_review_needs_a_reviewer_and_only_the_reviewer_can_approve(): void
    {
        $assignee = User::factory()->create();
        $reviewer = $this->userWithPermissions(['tasks.view', 'tasks.change_status'], DataScope::All);
        $task = $this->task(['assignee_user_id' => $assignee->id, 'status' => 'in_progress']);

        $this->actingAs($assignee)->post("/tasks/{$task->id}/status", ['status' => 'in_review'])->assertSessionHasErrors('status');

        $task->update(['reviewer_user_id' => $reviewer->id]);
        $this->actingAs($assignee)->post("/tasks/{$task->id}/status", ['status' => 'in_review'])->assertRedirect();
        $this->assertSame('submitted', $task->statusHistory()->first()->decision);

        // The assignee can neither review nor approve their own work, and approval is a separate step after review.
        $this->actingAs($assignee)->post("/tasks/{$task->id}/status", ['status' => 'reviewed'])->assertSessionHasErrors('access');
        $this->actingAs($assignee)->post("/tasks/{$task->id}/status", ['status' => 'completed'])->assertSessionHasErrors();
        $this->assertSame('in_review', $task->fresh()->status);

        $this->actingAs($reviewer)->post("/tasks/{$task->id}/status", ['status' => 'reviewed'])->assertRedirect();
        $this->assertSame('reviewed', $task->fresh()->status);
        $this->assertSame('reviewed', $task->statusHistory()->first()->decision);

        $this->actingAs($assignee)->post("/tasks/{$task->id}/status", ['status' => 'completed'])->assertSessionHasErrors('access');

        $this->actingAs($reviewer)->post("/tasks/{$task->id}/status", ['status' => 'completed'])->assertRedirect();
        $task->refresh();
        $this->assertSame('completed', $task->status);
        $this->assertNotNull($task->completed_at);
        $this->assertSame('approved', $task->statusHistory()->first()->decision);
    }

    public function test_returning_a_submitted_task_needs_a_reason(): void
    {
        $reviewer = $this->userWithPermissions(['tasks.view', 'tasks.change_status'], DataScope::All);
        $task = $this->task(['status' => 'in_review', 'reviewer_user_id' => $reviewer->id]);

        $this->actingAs($reviewer)->post("/tasks/{$task->id}/status", ['status' => 'in_progress'])->assertSessionHasErrors('reason');
        $this->actingAs($reviewer)->post("/tasks/{$task->id}/status", ['status' => 'in_progress', 'reason' => 'Missing evidence'])->assertRedirect();

        $this->assertSame('returned', $task->statusHistory()->first()->decision);
    }

    public function test_a_late_task_needs_a_delay_reason_and_reports_the_delay(): void
    {
        $admin = $this->admin();
        $task = $this->task(['status' => 'in_progress', 'due_date' => now()->subDays(3)->toDateString()]);

        $this->actingAs($admin)->post("/tasks/{$task->id}/status", ['status' => 'completed'])->assertSessionHasErrors('reason');
        $this->actingAs($admin)->post("/tasks/{$task->id}/status", ['status' => 'completed', 'reason' => 'Supplier was late'])->assertRedirect();

        $task->refresh();
        $this->assertSame('Supplier was late', $task->delay_reason);
        $this->assertSame(3, $task->delayDays());
    }

    public function test_a_task_finished_on_time_has_no_delay(): void
    {
        $task = $this->task(['status' => 'completed', 'due_date' => now()->addDays(2)->toDateString(), 'completed_at' => now()]);

        $this->assertSame(0, $task->delayDays());
    }

    public function test_approved_extensions_stay_visible_against_the_original_deadline(): void
    {
        $task = $this->task(['status' => 'completed', 'due_date' => now()->subDays(1)->toDateString(), 'original_due_date' => now()->subDays(6)->toDateString(), 'completed_at' => now()]);

        $this->assertSame(1, $task->delayDays());
        $this->assertSame(6, $task->delayDaysAgainstOriginal());
    }

    public function test_comments_are_added_by_people_who_can_see_the_task(): void
    {
        $task = $this->task();
        $viewer = $this->userWithPermissions(['tasks.view'], DataScope::All);
        $nobody = User::factory()->create();

        $this->actingAs($viewer)->post("/tasks/{$task->id}/comments", ['body' => ''])->assertSessionHasErrors('body');
        $this->actingAs($viewer)->post("/tasks/{$task->id}/comments", ['body' => 'Looks good'])->assertRedirect();
        $this->actingAs($nobody)->post("/tasks/{$task->id}/comments", ['body' => 'Hi'])->assertForbidden();

        $this->assertSame(1, $task->comments()->count());
        $this->assertSame($viewer->id, $task->comments()->first()->user_id);
    }

    public function test_the_awaiting_review_filter_lists_only_my_submitted_tasks(): void
    {
        $reviewer = $this->userWithPermissions(['tasks.view'], DataScope::All);
        $mine = $this->task(['status' => 'in_review', 'reviewer_user_id' => $reviewer->id]);
        $this->task(['status' => 'in_review', 'reviewer_user_id' => User::factory()->create()->id]);
        $this->task(['status' => 'in_progress', 'reviewer_user_id' => $reviewer->id]);

        $this->actingAs($reviewer)->get('/tasks?awaiting=1')
            ->assertInertia(fn ($page) => $page->has('tasks.data', 1)->where('tasks.data.0.id', $mine->id));
    }

    public function test_a_collaborator_can_open_the_task_even_without_a_tasks_role(): void
    {
        $admin = $this->admin();
        $helper = User::factory()->create();

        $this->actingAs($admin)->post('/tasks', $this->payload([
            'organizational_unit_id' => $this->unit->id,
            'collaborator_ids' => [$helper->id],
        ]))->assertRedirect();

        $task = Task::query()->firstOrFail();

        $this->actingAs($helper)->get("/tasks/{$task->id}")->assertOk();
        // Collaborators may open the list (implied tasks.view) but only see tasks they take part in.
        $this->actingAs($helper)->get('/tasks')
            ->assertOk()
            ->assertInertia(fn ($page) => $page->has('tasks.data', 1)->where('tasks.data.0.id', $task->id));
    }
}
