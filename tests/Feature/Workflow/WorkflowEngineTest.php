<?php

namespace Tests\Feature\Workflow;

use App\Authorization\DataScope;
use App\Models\OrganizationalUnit;
use App\Models\StatusTransition;
use App\Models\Task;
use App\Models\User;
use App\Models\Workflow;
use App\Models\WorkflowEscalation;
use App\Services\Workflow\WorkflowEngine;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\Concerns\InteractsWithAccessControl;
use Tests\TestCase;

/** Dynamic workflow engine: definitions, safe conditions, escalations. */
class WorkflowEngineTest extends TestCase
{
    use InteractsWithAccessControl, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->syncPermissions();
    }

    private function admin(): User
    {
        return $this->userWithPermissions(['workflow.view', 'workflow.manage'], DataScope::All);
    }

    public function test_workflow_definition_can_be_updated_and_is_versioned(): void
    {
        $admin = $this->admin();
        $before = Workflow::query()->where('entity_type', 'task')->value('version') ?? 1;

        $this->actingAs($admin)->put('/workflow/task/definition', [
            'name' => 'Task review engine',
            'description' => 'Configurable task review',
            'trigger' => 'status_change',
            'is_active' => true,
            'effective_from' => '2026-01-01',
            'effective_to' => null,
        ])->assertRedirect();

        $this->assertDatabaseHas('workflows', [
            'entity_type' => 'task',
            'name' => 'Task review engine',
            'is_active' => 1,
        ]);
        $this->assertSame($before + 1, (int) Workflow::query()->where('entity_type', 'task')->value('version'));
    }

    public function test_document_and_ticket_workflows_are_adminable(): void
    {
        $admin = $this->admin();

        $this->actingAs($admin)->get('/workflow/document')->assertOk();
        $this->actingAs($admin)->get('/workflow/ticket')->assertOk();
        $this->actingAs($admin)->get('/workflow/meeting')->assertOk();
        $this->actingAs($admin)->get('/workflow/weekly_plan')->assertOk();
    }

    public function test_transition_conditions_block_status_changes_when_unmet(): void
    {
        $unit = OrganizationalUnit::factory()->create();
        $assignee = User::factory()->create();
        $actor = $this->userWithPermissions(['tasks.view', 'tasks.change_status'], DataScope::All);

        $task = Task::factory()->create([
            'organizational_unit_id' => $unit->id,
            'status' => 'todo',
            'assignee_user_id' => null,
            'owner_user_id' => $actor->id,
        ]);

        StatusTransition::query()->updateOrCreate(
            ['type' => 'task', 'from_key' => 'todo', 'to_key' => 'in_progress'],
            [
                'required_fields' => null,
                'required_permission' => null,
                'conditions' => [['field' => 'assignee_user_id', 'op' => 'filled']],
                'notify_targets' => null,
                'escalate_after_hours' => null,
                'escalate_targets' => null,
                'actions' => null,
            ],
        );

        $this->actingAs($actor)->post("/tasks/{$task->id}/status", ['status' => 'in_progress'])->assertSessionHasErrors('status');
        $this->assertSame('todo', $task->fresh()->status);

        $task->update(['assignee_user_id' => $assignee->id]);

        $this->actingAs($actor)->post("/tasks/{$task->id}/status", ['status' => 'in_progress'])->assertRedirect();
        $this->assertSame('in_progress', $task->fresh()->status);
    }

    public function test_arbitrary_condition_operators_are_refused(): void
    {
        $admin = $this->admin();

        $this->actingAs($admin)->post('/workflow/task/transitions', [
            'from_key' => 'todo',
            'to_key' => 'blocked',
            'conditions' => [['field' => 'priority', 'op' => 'eval', 'value' => '1']],
        ])->assertSessionHasErrors('conditions');
    }

    public function test_escalation_is_scheduled_and_processed(): void
    {
        $admin = $this->admin();
        $unit = OrganizationalUnit::factory()->create();
        $reviewer = User::factory()->create();
        $actor = $this->userWithPermissions(['tasks.view', 'tasks.change_status', 'tasks.review'], DataScope::All);

        $this->actingAs($admin)->post('/workflow/task/transitions', [
            'from_key' => 'in_progress',
            'to_key' => 'in_review',
            'required_fields' => ['reviewer_user_id'],
            'notify_targets' => ['reviewer'],
            'escalate_after_hours' => 2,
            'escalate_targets' => ['reviewer'],
        ])->assertRedirect();

        $task = Task::factory()->create([
            'organizational_unit_id' => $unit->id,
            'status' => 'in_progress',
            'assignee_user_id' => $actor->id,
            'owner_user_id' => $actor->id,
            'reviewer_user_id' => $reviewer->id,
        ]);

        $this->actingAs($actor)->post("/tasks/{$task->id}/status", ['status' => 'in_review'])->assertRedirect();

        $escalation = WorkflowEscalation::query()->where(['entity_type' => 'task', 'entity_id' => $task->id])->first();
        $this->assertNotNull($escalation);
        $this->assertNull($escalation->notified_at);

        Carbon::setTestNow($escalation->due_at->copy()->addMinute());
        $result = app(WorkflowEngine::class)->processDueEscalations();
        $this->assertSame(1, $result['notified']);
        $this->assertNotNull($escalation->fresh()->notified_at);
        Carbon::setTestNow();
    }
}
