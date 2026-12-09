<?php

namespace Tests\Feature\Tasks;

use App\Authorization\DataScope;
use App\Models\EmployeeProfile;
use App\Models\OrganizationalUnit;
use App\Models\Project;
use App\Models\Task;
use App\Models\TaskDependency;
use App\Models\User;
use App\Services\Projects\ProjectProgress;
use App\Services\Tasks\TaskProgress;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\InteractsWithAccessControl;
use Tests\TestCase;

class TaskManagementTest extends TestCase
{
    use InteractsWithAccessControl, RefreshDatabase;

    private const ALL = ['projects.view', 'tasks.view', 'tasks.create', 'tasks.update', 'tasks.assign', 'tasks.change_status'];

    private OrganizationalUnit $unitA;

    private OrganizationalUnit $unitB;

    protected function setUp(): void
    {
        parent::setUp();

        $this->syncPermissions();
        $this->unitA = OrganizationalUnit::factory()->create();
        $this->unitB = OrganizationalUnit::factory()->create();
    }

    private function admin(): User
    {
        return $this->userWithPermissions(self::ALL, DataScope::All);
    }

    private function nobody(): User
    {
        return User::factory()->create();
    }

    private function project(array $overrides = []): Project
    {
        return Project::factory()->create(['organizational_unit_id' => $this->unitA->id, 'status' => 'active', ...$overrides]);
    }

    private function task(array $overrides = []): Task
    {
        return Task::factory()->create(['organizational_unit_id' => $this->unitA->id, ...$overrides]);
    }

    private function inUnit(User $user, OrganizationalUnit $unit): void
    {
        EmployeeProfile::factory()->create(['user_id' => $user->id, 'organizational_unit_id' => $unit->id]);
        $this->flushAccess();
    }

    private function payload(array $overrides = []): array
    {
        return [
            'title' => 'Write the spec',
            'description' => 'First draft',
            'expected_output' => 'A reviewed draft',
            'priority' => 'high',
            'start_date' => now()->addDays(10)->toDateString(),
            'due_date' => now()->addDays(30)->toDateString(),
            ...$overrides,
        ];
    }

    /** The edit form never submits a deadline (deadline changes go through their own workflow). */
    private function updatePayload(array $overrides = []): array
    {
        $payload = $this->payload();
        unset($payload['due_date']);

        return [...$payload, ...$overrides];
    }

    // ---- creation and validation -----------------------------------------------------------------

    public function test_a_project_task_is_created_with_number_status_unit_and_history(): void
    {
        $admin = $this->admin();
        $project = $this->project();

        $this->actingAs($admin)->post('/tasks', $this->payload(['project_id' => $project->id, 'assignee_user_id' => $project->owner_user_id]))
            ->assertRedirect();

        $task = Task::query()->firstOrFail();
        $this->assertMatchesRegularExpression('/^TSK-\d{4}-0001$/', $task->task_number);
        $this->assertSame('todo', $task->status);
        $this->assertSame($project->id, $task->project_id);
        $this->assertSame($this->unitA->id, $task->organizational_unit_id);
        $this->assertSame($admin->id, $task->owner_user_id);
        $this->assertSame(1, $task->statusHistory()->count());
    }

    public function test_a_standalone_task_needs_a_unit(): void
    {
        $admin = $this->admin();

        $this->actingAs($admin)->post('/tasks', $this->payload())->assertSessionHasErrors('organizational_unit_id');
        $this->actingAs($admin)->post('/tasks', $this->payload(['organizational_unit_id' => $this->unitA->id]))->assertRedirect();

        $this->assertNull(Task::query()->firstOrFail()->project_id);
    }

