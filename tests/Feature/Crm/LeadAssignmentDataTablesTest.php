<?php

namespace Tests\Feature\Crm;

use App\Authorization\DataScope;
use App\Models\Lead;
use App\Models\LeadAssignmentHistory;
use App\Models\LeadSource;
use App\Models\Permission;
use App\Models\User;
use Database\Seeders\CrmReferenceSeeder;
use Database\Seeders\LookupSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\CreatesCrmUsers;
use Tests\TestCase;

class LeadAssignmentDataTablesTest extends TestCase
{
    use CreatesCrmUsers;
    use RefreshDatabase;

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(LookupSeeder::class);
        $this->seed(CrmReferenceSeeder::class);
        $this->syncPermissions();

        $names = Permission::query()->pluck('name')
            ->filter(fn (string $name) => str_starts_with($name, 'crm_'))
            ->values()
            ->all();

        $this->user = $this->userWithPermissions($names, DataScope::All);
    }

    public function test_assignment_agents_datatable_endpoint_returns_json(): void
    {
        $response = $this->actingAs($this->user)->getJson(route('crm.leads.assignment.agents.data'));

        $response->assertOk()
            ->assertJsonStructure(['data', 'recordsTotal', 'recordsFiltered', 'draw']);

        $this->assertGreaterThan(0, $response->json('recordsTotal'));
    }

    public function test_assignment_agents_export_returns_streamed_csv(): void
    {
        $response = $this->actingAs($this->user)->get(route('crm.leads.assignment.agents.export', ['format' => 'csv']));

        $response->assertOk();
        $this->assertTrue(
            str_contains((string) $response->headers->get('content-type'), 'text/csv') ||
            str_contains((string) $response->headers->get('content-disposition'), '.csv')
        );
    }

    public function test_assignment_unassigned_leads_datatable_endpoint_returns_json(): void
    {
        $source = LeadSource::first() ?? LeadSource::query()->create(['name' => 'Web', 'code' => 'web']);

        Lead::factory()->create([
            'assigned_to_id' => null,
            'status' => 'new',
            'source_id' => $source->id,
        ]);

        $response = $this->actingAs($this->user)->getJson(route('crm.leads.assignment.unassigned.data'));

        $response->assertOk()
            ->assertJsonStructure(['data', 'recordsTotal', 'recordsFiltered', 'draw']);

        $this->assertGreaterThan(0, $response->json('recordsTotal'));
    }

    public function test_assignment_unassigned_leads_export_returns_streamed_csv(): void
    {
        $response = $this->actingAs($this->user)->get(route('crm.leads.assignment.unassigned.export', ['format' => 'csv']));

        $response->assertOk();
        $this->assertTrue(
            str_contains((string) $response->headers->get('content-type'), 'text/csv') ||
            str_contains((string) $response->headers->get('content-disposition'), '.csv')
        );
    }

    public function test_assignment_history_datatable_endpoint_returns_json(): void
    {
        $lead = Lead::factory()->create();

        LeadAssignmentHistory::query()->create([
            'lead_id' => $lead->id,
            'previous_assigned_to_id' => null,
            'new_assigned_to_id' => $this->user->id,
            'assigned_by_user_id' => $this->user->id,
            'assignment_strategy' => 'round_robin',
            'reason' => 'Test dispatch',
            'assigned_at' => now(),
        ]);

        $response = $this->actingAs($this->user)->getJson(route('crm.leads.assignment.history.data'));

        $response->assertOk()
            ->assertJsonStructure(['data', 'recordsTotal', 'recordsFiltered', 'draw']);

        $this->assertGreaterThan(0, $response->json('recordsTotal'));
    }

    public function test_assignment_history_export_returns_streamed_csv(): void
    {
        $response = $this->actingAs($this->user)->get(route('crm.leads.assignment.history.export', ['format' => 'csv']));

        $response->assertOk();
        $this->assertTrue(
            str_contains((string) $response->headers->get('content-type'), 'text/csv') ||
            str_contains((string) $response->headers->get('content-disposition'), '.csv')
        );
    }
}
