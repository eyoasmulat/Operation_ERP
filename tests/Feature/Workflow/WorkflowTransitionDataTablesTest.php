<?php

namespace Tests\Feature\Workflow;

use App\Authorization\DataScope;
use App\Models\StatusTransition;
use App\Models\User;
use Database\Seeders\LookupSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\CreatesCrmUsers;
use Tests\TestCase;

class WorkflowTransitionDataTablesTest extends TestCase
{
    use CreatesCrmUsers;
    use RefreshDatabase;

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(LookupSeeder::class);
        $this->syncPermissions();

        $this->user = $this->userWithPermissions([
            'workflow.view',
            'workflow.manage',
        ], DataScope::All);
    }

    public function test_workflow_transitions_datatable_endpoint_returns_json(): void
    {
        StatusTransition::query()->updateOrCreate(
            ['type' => 'task', 'from_key' => 'todo', 'to_key' => 'in_progress'],
            [
                'required_fields' => ['estimated_hours'],
                'required_permission' => null,
                'conditions' => [],
                'notify_targets' => [],
                'escalate_after_hours' => null,
                'escalate_targets' => [],
                'actions' => [],
            ]
        );

        $response = $this->actingAs($this->user)->getJson(route('workflow.transitions.data', ['type' => 'task']));

        $response->assertOk()
            ->assertJsonStructure(['data', 'recordsTotal', 'recordsFiltered', 'draw']);

        $this->assertGreaterThan(0, $response->json('recordsTotal'));
    }

    public function test_workflow_transitions_export_returns_streamed_csv(): void
    {
        StatusTransition::query()->updateOrCreate(
            ['type' => 'task', 'from_key' => 'todo', 'to_key' => 'in_progress'],
            ['required_fields' => []]
        );

        $response = $this->actingAs($this->user)->get(route('workflow.transitions.export', [
            'type' => 'task',
            'format' => 'csv',
        ]));

        $response->assertOk();
        $this->assertTrue(
            str_contains((string) $response->headers->get('content-type'), 'text/csv') ||
            str_contains((string) $response->headers->get('content-disposition'), '.csv')
        );
    }
}