    public function test_validation_rejects_bad_dates_priority_and_deactivated_people(): void
    {
        $admin = $this->admin();
        $gone = User::factory()->create(['deactivated_at' => now()]);

        $this->actingAs($admin)->post('/tasks', $this->payload([
            'title' => '',
            'due_date' => '2026-10-01',
            'priority' => 'whenever',
            'assignee_user_id' => $gone->id,
            'organizational_unit_id' => $this->unitA->id,
        ]))->assertSessionHasErrors(['title', 'due_date', 'priority', 'assignee_user_id']);

        $this->assertSame(0, Task::query()->count());
    }

    public function test_task_dates_must_be_within_project_dates(): void
    {
        $admin = $this->admin();
        $project = $this->project([
            'start_date' => '2026-11-01',
            'planned_end_date' => '2026-11-30',
        ]);

        // Start date before project start date
        $this->actingAs($admin)->post('/tasks', $this->payload([
            'project_id' => $project->id,
            'assignee_user_id' => $project->owner_user_id,
            'start_date' => '2026-10-25',
            'due_date' => '2026-11-15',
        ]))->assertSessionHasErrors('start_date');

        // Due date after project planned end date
        $this->actingAs($admin)->post('/tasks', $this->payload([
            'project_id' => $project->id,
            'assignee_user_id' => $project->owner_user_id,
            'start_date' => '2026-11-10',
            'due_date' => '2026-12-05',
        ]))->assertSessionHasErrors('due_date');

        // Due date before project start date
        $this->actingAs($admin)->post('/tasks', $this->payload([
            'project_id' => $project->id,
            'assignee_user_id' => $project->owner_user_id,
            'start_date' => '2026-10-20',
            'due_date' => '2026-10-25',
        ]))->assertSessionHasErrors(['start_date', 'due_date']);

        // Valid dates within project bounds succeed
        $this->actingAs($admin)->post('/tasks', $this->payload([
            'project_id' => $project->id,
            'assignee_user_id' => $project->owner_user_id,
            'start_date' => '2026-11-05',
            'due_date' => '2026-11-25',
        ]))->assertRedirect();

        $this->assertSame(1, Task::query()->count());
    }

    public function test_a_project_task_can_only_go_to_someone_involved_in_the_project(): void
    {
        $admin = $this->admin();
        $project = $this->project();
        $outsider = $this->nobody();
        $member = $this->nobody();
        $project->members()->create(['user_id' => $member->id]);

        $this->actingAs($admin)->post('/tasks', $this->payload(['project_id' => $project->id, 'assignee_user_id' => $outsider->id]))
            ->assertSessionHasErrors('assignee_user_id');
        $this->actingAs($admin)->post('/tasks', $this->payload(['project_id' => $project->id, 'assignee_user_id' => $member->id]))
            ->assertRedirect();
    }

    public function test_milestone_and_deliverable_must_belong_to_the_tasks_project(): void
    {
        $admin = $this->admin();
        $project = $this->project();
        $other = $this->project();
        $foreignMilestone = $other->milestones()->create(['title' => 'Elsewhere']);
        $deliverable = $project->deliverables()->create(['title' => 'Spec']);

        $this->actingAs($admin)->post('/tasks', $this->payload(['project_id' => $project->id, 'milestone_id' => $foreignMilestone->id]))
            ->assertSessionHasErrors('milestone_id');
        $this->actingAs($admin)->post('/tasks', $this->payload(['project_id' => $project->id, 'deliverable_id' => $deliverable->id]))
            ->assertRedirect();
    }

    public function test_tasks_cannot_be_added_to_a_closed_or_archived_project(): void
    {
        $admin = $this->admin();
        $closed = $this->project(['status' => 'completed']);

        $this->actingAs($admin)->post('/tasks', $this->payload(['project_id' => $closed->id]))->assertSessionHasErrors('access');
        $this->assertSame(0, Task::query()->count());
    }

