<?php

namespace Tests\Feature\Tasks;

use App\Authorization\DataScope;
use App\Models\OrganizationalUnit;
use App\Models\Project;
use App\Models\Task;
use App\Models\TaskChecklistItem;
use App\Models\User;
use App\Services\Tasks\TaskService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Concerns\InteractsWithAccessControl;
use Tests\TestCase;

class RecurringTasksTest extends TestCase
{
    use InteractsWithAccessControl, RefreshDatabase;

    private const ALL = ['projects.view', 'tasks.view', 'tasks.create', 'tasks.update', 'tasks.assign', 'tasks.change_status'];

    private OrganizationalUnit $unit;

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();

        $this->syncPermissions();
        $this->unit = OrganizationalUnit::factory()->create();
        $this->user = $this->userWithPermissions(self::ALL, DataScope::All);
    }

    public function test_can_create_recurring_task_via_endpoint(): void
    {
        $project = Project::factory()->create([
            'organizational_unit_id' => $this->unit->id,
            'status' => 'active',
        ]);

        $response = $this->actingAs($this->user)->post(route('tasks.store'), [
            'project_id' => $project->id,
            'title' => 'Weekly System Audit',
            'description' => 'Regular weekly maintenance and checks',
            'priority' => 'medium',
            'start_date' => '2026-11-10',
            'due_date' => '2026-11-10',
            'expected_output' => 'Completed audit report',
            'is_recurring' => true,
            'recurrence_pattern' => 'weekly',
            'recurrence_interval' => 1,
            'recurrence_ends_at' => '2026-12-31',
        ]);

        $task = Task::query()->where('title', 'Weekly System Audit')->first();

        $this->assertNotNull($task);
        $response->assertRedirect(route('tasks.show', $task));

        $this->assertTrue($task->is_recurring);
        $this->assertSame('weekly', $task->recurrence_pattern);
        $this->assertSame(1, $task->recurrence_interval);
        $this->assertSame('2026-11-17', $task->next_recurrence_date?->toDateString());
        $this->assertSame('2026-12-31', $task->recurrence_ends_at?->toDateString());
    }

    public function test_generate_recurring_instances_creates_new_instance_and_advances_date(): void
    {
        $project = Project::factory()->create([
            'organizational_unit_id' => $this->unit->id,
            'status' => 'active',
        ]);

        $taskService = app(TaskService::class);

        $parent = Task::factory()->create([
            'project_id' => $project->id,
            'organizational_unit_id' => $this->unit->id,
            'owner_user_id' => $this->user->id,
            'assignee_user_id' => $this->user->id,
            'title' => 'Monthly Accounting Review',
            'expected_output' => 'Financial summary',
            'start_date' => '2026-11-01',
            'due_date' => '2026-11-05',
            'is_recurring' => true,
            'recurrence_pattern' => 'monthly',
            'recurrence_interval' => 1,
            'next_recurrence_date' => '2026-11-05',
        ]);

        TaskChecklistItem::query()->create([
            'task_id' => $parent->id,
            'title' => 'Reconcile bank accounts',
            'sort_order' => 1,
        ]);

        // Generate as of 2026-11-05
        $spawned = $taskService->generateRecurringInstances(Carbon::parse('2026-11-05'));

        $this->assertCount(1, $spawned);
        $instance = $spawned->first();

        $this->assertSame('Monthly Accounting Review', $instance->title);
        $this->assertSame($parent->id, $instance->recurrence_parent_id);
        $this->assertFalse($instance->is_recurring);
        $this->assertSame('2026-11-05', $instance->due_date?->toDateString());
        $this->assertSame('2026-11-01', $instance->start_date?->toDateString());

        // Checklist items should be copied
        $this->assertDatabaseHas('task_checklist_items', [
            'task_id' => $instance->id,
            'title' => 'Reconcile bank accounts',
            'is_done' => false,
        ]);

        // Parent should have its next date advanced by 1 month
        $parent->refresh();
        $this->assertSame('2026-12-05', $parent->next_recurrence_date?->toDateString());
        $this->assertNotNull($parent->last_recurrence_at);

        // Calling again for the same date should be idempotent and spawn 0
        $secondRun = $taskService->generateRecurringInstances(Carbon::parse('2026-11-05'));
        $this->assertCount(0, $secondRun);
    }

    public function test_recurrence_stops_when_exceeding_recurrence_ends_at(): void
    {
        $taskService = app(TaskService::class);

        $parent = Task::factory()->create([
            'organizational_unit_id' => $this->unit->id,
            'owner_user_id' => $this->user->id,
            'title' => 'Sprint Retrospective',
            'expected_output' => 'Sprint actions',
            'due_date' => '2026-11-10',
            'is_recurring' => true,
            'recurrence_pattern' => 'weekly',
            'recurrence_interval' => 1,
            'recurrence_ends_at' => '2026-11-15',
            'next_recurrence_date' => '2026-11-10',
        ]);

        $spawned = $taskService->generateRecurringInstances(Carbon::parse('2026-11-10'));
        $this->assertCount(1, $spawned);

        $parent->refresh();
        // Since next weekly date is 2026-11-17 which is after 2026-11-15, next_recurrence_date is null
        $this->assertNull($parent->next_recurrence_date);

        // Subsequent execution spawns nothing
        $nextRun = $taskService->generateRecurringInstances(Carbon::parse('2026-11-17'));
        $this->assertCount(0, $nextRun);
    }

    public function test_artisan_command_generates_recurring_tasks(): void
    {
        Task::factory()->create([
            'organizational_unit_id' => $this->unit->id,
            'owner_user_id' => $this->user->id,
            'title' => 'Daily Standup Sync',
            'expected_output' => 'Notes',
            'due_date' => '2026-11-10',
            'is_recurring' => true,
            'recurrence_pattern' => 'daily',
            'recurrence_interval' => 1,
            'next_recurrence_date' => '2026-11-10',
        ]);

        $this->artisan('tasks:generate-recurring', ['--date' => '2026-11-10'])
            ->expectsOutputToContain('Generated 1 recurring task instance(s).')
            ->assertSuccessful();
    }

    public function test_recurring_task_show_page_receives_recurrence_payload(): void
    {
        $parent = Task::factory()->create([
            'organizational_unit_id' => $this->unit->id,
            'owner_user_id' => $this->user->id,
            'title' => 'Weekly Team Sync',
            'expected_output' => 'Action items',
            'due_date' => '2026-11-10',
            'is_recurring' => true,
            'recurrence_pattern' => 'weekly',
            'recurrence_interval' => 1,
            'next_recurrence_date' => '2026-11-17',
        ]);

        $child = Task::factory()->create([
            'organizational_unit_id' => $this->unit->id,
            'owner_user_id' => $this->user->id,
            'title' => 'Weekly Team Sync - Nov 10',
            'due_date' => '2026-11-10',
            'recurrence_parent_id' => $parent->id,
        ]);

        $response = $this->actingAs($this->user)->get(route('tasks.show', $parent));

        $response->assertOk();
        $response->assertInertia(fn (Assert $page) => $page
            ->component('tasks/show')
            ->where('task.is_recurring', true)
            ->where('task.recurrence_pattern', 'weekly')
            ->where('task.next_recurrence_date', '2026-11-17')
            ->has('task.recurring_instances', 1)
            ->where('task.recurring_instances.0.id', $child->id)
        );
    }
}
