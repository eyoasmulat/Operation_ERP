<?php

namespace Tests\Feature\Tasks;

use App\Authorization\DataScope;
use App\Models\AuditLog;
use App\Models\OrganizationalUnit;
use App\Models\Task;
use App\Models\TaskDeadlineChange;
use App\Models\User;
use App\Services\Audit\ActivityLogAuditTrail;
use App\Services\Audit\AuditTrail;
use App\Services\Tasks\TaskService;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Foundation\Testing\RefreshDatabase;
use RuntimeException;
use Tests\Concerns\InteractsWithAccessControl;
use Tests\TestCase;

/** Reviewer / approval flow, deadline tracking, delay reasons, collaborators and comments (SRS 7.1-7.3). */
class TaskReviewAndDeadlineTest extends TestCase
{
    use InteractsWithAccessControl, RefreshDatabase;

    private const ALL = ['projects.view', 'tasks.view', 'tasks.create', 'tasks.update', 'tasks.assign', 'tasks.assign_reviewer', 'tasks.estimate', 'tasks.change_status'];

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
        $reviewer = $this->userWithPermissions(['tasks.estimate'], DataScope::All);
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

    public function test_deadline_changes_require_the_request_workflow(): void
    {
        $admin = $this->admin();
        $task = $this->task(['due_date' => $this->d(30)]);

        // Direct deadline change through task update is prohibited.
        $this->actingAs($admin)->put("/tasks/{$task->id}", $this->payload(['due_date' => $this->d(45)]))
            ->assertSessionHasErrors('due_date');
        $this->assertSame($this->d(30), $task->fresh()->due_date->toDateString());

        // Deadline changes must go through the deadline change request workflow.
        $this->actingAs($admin)->post("/tasks/{$task->id}/deadline-changes", ['to_date' => $this->d(45)])
            ->assertSessionHasErrors('reason');
        $this->actingAs($admin)->post("/tasks/{$task->id}/deadline-changes", ['to_date' => $this->d(45), 'reason' => 'Client moved the review'])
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
        $assignee = $this->userWithPermissions(['tasks.view', 'tasks.change_status'], DataScope::Own);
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
        $assignee = $this->userWithPermissions(['tasks.view', 'tasks.change_status'], DataScope::Own);
        $task = $this->task(['assignee_user_id' => $assignee->id, 'due_date' => $this->d(30)]);

        $this->actingAs($assignee)->post("/tasks/{$task->id}/deadline-changes", ['to_date' => $this->d(50), 'reason' => 'Busy']);
        $change = $task->deadlineChanges()->firstOrFail();

        $this->actingAs($this->admin())->post("/tasks/{$task->id}/deadline-changes/{$change->id}/decision", ['decision' => 'reject', 'note' => 'No'])->assertRedirect();

        $this->assertSame($this->d(30), $task->fresh()->due_date->toDateString());
        $this->assertSame(TaskDeadlineChange::REJECTED, $change->fresh()->status);
    }