    public function test_creating_needs_the_permission_and_a_place_in_reach(): void
    {
        $viewer = $this->userWithPermissions(['tasks.view'], DataScope::All);
        $this->actingAs($viewer)->post('/tasks', $this->payload(['organizational_unit_id' => $this->unitA->id]))->assertForbidden();

        $unitCreator = $this->userWithPermissions(['tasks.view', 'tasks.create'], DataScope::Unit);
        $this->inUnit($unitCreator, $this->unitA);
        $this->actingAs($unitCreator)->post('/tasks', $this->payload(['organizational_unit_id' => $this->unitB->id]))->assertForbidden();
        $this->actingAs($unitCreator)->post('/tasks', $this->payload(['organizational_unit_id' => $this->unitA->id]))->assertRedirect();
    }

    public function test_a_project_lead_requires_explicit_permissions_to_create_tasks_in_their_project(): void
    {
        $lead = $this->nobody();
        $project = $this->project(['lead_user_id' => $lead->id]);
        $this->flushAccess();

        $this->actingAs($lead)->post('/tasks', $this->payload(['project_id' => $project->id, 'assignee_user_id' => $lead->id]))->assertForbidden();

        $lead->assignRole($this->makeRole('Lead Task Creator', ['projects.view', 'tasks.view', 'tasks.create'], DataScope::Own));
        $this->flushAccess();

        $this->actingAs($lead)->post('/tasks', $this->payload(['project_id' => $project->id, 'assignee_user_id' => $lead->id]))->assertRedirect();
        $this->assertSame(1, Task::query()->count());

        $stranger = $this->userWithPermissions(['tasks.view', 'tasks.create'], DataScope::Own);
        $this->actingAs($stranger)->post('/tasks', $this->payload(['project_id' => $project->id]))->assertForbidden();
    }

    // ---- access ---------------------------------------------------------------------------------------

    public function test_lists_and_records_follow_the_data_scope(): void
    {
        $manager = $this->userWithPermissions(['tasks.view'], DataScope::Unit);
        $this->inUnit($manager, $this->unitA);
        $inA = $this->task();
        $inB = $this->task(['organizational_unit_id' => $this->unitB->id]);

        $ids = collect($this->actingAs($manager)->get('/tasks')->inertiaProps('tasks.data'))->pluck('id')->all();
        $this->assertSame([$inA->id], $ids);

        $this->actingAs($manager)->get("/tasks/{$inA->id}")->assertOk();
        $this->actingAs($manager)->get("/tasks/{$inB->id}")->assertForbidden();
    }

    public function test_assignee_owner_and_project_members_reach_tasks_with_view_permission_and_not_without_a_role(): void
    {
        $unassignedRole = $this->nobody();
        $assignee = $this->userWithPermissions(['tasks.view'], DataScope::Own);
        $member = $this->userWithPermissions(['projects.view', 'tasks.view'], DataScope::Own);
        $stranger = $this->nobody();
        $project = $this->project();
        $project->members()->create(['user_id' => $member->id]);
        $project->members()->create(['user_id' => $unassignedRole->id]);
        $projectTask = $this->task(['project_id' => $project->id]);
        $assigned = $this->task(['assignee_user_id' => $assignee->id]);
        $this->flushAccess();

        $this->actingAs($unassignedRole)->get("/tasks/{$projectTask->id}")->assertForbidden();
        $this->actingAs($member)->get("/tasks/{$projectTask->id}")->assertOk();
        $this->actingAs($assignee)->get("/tasks/{$assigned->id}")->assertOk();
        $this->actingAs($stranger)->get("/tasks/{$assigned->id}")->assertForbidden();
        $this->actingAs($stranger)->get('/tasks')->assertForbidden();

        $mine = collect($this->actingAs($assignee)->get('/tasks')->inertiaProps('tasks.data'))->pluck('id')->all();
        $this->assertSame([$assigned->id], $mine);

        // A member can read, not edit.
        $this->actingAs($member)->get("/tasks/{$projectTask->id}/edit")->assertForbidden();
    }

