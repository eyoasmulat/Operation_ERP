<?php

namespace Tests\Feature\Tasks;

use App\Authorization\DataScope;
use App\Models\EmployeeProfile;
use App\Models\OrganizationalUnit;
use App\Models\Project;
use App\Models\Task;
use App\Models\TaskChecklistItem;
use App\Models\TaskDeadlineChange;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\InteractsWithAccessControl;
use Tests\TestCase;

class TaskOwnershipAndPermissionsTest extends TestCase
{
    use InteractsWithAccessControl, RefreshDatabase;

    private const PERMS = ['projects.view', 'tasks.view', 'tasks.create', 'tasks.update', 'tasks.assign', 'tasks.change_status'];

    private OrganizationalUnit $unit;

    private User $lead;

    private User $assigneeA;

    private User $assigneeB;

    private User $admin;

    private Project $project;

    private Task $taskA;

    private Task $taskB;

    protected function setUp(): void
    {
        parent::setUp();

        $this->syncPermissions();
        $this->unit = OrganizationalUnit::factory()->create();

        $this->lead = $this->userWithPermissions(self::PERMS, DataScope::Unit);
        $this->assigneeA = $this->userWithPermissions(self::PERMS, DataScope::Unit);
        $this->assigneeB = $this->userWithPermissions(self::PERMS, DataScope::Unit);
        $this->admin = $this->userWithPermissions(self::PERMS, DataScope::All);

        $this->inUnit($this->lead, $this->unit);
        $this->inUnit($this->assigneeA, $this->unit);
        $this->inUnit($this->assigneeB, $this->unit);

        $this->project = Project::factory()->create([
            'organizational_unit_id' => $this->unit->id,
            'owner_user_id' => $this->lead->id,
            'lead_user_id' => $this->lead->id,
            'status' => 'active',
        ]);

        $this->project->members()->create(['user_id' => $this->assigneeA->id]);
        $this->project->members()->create(['user_id' => $this->assigneeB->id]);

        $this->taskA = Task::factory()->create([
            'project_id' => $this->project->id,
            'organizational_unit_id' => $this->unit->id,
            'owner_user_id' => $this->lead->id,
            'assignee_user_id' => $this->assigneeA->id,
            'status' => 'in_progress',
        ]);

        $this->taskB = Task::factory()->create([
            'project_id' => $this->project->id,
            'organizational_unit_id' => $this->unit->id,
            'owner_user_id' => $this->lead->id,
            'assignee_user_id' => $this->assigneeB->id,
            'status' => 'in_progress',
        ]);

        $this->flushAccess();
    }

    private function inUnit(User $user, OrganizationalUnit $unit): void
    {
        EmployeeProfile::factory()->create(['user_id' => $user->id, 'organizational_unit_id' => $unit->id]);
        $this->flushAccess();
    }

    public function test_assignee_can_update_own_task(): void
    {
        $this->assertTrue($this->assigneeA->can('update', $this->taskA));
        $this->actingAs($this->assigneeA)
            ->get(route('tasks.edit', $this->taskA))
            ->assertOk();
    }

    public function test_project_lead_can_update_any_task_in_their_project(): void
    {
        $this->assertTrue($this->lead->can('update', $this->taskA));
        $this->assertTrue($this->lead->can('update', $this->taskB));

        $this->actingAs($this->lead)
            ->get(route('tasks.edit', $this->taskA))
            ->assertOk();
    }

    public function test_project_owner_can_update_any_task_in_their_project(): void
    {
        $owner = $this->userWithPermissions(self::PERMS, DataScope::Unit);
        $this->inUnit($owner, $this->unit);

        $project = Project::factory()->create([
            'organizational_unit_id' => $this->unit->id,
            'owner_user_id' => $owner->id,
            'lead_user_id' => $this->lead->id,
            'status' => 'active',
        ]);

        $task = Task::factory()->create([
            'project_id' => $project->id,
            'organizational_unit_id' => $this->unit->id,
            'owner_user_id' => $this->lead->id,
            'assignee_user_id' => $this->assigneeA->id,
            'status' => 'in_progress',
        ]);

        $this->flushAccess();

        $this->assertTrue($owner->can('update', $task));
        $this->actingAs($owner)
            ->get(route('tasks.edit', $task))
            ->assertOk();
    }