    public function test_submitting_for_review_needs_a_reviewer_and_only_the_reviewer_can_approve(): void
    {
        $assignee = $this->userWithPermissions(['tasks.view', 'tasks.change_status'], DataScope::Own);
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

    public function test_a_collaborator_with_view_permission_can_open_only_the_collaborated_task(): void
    {
        $admin = $this->admin();
        $helper = User::factory()->create();

        $this->actingAs($admin)->post('/tasks', $this->payload([
            'organizational_unit_id' => $this->unit->id,
            'collaborator_ids' => [$helper->id],
        ]))->assertRedirect();

        $task = Task::query()->firstOrFail();

        $this->actingAs($helper)->get("/tasks/{$task->id}")->assertForbidden();

        $helper->assignRole($this->makeRole('Collaborator', ['tasks.view'], DataScope::Own));
        $this->flushAccess();

        $this->actingAs($helper)->get("/tasks/{$task->id}")->assertOk();
        // Collaborators with tasks.view only see tasks they take part in.
        $this->actingAs($helper)->get('/tasks')
            ->assertOk()
            ->assertInertia(fn ($page) => $page->has('tasks.data', 1)->where('tasks.data.0.id', $task->id));
    }

    // Deadline approval security tests

    public function test_unauthorized_user_cannot_approve_deadline_change(): void
    {
        $assignee = $this->userWithPermissions(['tasks.view', 'tasks.change_status'], DataScope::Own);
        $task = $this->task(['assignee_user_id' => $assignee->id, 'due_date' => $this->d(30)]);
        $nobody = User::factory()->create();

        $this->actingAs($assignee)->post("/tasks/{$task->id}/deadline-changes", ['to_date' => $this->d(50), 'reason' => 'Waiting on data'])->assertRedirect();
        $change = $task->deadlineChanges()->firstOrFail();

        $this->actingAs($nobody)->post("/tasks/{$task->id}/deadline-changes/{$change->id}/decision", ['decision' => 'approve'])->assertForbidden();

        $this->assertSame($this->d(30), $task->fresh()->due_date->toDateString());
        $this->assertSame(TaskDeadlineChange::PENDING, $change->fresh()->status);
    }

    public function test_unauthorized_user_cannot_reject_deadline_change(): void
    {
        $assignee = $this->userWithPermissions(['tasks.view', 'tasks.change_status'], DataScope::Own);
        $task = $this->task(['assignee_user_id' => $assignee->id, 'due_date' => $this->d(30)]);
        $nobody = User::factory()->create();

        $this->actingAs($assignee)->post("/tasks/{$task->id}/deadline-changes", ['to_date' => $this->d(50), 'reason' => 'Waiting on data'])->assertRedirect();
        $change = $task->deadlineChanges()->firstOrFail();

        $this->actingAs($nobody)->post("/tasks/{$task->id}/deadline-changes/{$change->id}/decision", ['decision' => 'reject'])->assertForbidden();

        $this->assertSame($this->d(30), $task->fresh()->due_date->toDateString());
        $this->assertSame(TaskDeadlineChange::PENDING, $change->fresh()->status);
    }

    public function test_requester_without_update_permission_cannot_self_approve(): void
    {
        $assignee = $this->userWithPermissions(['tasks.view', 'tasks.change_status'], DataScope::Own);
        $task = $this->task(['assignee_user_id' => $assignee->id, 'due_date' => $this->d(30)]);

        // Assignee without update permission creates a pending request
        $this->actingAs($assignee)->post("/tasks/{$task->id}/deadline-changes", ['to_date' => $this->d(50), 'reason' => 'Waiting on data'])->assertRedirect();
        $change = $task->deadlineChanges()->firstOrFail();
        $this->assertSame(TaskDeadlineChange::PENDING, $change->status);

        // Same assignee tries to approve their own request - should be forbidden
        $this->actingAs($assignee)->post("/tasks/{$task->id}/deadline-changes/{$change->id}/decision", ['decision' => 'approve'])->assertForbidden();

        $this->assertSame($this->d(30), $task->fresh()->due_date->toDateString());
        $this->assertSame(TaskDeadlineChange::PENDING, $change->fresh()->status);
    }

    public function test_requester_with_update_permission_gets_auto_approval(): void
    {
        $assignee = $this->userWithPermissions(['projects.view', 'tasks.view', 'tasks.update'], DataScope::All);
        $task = $this->task(['assignee_user_id' => $assignee->id, 'due_date' => $this->d(30)]);

        // Assignee with update permission gets auto-approval
        $this->actingAs($assignee)->post("/tasks/{$task->id}/deadline-changes", ['to_date' => $this->d(50), 'reason' => 'Waiting on data'])->assertRedirect();

        $task->refresh();
        $this->assertSame($this->d(50), $task->due_date->toDateString());

        $change = $task->deadlineChanges()->firstOrFail();
        $this->assertSame(TaskDeadlineChange::APPROVED, $change->status);
        $this->assertSame($assignee->id, $change->requested_by);
        $this->assertSame($assignee->id, $change->decided_by);
    }

    /**
     * A failure on the last write of the transaction (the approval audit) happens after the
     * deadline and the decision metadata were written: the rollback must take all of them back.
     * The failing AuditTrail is injected per test, so no global model observer can leak.
     */
    public function test_decision_rolls_back_deadline_decision_and_audit_when_a_later_step_fails(): void
    {
        $assignee = $this->userWithPermissions(['tasks.view', 'tasks.change_status'], DataScope::Own);
        $task = $this->task(['assignee_user_id' => $assignee->id, 'due_date' => $this->d(30)]);
        $editor = $this->userWithPermissions(['projects.view', 'tasks.view', 'tasks.update'], DataScope::All);

        $this->actingAs($assignee)->post("/tasks/{$task->id}/deadline-changes", ['to_date' => $this->d(50), 'reason' => 'Waiting on data'])->assertRedirect();
        $change = $task->deadlineChanges()->firstOrFail();

        $auditsBefore = AuditLog::query()->count();

        $this->app->instance(AuditTrail::class, new class(app(ActivityLogAuditTrail::class)) implements AuditTrail
        {
            public function __construct(private readonly AuditTrail $real) {}

            public function record(string $action, Model $subject, ?array $before, ?array $after, ?string $reason, ?User $actor): void
            {
                if ($action === 'task.deadline_approved') {
                    throw new RuntimeException('audit write failed');
                }

                $this->real->record($action, $subject, $before, $after, $reason, $actor);
            }
        });

        try {
            app(TaskService::class)->decideDeadlineChange($task, $change, true, 'OK', $editor);
            $this->fail('Expected exception to be thrown');
        } catch (RuntimeException $exception) {
            $this->assertSame('audit write failed', $exception->getMessage());
        }

        $task->refresh();
        $change->refresh();

        // Deadline, decision metadata and the audit rows written inside the transaction are all gone.
        $this->assertSame($this->d(30), $task->due_date->toDateString());
        $this->assertSame(TaskDeadlineChange::PENDING, $change->status);
        $this->assertNull($change->decided_by);
        $this->assertNull($change->decided_at);
        $this->assertNull($change->decision_note);
        $this->assertSame($auditsBefore, AuditLog::query()->count());
    }

    public function test_editor_can_approve_deadline_change(): void
    {
        $assignee = $this->userWithPermissions(['tasks.view', 'tasks.change_status'], DataScope::Own);
        $task = $this->task(['assignee_user_id' => $assignee->id, 'due_date' => $this->d(30)]);
        $editor = $this->userWithPermissions(['projects.view', 'tasks.view', 'tasks.update'], DataScope::All);

        $this->actingAs($assignee)->post("/tasks/{$task->id}/deadline-changes", ['to_date' => $this->d(50), 'reason' => 'Waiting on data'])->assertRedirect();
        $change = $task->deadlineChanges()->firstOrFail();

        $this->actingAs($editor)->post("/tasks/{$task->id}/deadline-changes/{$change->id}/decision", ['decision' => 'approve', 'note' => 'OK'])->assertRedirect();

        $this->assertSame($this->d(50), $task->fresh()->due_date->toDateString());
        $change->refresh();
        $this->assertSame(TaskDeadlineChange::APPROVED, $change->status);
        $this->assertSame($editor->id, $change->decided_by);
    }

    public function test_editor_can_reject_deadline_change(): void
    {
        $assignee = $this->userWithPermissions(['tasks.view', 'tasks.change_status'], DataScope::Own);
        $task = $this->task(['assignee_user_id' => $assignee->id, 'due_date' => $this->d(30)]);
        $editor = $this->userWithPermissions(['projects.view', 'tasks.view', 'tasks.update'], DataScope::All);

        $this->actingAs($assignee)->post("/tasks/{$task->id}/deadline-changes", ['to_date' => $this->d(50), 'reason' => 'Waiting on data'])->assertRedirect();
        $change = $task->deadlineChanges()->firstOrFail();

        $this->actingAs($editor)->post("/tasks/{$task->id}/deadline-changes/{$change->id}/decision", ['decision' => 'reject', 'note' => 'Not justified'])->assertRedirect();

        $this->assertSame($this->d(30), $task->fresh()->due_date->toDateString());
        $change->refresh();
        $this->assertSame(TaskDeadlineChange::REJECTED, $change->status);
        $this->assertSame($editor->id, $change->decided_by);
    }

    public function test_repeated_approval_is_rejected(): void
    {
        $assignee = $this->userWithPermissions(['tasks.view', 'tasks.change_status'], DataScope::Own);
        $task = $this->task(['assignee_user_id' => $assignee->id, 'due_date' => $this->d(30)]);
        $editor = $this->userWithPermissions(['projects.view', 'tasks.view', 'tasks.update'], DataScope::All);

        $this->actingAs($assignee)->post("/tasks/{$task->id}/deadline-changes", ['to_date' => $this->d(50), 'reason' => 'Waiting on data'])->assertRedirect();
        $change = $task->deadlineChanges()->firstOrFail();

        $this->actingAs($editor)->post("/tasks/{$task->id}/deadline-changes/{$change->id}/decision", ['decision' => 'approve'])->assertRedirect();
        $this->actingAs($editor)->post("/tasks/{$task->id}/deadline-changes/{$change->id}/decision", ['decision' => 'reject'])->assertSessionHasErrors('decision');

        $change->refresh();
        $this->assertSame(TaskDeadlineChange::APPROVED, $change->status);
    }

    public function test_repeated_rejection_is_rejected(): void
    {
        $assignee = $this->userWithPermissions(['tasks.view', 'tasks.change_status'], DataScope::Own);
        $task = $this->task(['assignee_user_id' => $assignee->id, 'due_date' => $this->d(30)]);
        $editor = $this->userWithPermissions(['projects.view', 'tasks.view', 'tasks.update'], DataScope::All);

        $this->actingAs($assignee)->post("/tasks/{$task->id}/deadline-changes", ['to_date' => $this->d(50), 'reason' => 'Waiting on data'])->assertRedirect();
        $change = $task->deadlineChanges()->firstOrFail();

        $this->actingAs($editor)->post("/tasks/{$task->id}/deadline-changes/{$change->id}/decision", ['decision' => 'reject'])->assertRedirect();
        $this->actingAs($editor)->post("/tasks/{$task->id}/deadline-changes/{$change->id}/decision", ['decision' => 'approve'])->assertSessionHasErrors('decision');

        $change->refresh();
        $this->assertSame(TaskDeadlineChange::REJECTED, $change->status);
    }

    public function test_invalid_proposed_date_is_rejected(): void
    {
        $assignee = $this->userWithPermissions(['tasks.view', 'tasks.change_status'], DataScope::Own);
        $task = $this->task(['assignee_user_id' => $assignee->id, 'due_date' => $this->d(30), 'start_date' => $this->d(10)]);

        // Date before start date
        $this->actingAs($assignee)->post("/tasks/{$task->id}/deadline-changes", ['to_date' => $this->d(5), 'reason' => 'Too early'])->assertSessionHasErrors('to_date');

        // Date violating parent task constraint (if parent exists)
        $parent = $this->task(['due_date' => $this->d(20)]);
        $child = $this->task(['parent_task_id' => $parent->id, 'assignee_user_id' => $assignee->id, 'due_date' => $this->d(15)]);
        $this->actingAs($assignee)->post("/tasks/{$child->id}/deadline-changes", ['to_date' => $this->d(25), 'reason' => 'After parent'])->assertSessionHasErrors('to_date');
    }

    /** Sequential decisions, not simultaneous ones: the first decision is recorded, the second finds it already decided. */
    public function test_a_second_decision_after_the_first_one_is_refused(): void
    {
        $assignee = $this->userWithPermissions(['tasks.view', 'tasks.change_status'], DataScope::Own);
        $task = $this->task(['assignee_user_id' => $assignee->id, 'due_date' => $this->d(30)]);
        $editor1 = $this->userWithPermissions(['projects.view', 'tasks.view', 'tasks.update'], DataScope::All);
        $editor2 = $this->userWithPermissions(['projects.view', 'tasks.view', 'tasks.update'], DataScope::All);

        $this->actingAs($assignee)->post("/tasks/{$task->id}/deadline-changes", ['to_date' => $this->d(50), 'reason' => 'Waiting on data'])->assertRedirect();
        $change = $task->deadlineChanges()->firstOrFail();

        $this->actingAs($editor1)->post("/tasks/{$task->id}/deadline-changes/{$change->id}/decision", ['decision' => 'approve'])->assertRedirect();
        $this->actingAs($editor2)->post("/tasks/{$task->id}/deadline-changes/{$change->id}/decision", ['decision' => 'reject'])->assertSessionHasErrors('decision');

        $change->refresh();
        $this->assertSame(TaskDeadlineChange::APPROVED, $change->status);
        $this->assertSame($editor1->id, $change->decided_by);
    }

    /**
     * The auto-approval policy: Gate::allows('update', $task) on the server decides whether the
     * requester's own change is approved on the spot. A requester without edit permission always
     * gets a pending request, whatever extra fields they submit, and only editors may decide it.
     */
    public function test_auto_approval_follows_edit_permission_and_ignores_client_input(): void
    {
        $assignee = $this->userWithPermissions(['tasks.view', 'tasks.change_status'], DataScope::Own);
        $task = $this->task(['assignee_user_id' => $assignee->id, 'due_date' => $this->d(30)]);

        $this->actingAs($assignee)->post("/tasks/{$task->id}/deadline-changes", [
            'to_date' => $this->d(50),
            'reason' => 'Waiting on data',
            'auto_approve' => true,
        ])->assertRedirect();

        $change = $task->deadlineChanges()->firstOrFail();
        $this->assertSame(TaskDeadlineChange::PENDING, $change->status);
        $this->assertNull($change->decided_by);
        $this->assertSame($this->d(30), $task->fresh()->due_date->toDateString());

        // The same requester still cannot decide their own request: the route needs edit permission.
        $this->actingAs($assignee)->post("/tasks/{$task->id}/deadline-changes/{$change->id}/decision", ['decision' => 'approve'])->assertForbidden();
        $this->assertSame(TaskDeadlineChange::PENDING, $change->fresh()->status);
    }

    public function test_failed_decision_leaves_no_partial_updates(): void
    {
        $assignee = $this->userWithPermissions(['tasks.view', 'tasks.change_status'], DataScope::Own);
        $task = $this->task(['assignee_user_id' => $assignee->id, 'due_date' => $this->d(30)]);
        $editor = $this->userWithPermissions(['projects.view', 'tasks.view', 'tasks.update'], DataScope::All);

        $this->actingAs($assignee)->post("/tasks/{$task->id}/deadline-changes", ['to_date' => $this->d(50), 'reason' => 'Waiting on data'])->assertRedirect();
        $change = $task->deadlineChanges()->firstOrFail();

        // Try to decide on a non-existent task (simulate error)
        $this->actingAs($editor)->post("/tasks/999999/deadline-changes/{$change->id}/decision", ['decision' => 'approve'])->assertNotFound();

        $task->refresh();
        $change->refresh();

        // Original task deadline unchanged
        $this->assertSame($this->d(30), $task->due_date->toDateString());
        // Change remains pending
        $this->assertSame(TaskDeadlineChange::PENDING, $change->status);
        $this->assertNull($change->decided_by);
    }

    public function test_deadline_request_belongs_to_task_enforced(): void
    {
        $assignee = $this->userWithPermissions(['tasks.view', 'tasks.change_status'], DataScope::Own);
        $task1 = $this->task(['assignee_user_id' => $assignee->id, 'due_date' => $this->d(30)]);
        $task2 = $this->task(['due_date' => $this->d(30)]);
        $editor = $this->userWithPermissions(['projects.view', 'tasks.view', 'tasks.update'], DataScope::All);

        $this->actingAs($assignee)->post("/tasks/{$task1->id}/deadline-changes", ['to_date' => $this->d(50), 'reason' => 'Waiting on data'])->assertRedirect();
        $change = $task1->deadlineChanges()->firstOrFail();

        // Try to approve the change from task1 using task2's endpoint - route binding prevents this
        $this->actingAs($editor)->post("/tasks/{$task2->id}/deadline-changes/{$change->id}/decision", ['decision' => 'approve'])->assertNotFound();

        $task1->refresh();
        $change->refresh();
        $this->assertSame($this->d(30), $task1->due_date->toDateString());
        $this->assertSame(TaskDeadlineChange::PENDING, $change->status);
    }
}