    public function test_tasks_of_a_restricted_project_hide_from_unit_scope_but_not_from_members(): void
    {
        $viewer = $this->userWithPermissions(['tasks.view', 'projects.view'], DataScope::Unit);
        $this->inUnit($viewer, $this->unitA);
        $project = $this->project(['visibility' => 'restricted']);
        $task = $this->task(['project_id' => $project->id]);
        $this->flushAccess();

        $this->actingAs($viewer)->get("/tasks/{$task->id}")->assertForbidden();
        $this->assertSame([], collect($this->actingAs($viewer)->get('/tasks')->inertiaProps('tasks.data'))->pluck('id')->all());

        $project->members()->create(['user_id' => $viewer->id]);
        $this->flushAccess();
        $this->actingAs($viewer)->get("/tasks/{$task->id}")->assertOk();
    }

    public function test_guests_are_sent_to_login(): void
    {
        $this->get('/tasks')->assertRedirect('/login');
    }

    // ---- editing and assignment -------------------------------------------------------------------------

    public function test_editing_details_works_and_the_project_cannot_be_changed(): void
    {
        $admin = $this->admin();
        $task = $this->task(['owner_user_id' => $admin->id]);
        $other = $this->project();

        $this->actingAs($admin)->put("/tasks/{$task->id}", $this->updatePayload(['title' => 'Renamed']))->assertRedirect(route('tasks.show', $task));
        $this->assertSame('Renamed', $task->fresh()->title);

        $this->actingAs($admin)->put("/tasks/{$task->id}", $this->updatePayload(['project_id' => $other->id]))->assertSessionHasErrors('project_id');
    }

    public function test_changing_owner_or_assignee_needs_assign_permission(): void
    {
        $editor = $this->userWithPermissions(['tasks.view', 'tasks.update'], DataScope::All);
        $task = $this->task();
        $other = $this->nobody();

        $this->actingAs($editor)->put("/tasks/{$task->id}", $this->updatePayload(['title' => 'Edited']))->assertRedirect();
        $this->actingAs($editor)->put("/tasks/{$task->id}", $this->updatePayload(['assignee_user_id' => $other->id]))->assertForbidden();
        $this->assertNull($task->fresh()->assignee_user_id);
    }

    public function test_the_task_owner_can_edit_and_assign_their_own_task(): void
    {
        $owner = $this->userWithPermissions(['tasks.view', 'tasks.update', 'tasks.assign'], DataScope::Own);
        $assignee = $this->nobody();
        $task = $this->task(['owner_user_id' => $owner->id]);
        $this->flushAccess();

        $this->actingAs($owner)->put("/tasks/{$task->id}", $this->updatePayload(['owner_user_id' => $owner->id, 'assignee_user_id' => $assignee->id]))->assertRedirect();
        $this->assertSame($assignee->id, $task->fresh()->assignee_user_id);
    }

    public function test_a_closed_task_is_read_only_until_reopened(): void
    {
        $admin = $this->admin();
        $task = $this->task(['status' => 'completed']);

        $this->actingAs($admin)->put("/tasks/{$task->id}", $this->updatePayload())->assertSessionHasErrors('access');
        $this->actingAs($admin)->post("/tasks/{$task->id}/checklist", ['title' => 'x'])->assertSessionHasErrors('access');
        $this->actingAs($admin)->post("/tasks/{$task->id}/status", ['status' => 'in_progress', 'reason' => 'Reopening to continue work'])->assertRedirect();
        $this->assertSame('in_progress', $task->fresh()->status);
    }

    public function test_tasks_of_a_closed_project_are_read_only(): void
    {
        $admin = $this->admin();
        $project = $this->project(['status' => 'completed']);
        $task = $this->task(['project_id' => $project->id]);

        $this->actingAs($admin)->put("/tasks/{$task->id}", $this->updatePayload())->assertSessionHasErrors('access');
        $this->actingAs($admin)->post("/tasks/{$task->id}/status", ['status' => 'in_progress'])->assertSessionHasErrors('access');
    }

