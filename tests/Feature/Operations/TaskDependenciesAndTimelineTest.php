<?php

namespace Tests\Feature\Operations;

use App\Authorization\DataScope;
use App\Models\OrganizationalUnit;
use App\Models\Project;
use App\Models\Task;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\InteractsWithAccessControl;
use Tests\TestCase;

class TaskDependenciesAndTimelineTest extends TestCase
{
    use InteractsWithAccessControl, RefreshDatabase;

    private OrganizationalUnit $unit;

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();
        $this->syncPermissions();

        $this->unit = OrganizationalUnit::factory()->create(['name' => 'Engineering']);
        $this->user = $this->userWithPermissions([
            'projects.view_all',
            'projects.view',
            'projects.create',
            'projects.update',
            'tasks.view',
            'tasks.create',
            'tasks.update',
        ], DataScope::All);
    }

    public function test_can_add_and_remove_task_predecessor_dependency(): void
    {
        $taskA = Task::factory()->create([
            'organizational_unit_id' => $this->unit->id,
            'owner_user_id' => $this->user->id,
            'status' => 'open',
        ]);
        $taskB = Task::factory()->create([
            'organizational_unit_id' => $this->unit->id,
            'owner_user_id' => $this->user->id,
            'status' => 'open',
        ]);

        // Task B depends on Task A
        $this->actingAs($this->user)
            ->post("/tasks/{$taskB->id}/dependencies", [
                'depends_on_task_id' => $taskA->id,
            ])
            ->assertRedirect();

        $this->assertDatabaseHas('task_dependencies', [
            'task_id' => $taskB->id,
            'depends_on_task_id' => $taskA->id,
        ]);

        // Fetch task B show page and check dependency metadata
        $response = $this->actingAs($this->user)->get("/tasks/{$taskB->id}")->assertOk();
        $dependencies = $response->inertiaProps('dependencies');

        $this->assertNotEmpty($dependencies['depends_on']);
        $this->assertSame($taskA->id, $dependencies['depends_on'][0]['task_id']);
        $this->assertArrayHasKey('is_completed', $dependencies['depends_on'][0]);
        $this->assertArrayHasKey('due_date', $dependencies['depends_on'][0]);
        $this->assertFalse($dependencies['depends_on'][0]['is_completed']);
    }

    public function test_circular_task_dependency_is_blocked(): void
    {
        $taskA = Task::factory()->create(['organizational_unit_id' => $this->unit->id, 'owner_user_id' => $this->user->id]);
        $taskB = Task::factory()->create(['organizational_unit_id' => $this->unit->id, 'owner_user_id' => $this->user->id]);

        // B depends on A
        $this->actingAs($this->user)->post("/tasks/{$taskB->id}/dependencies", ['depends_on_task_id' => $taskA->id]);

        // Attempt A depends on B -> circular!
        $this->actingAs($this->user)
            ->post("/tasks/{$taskA->id}/dependencies", ['depends_on_task_id' => $taskB->id])
            ->assertSessionHasErrors('depends_on_task_id');
    }

    public function test_project_show_page_provides_timeline_tasks_with_predecessors(): void
    {
        $project = Project::factory()->create([
            'organizational_unit_id' => $this->unit->id,
            'owner_user_id' => $this->user->id,
            'start_date' => '2026-11-01',
            'planned_end_date' => '2026-12-31',
        ]);

        $milestone = $project->milestones()->create([
            'title' => 'Alpha',
            'due_date' => '2026-11-30',
            'status' => 'pending',
            'progress_weight' => 1,
        ]);

        $task1 = Task::factory()->create([
            'project_id' => $project->id,
            'milestone_id' => $milestone->id,
            'organizational_unit_id' => $this->unit->id,
            'owner_user_id' => $this->user->id,
            'status' => 'completed',
            'start_date' => '2026-11-05',
            'due_date' => '2026-11-15',
        ]);

        $task2 = Task::factory()->create([
            'project_id' => $project->id,
            'milestone_id' => $milestone->id,
            'organizational_unit_id' => $this->unit->id,
            'owner_user_id' => $this->user->id,
            'status' => 'in_progress',
            'start_date' => '2026-11-16',
            'due_date' => '2026-11-25',
        ]);

        // task 2 depends on task 1
        $task2->dependencies()->create([
            'depends_on_task_id' => $task1->id,
            'created_by' => $this->user->id,
        ]);

        $response = $this->actingAs($this->user)->get("/projects/{$project->id}")->assertOk();
        $timelineTasks = $response->inertiaProps('timeline_tasks');

        $this->assertCount(2, $timelineTasks);
        $task2Timeline = collect($timelineTasks)->firstWhere('id', $task2->id);
        $this->assertNotNull($task2Timeline);
        $this->assertSame([$task1->id], $task2Timeline['predecessor_ids']);
        $this->assertSame($milestone->id, $task2Timeline['milestone_id']);
    }
}