    public function test_peer_member_cannot_update_another_members_task(): void
    {
        // Assignee B is in the same unit and project, but does not own or lead Task A
        $this->assertFalse($this->assigneeB->can('update', $this->taskA));

        $this->actingAs($this->assigneeB)
            ->get(route('tasks.edit', $this->taskA))
            ->assertForbidden();

        $this->actingAs($this->assigneeB)
            ->put(route('tasks.update', $this->taskA), [
                'title' => 'Hijacked Title',
                'priority' => 'high',
            ])
            ->assertForbidden();
    }

    public function test_peer_member_cannot_change_status_of_another_members_task(): void
    {
        $this->assertFalse($this->assigneeB->can('changeStatus', $this->taskA));

        $this->actingAs($this->assigneeB)
            ->post(route('tasks.status', $this->taskA), [
                'status' => 'completed',
            ])
            ->assertForbidden();
    }

    public function test_peer_member_cannot_modify_checklist_on_another_members_task(): void
    {
        $item = TaskChecklistItem::create([
            'task_id' => $this->taskA->id,
            'title' => 'Original Item',
            'is_done' => false,
        ]);

        $this->actingAs($this->assigneeB)
            ->post(route('tasks.checklist.toggle', [$this->taskA, $item]))
            ->assertForbidden();

        $this->actingAs($this->assigneeB)
            ->post(route('tasks.checklist.store', $this->taskA), ['title' => 'Hacked Item'])
            ->assertForbidden();
    }

    public function test_requester_cannot_approve_own_deadline_change(): void
    {
        $change = TaskDeadlineChange::create([
            'task_id' => $this->taskA->id,
            'from_date' => $this->taskA->due_date ?? now(),
            'to_date' => now()->addDays(5),
            'reason' => 'Need more time',
            'requested_by' => $this->assigneeA->id,
            'status' => TaskDeadlineChange::PENDING,
        ]);

        $this->actingAs($this->assigneeA)
            ->post(route('tasks.deadline-changes.decide', [$this->taskA, $change]), [
                'decision' => 'approve',
            ])
            ->assertForbidden();
    }

    public function test_peer_member_cannot_decide_deadline_change(): void
    {
        $change = TaskDeadlineChange::create([
            'task_id' => $this->taskA->id,
            'from_date' => $this->taskA->due_date ?? now(),
            'to_date' => now()->addDays(5),
            'reason' => 'Need more time',
            'requested_by' => $this->assigneeA->id,
            'status' => TaskDeadlineChange::PENDING,
        ]);

        $this->actingAs($this->assigneeB)
            ->post(route('tasks.deadline-changes.decide', [$this->taskA, $change]), [
                'decision' => 'approve',
            ])
            ->assertForbidden();
    }

    public function test_project_lead_can_approve_deadline_change(): void
    {
        $change = TaskDeadlineChange::create([
            'task_id' => $this->taskA->id,
            'from_date' => $this->taskA->due_date ?? now(),
            'to_date' => now()->addDays(5),
            'reason' => 'Need more time',
            'requested_by' => $this->assigneeA->id,
            'status' => TaskDeadlineChange::PENDING,
        ]);

        $this->actingAs($this->lead)
            ->post(route('tasks.deadline-changes.decide', [$this->taskA, $change]), [
                'decision' => 'approve',
            ])
            ->assertRedirect();

        $this->assertSame(TaskDeadlineChange::APPROVED, $change->fresh()->status);
    }

    public function test_admin_with_override_can_update_any_task(): void
    {
        $this->assertTrue($this->admin->can('update', $this->taskA));

        $this->actingAs($this->admin)
            ->get(route('tasks.edit', $this->taskA))
            ->assertOk();
    }

    public function test_datatable_actions_hide_edit_for_unauthorized_tasks(): void
    {
        $response = $this->actingAs($this->assigneeA)
            ->getJson('/tasks/data?draw=1&start=0&length=10')
            ->assertOk();

        $rows = $response->json('data');
        $rowTaskA = collect($rows)->first(fn ($r) => str_contains($r['title'], (string) $this->taskA->task_number));
        $rowTaskB = collect($rows)->first(fn ($r) => str_contains($r['title'], (string) $this->taskB->task_number));

        // Assignee A can edit their own task (Task A)
        $this->assertNotNull($rowTaskA);
        $this->assertStringContainsString('/edit', $rowTaskA['actions']);

        // Assignee A cannot edit Task B (assigned to Assignee B)
        $this->assertNotNull($rowTaskB);
        $this->assertStringNotContainsString('/edit', $rowTaskB['actions']);
    }
}