    // ---- status ----------------------------------------------------------------------------------------------

    public function test_status_follows_the_configured_transitions_and_is_recorded(): void
    {
        $admin = $this->admin();
        $task = $this->task();

        $this->actingAs($admin)->post("/tasks/{$task->id}/status", ['status' => 'in_progress'])->assertRedirect();
        $this->assertSame('in_progress', $task->fresh()->status);

        $this->actingAs($admin)->post("/tasks/{$task->id}/status", ['status' => 'nonsense'])->assertSessionHasErrors('status');
        $this->actingAs($admin)->post("/tasks/{$task->id}/status", ['status' => 'in_progress'])->assertSessionHasErrors('status');

        $fresh = $this->task();
        $this->actingAs($admin)->post("/tasks/{$fresh->id}/status", ['status' => 'completed'])->assertSessionHasErrors('status'); // todo -> completed is not allowed
        $this->assertSame(1, $task->statusHistory()->where('to_status', 'in_progress')->count());
    }

    public function test_completing_stamps_and_reopening_clears_the_completion_time(): void
    {
        $admin = $this->admin();
        $task = $this->task(['status' => 'in_progress']);

        $this->actingAs($admin)->post("/tasks/{$task->id}/status", ['status' => 'completed'])->assertRedirect();
        $this->assertNotNull($task->fresh()->completed_at);

        $this->actingAs($admin)->post("/tasks/{$task->id}/status", ['status' => 'in_progress', 'reason' => 'More work needed'])->assertRedirect();
        $this->assertNull($task->fresh()->completed_at);
    }

    public function test_some_status_changes_need_a_reason(): void
    {
        $admin = $this->admin();
        $task = $this->task();

        $this->actingAs($admin)->post("/tasks/{$task->id}/status", ['status' => 'blocked'])->assertSessionHasErrors('reason');
        $this->actingAs($admin)->post("/tasks/{$task->id}/status", ['status' => 'blocked', 'reason' => 'Waiting for access'])->assertRedirect();
        $this->assertSame('Waiting for access', $task->statusHistory()->first()->reason);
    }

    public function test_the_assignee_can_change_status_but_a_plain_viewer_cannot(): void
    {
        $assignee = $this->userWithPermissions(['tasks.view', 'tasks.change_status'], DataScope::Own);
        $task = $this->task(['assignee_user_id' => $assignee->id]);
        $viewer = $this->userWithPermissions(['tasks.view'], DataScope::All);
        $this->flushAccess();

        $this->actingAs($viewer)->post("/tasks/{$task->id}/status", ['status' => 'in_progress'])->assertForbidden();
        $this->actingAs($assignee)->post("/tasks/{$task->id}/status", ['status' => 'in_progress'])->assertRedirect();
    }

    public function test_statuses_are_table_driven(): void
    {
        $admin = $this->admin();
        $task = $this->task();

        DB::table('statuses')->insert(['type' => 'task', 'key' => 'waiting', 'label' => 'Waiting', 'sort_order' => 99, 'created_at' => now(), 'updated_at' => now()]);
        DB::table('status_transitions')->insert(['type' => 'task', 'from_key' => 'todo', 'to_key' => 'waiting', 'created_at' => now(), 'updated_at' => now()]);

        $this->actingAs($admin)->post("/tasks/{$task->id}/status", ['status' => 'waiting'])->assertRedirect();
        $this->assertSame('waiting', $task->fresh()->status);
    }

    // ---- dependencies ------------------------------------------------------------------------------------------

    public function test_a_task_cannot_start_or_finish_while_a_dependency_is_open(): void
    {
        $admin = $this->admin();
        $first = $this->task();
        $second = $this->task();
        TaskDependency::query()->create(['task_id' => $second->id, 'depends_on_task_id' => $first->id]);

        $this->actingAs($admin)->post("/tasks/{$second->id}/status", ['status' => 'in_progress'])->assertSessionHasErrors('status');

        $first->update(['status' => 'completed']);
        $this->actingAs($admin)->post("/tasks/{$second->id}/status", ['status' => 'in_progress'])->assertRedirect();
    }

    public function test_dependencies_reject_self_duplicates_and_loops(): void
    {
        $admin = $this->admin();
        $a = $this->task();
        $b = $this->task();
        $c = $this->task();

        $this->actingAs($admin)->post("/tasks/{$a->id}/dependencies", ['depends_on_task_id' => $a->id])->assertSessionHasErrors('depends_on_task_id');
        $this->actingAs($admin)->post("/tasks/{$a->id}/dependencies", ['depends_on_task_id' => $b->id])->assertRedirect();
        $this->actingAs($admin)->post("/tasks/{$a->id}/dependencies", ['depends_on_task_id' => $b->id])->assertSessionHasErrors('depends_on_task_id');
        $this->actingAs($admin)->post("/tasks/{$b->id}/dependencies", ['depends_on_task_id' => $c->id])->assertRedirect();
        $this->actingAs($admin)->post("/tasks/{$c->id}/dependencies", ['depends_on_task_id' => $a->id])->assertSessionHasErrors('depends_on_task_id');

        $this->assertSame(2, TaskDependency::query()->count());
    }

    public function test_a_dependency_on_a_task_the_person_cannot_see_is_refused_and_hidden_in_lists(): void
    {
        $manager = $this->userWithPermissions(['tasks.view', 'tasks.update'], DataScope::Unit);
        $this->inUnit($manager, $this->unitA);
        $mine = $this->task();
        $hidden = $this->task(['organizational_unit_id' => $this->unitB->id]);

        $this->actingAs($manager)->post("/tasks/{$mine->id}/dependencies", ['depends_on_task_id' => $hidden->id])->assertSessionHasErrors('depends_on_task_id');

        TaskDependency::query()->create(['task_id' => $mine->id, 'depends_on_task_id' => $hidden->id]);
        $this->actingAs($manager)->get("/tasks/{$mine->id}")->assertInertia(fn ($page) => $page
            ->where('dependencies.depends_on.0.restricted', true)
            ->where('dependencies.depends_on.0.title', null));
    }

    // ---- checklist and progress ------------------------------------------------------------------------------------

    public function test_the_checklist_drives_task_progress(): void
    {
        $admin = $this->admin();
        $task = $this->task();

        $this->actingAs($admin)->post("/tasks/{$task->id}/checklist", ['title' => 'Draft'])->assertRedirect();
        $this->actingAs($admin)->post("/tasks/{$task->id}/checklist", ['title' => 'Review'])->assertRedirect();
        $item = $task->checklistItems()->first();

        $this->actingAs($admin)->post("/tasks/{$task->id}/checklist/{$item->id}/toggle")->assertRedirect();
        $this->assertTrue($item->fresh()->is_done);

        $this->actingAs($admin)->get("/tasks/{$task->id}")->assertInertia(fn ($page) => $page->where('progress.percent', 50)->where('progress.total', 2));

        $this->actingAs($admin)->delete("/tasks/{$task->id}/checklist/{$item->id}")->assertRedirect();
        $this->assertSame(1, $task->checklistItems()->count());
    }

    public function test_a_checklist_item_of_another_task_cannot_be_reached_through_this_one(): void
    {
        $admin = $this->admin();
        $task = $this->task();
        $other = $this->task();
        $item = $other->checklistItems()->create(['title' => 'Elsewhere']);

        $this->actingAs($admin)->post("/tasks/{$task->id}/checklist/{$item->id}/toggle")->assertNotFound();
    }

    public function test_the_assignee_can_tick_items_but_not_add_them(): void
    {
        $assignee = $this->userWithPermissions(['tasks.view', 'tasks.change_status'], DataScope::Own);
        $task = $this->task(['assignee_user_id' => $assignee->id]);
        $item = $task->checklistItems()->create(['title' => 'Do it']);
        $this->flushAccess();

        $this->actingAs($assignee)->post("/tasks/{$task->id}/checklist/{$item->id}/toggle")->assertRedirect();
        $this->assertTrue($item->fresh()->is_done);
        $this->actingAs($assignee)->post("/tasks/{$task->id}/checklist", ['title' => 'More'])->assertForbidden();
    }

    public function test_progress_math(): void
    {
        $progress = app(TaskProgress::class);

        $this->assertSame(100, $progress->percent('completed', 0, 3));
        $this->assertNull($progress->percent('cancelled', 1, 2));
        $this->assertNull($progress->percent('todo', 0, 0));
        $this->assertSame(33, $progress->percent('in_progress', 1, 3));
    }

    // ---- deadlines ---------------------------------------------------------------------------------------------------

    public function test_overdue_and_due_soon_are_flagged_and_filterable(): void
    {
        $admin = $this->admin();
        $overdue = $this->task(['due_date' => now()->subDays(2)->toDateString()]);
        $soon = $this->task(['due_date' => now()->addDay()->toDateString()]);
        $later = $this->task(['due_date' => now()->addDays(30)->toDateString()]);
        $doneLate = $this->task(['due_date' => now()->subDays(5)->toDateString(), 'status' => 'completed']);

        $ids = fn (string $query) => collect($this->actingAs($admin)->get("/tasks{$query}")->inertiaProps('tasks.data'))->pluck('id')->sort()->values()->all();

        $this->assertSame([$overdue->id], $ids('?deadline=overdue'));
        $this->assertSame([$soon->id], $ids('?deadline=soon'));
        $this->assertSame(4, count($ids('')));

        $rows = collect($this->actingAs($admin)->get('/tasks')->inertiaProps('tasks.data'))->keyBy('id');
        $this->assertTrue($rows[$overdue->id]['overdue']);
        $this->assertFalse($rows[$doneLate->id]['overdue']);
        $this->assertTrue($rows[$soon->id]['due_soon']);
    }

    public function test_the_list_filters_by_project_status_and_assignee(): void
    {
        $admin = $this->admin();
        $project = $this->project();
        $inProject = $this->task(['project_id' => $project->id, 'status' => 'in_progress', 'assignee_user_id' => $admin->id]);
        $this->task();

        $ids = fn (string $query) => collect($this->actingAs($admin)->get("/tasks{$query}")->inertiaProps('tasks.data'))->pluck('id')->all();

        $this->assertSame([$inProject->id], $ids("?project={$project->id}"));
        $this->assertSame([$inProject->id], $ids('?status=in_progress'));
        $this->assertSame([$inProject->id], $ids('?mine=1'));
    }

    // ---- integration with Project Management ---------------------------------------------------------------------------

    public function test_completed_tasks_count_towards_project_progress(): void
    {
        $project = $this->project();
        $this->task(['project_id' => $project->id, 'status' => 'completed']);
        $this->task(['project_id' => $project->id, 'status' => 'todo']);
        $this->task(['project_id' => $project->id, 'status' => 'cancelled']);

        $progress = app(ProjectProgress::class)->for($project->fresh());

        $this->assertSame(50, $progress['percent']);
        $this->assertSame(1, $progress['tasks']['done']);
        $this->assertSame(2, $progress['tasks']['total']);

        $viaCounts = app(ProjectProgress::class)->for(Project::query()->withProgressCounts()->findOrFail($project->id));
        $this->assertSame(50, $viaCounts['percent']);
    }

    public function test_a_project_cannot_be_completed_while_tasks_are_open(): void
    {
        $admin = $this->userWithPermissions(['projects.view', 'projects.change_status'], DataScope::All);
        $project = $this->project();
        $task = $this->task(['project_id' => $project->id, 'status' => 'in_progress']);

        $this->actingAs($admin)->post("/projects/{$project->id}/status", ['status' => 'completed'])->assertSessionHasErrors('status');

        $task->update(['status' => 'completed']);
        $this->actingAs($admin)->post("/projects/{$project->id}/status", ['status' => 'completed'])->assertRedirect();
    }

    public function test_moving_a_project_to_another_unit_moves_its_tasks(): void
    {
        $admin = $this->userWithPermissions(['projects.view', 'projects.update'], DataScope::All);
        $project = $this->project();
        $task = $this->task(['project_id' => $project->id]);

        $this->actingAs($admin)->put("/projects/{$project->id}", [
            'name' => $project->name,
            'organizational_unit_id' => $this->unitB->id,
            'start_date' => '2026-11-01',
            'planned_end_date' => '2027-03-01',
            'priority' => 'medium',
            'reporting_frequency' => 'none',
        ])->assertRedirect();

        $this->assertSame($this->unitB->id, $task->fresh()->organizational_unit_id);
    }

    public function test_task_permissions_are_not_implied_without_a_role_for_project_members(): void
    {
        $member = $this->nobody();
        $project = $this->project();
        $project->members()->create(['user_id' => $member->id]);
        $this->flushAccess();

        $this->actingAs($member)->get('/dashboard')->assertInertia(fn ($page) => $page
            ->where('auth.permissions', fn ($permissions) => ! collect($permissions)->contains('tasks.view')));

        $member->assignRole($this->makeRole('Task Viewer', ['tasks.view'], DataScope::Own));
        $this->flushAccess();

        $this->actingAs($member)->get('/dashboard')->assertInertia(fn ($page) => $page
            ->where('auth.permissions', fn ($permissions) => collect($permissions)->contains('tasks.view')));
    }

    public function test_user_without_assign_permission_creates_self_task_in_own_unit_without_dropdowns(): void
    {
        $employee = $this->userWithPermissions(['tasks.view', 'tasks.create', 'tasks.update'], DataScope::Own);
        $this->inUnit($employee, $this->unitA);
        $other = $this->nobody();

        $this->actingAs($employee)->get('/tasks/create')
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->component('tasks/form')
                ->where('can.assign', false)
                ->where('units', [['id' => $this->unitA->id, 'name' => $this->unitA->name]])
                ->where('defaults.owner_user_id', $employee->id)
                ->where('defaults.assignee_user_id', $employee->id)
                ->where('defaults.organizational_unit_id', $this->unitA->id));

        // Assigning to another user or another unit is forbidden on create.
        $this->actingAs($employee)->post('/tasks', $this->payload(['assignee_user_id' => $other->id]))->assertForbidden();
        $this->actingAs($employee)->post('/tasks', $this->payload(['owner_user_id' => $other->id]))->assertForbidden();
        $this->actingAs($employee)->post('/tasks', $this->payload(['organizational_unit_id' => $this->unitB->id]))->assertForbidden();

        // Creating without unit/owner/assignee automatically uses the employee and their own unit.
        $this->actingAs($employee)->post('/tasks', $this->payload())->assertRedirect();

        $task = Task::query()->firstOrFail();
        $this->assertSame($this->unitA->id, $task->organizational_unit_id);
        $this->assertSame($employee->id, $task->owner_user_id);
        $this->assertSame($employee->id, $task->assignee_user_id);

        // Even as owner, editing still hides assign controls and blocks reassignment without tasks.assign.
        $this->actingAs($employee)->get("/tasks/{$task->id}/edit")
            ->assertOk()
            ->assertInertia(fn ($page) => $page->where('can.assign', false));

        $this->actingAs($employee)->put("/tasks/{$task->id}", $this->updatePayload(['assignee_user_id' => $other->id]))
            ->assertForbidden();
    }
}
