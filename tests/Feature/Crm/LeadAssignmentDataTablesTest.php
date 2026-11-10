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

        $this->assertNull($response->json('error'));
        $this->assertGreaterThan(0, $response->json('recordsTotal'));
        $this->assertNotEmpty($response->json('data'));

        $firstRow = $response->json('data.0');
        $this->assertIsArray($firstRow);
        $this->assertStringContainsString('</span></div>', $firstRow['capacity_limit']);
        $this->assertStringContainsString('data-action="toggle-available"', $firstRow['actions']);
        $this->assertStringContainsString('data-action="edit-cap"', $firstRow['actions']);
    }

    public function test_assignment_agents_datatable_handles_search_sort_and_filters(): void
    {
        $response = $this->actingAs($this->user)->getJson(route('crm.leads.assignment.agents.data', [
            'columns' => [
                0 => ['data' => 'agent', 'searchable' => 'true', 'orderable' => 'true'],
                1 => ['data' => 'status', 'searchable' => 'false', 'orderable' => 'false'],
                2 => ['data' => 'active_leads', 'searchable' => 'false', 'orderable' => 'true'],
            ],
            'order' => [
                0 => ['column' => '0', 'dir' => 'asc'],
            ],
            'search' => ['value' => $this->user->name],
            'status' => 'available',
        ]));

        $response->assertOk();
        $this->assertNull($response->json('error'));
        $this->assertNotEmpty($response->json('data'));

        // Test sorting by active_leads
        $sortActive = $this->actingAs($this->user)->getJson(route('crm.leads.assignment.agents.data', [
            'columns' => [
                0 => ['data' => 'agent', 'searchable' => 'true', 'orderable' => 'true'],
                1 => ['data' => 'status', 'searchable' => 'false', 'orderable' => 'false'],
                2 => ['data' => 'active_leads', 'searchable' => 'false', 'orderable' => 'true'],
            ],
            'order' => [
                0 => ['column' => '2', 'dir' => 'desc'],
            ],
            'status' => 'at_capacity',
        ]));
        $sortActive->assertOk();
        $this->assertNull($sortActive->json('error'));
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

        $lead = Lead::factory()->create([
            'assigned_to_id' => null,
            'status' => 'new',
            'source_id' => $source->id,
            'first_name' => 'UnassignedAlpha',
            'company_name' => 'AlphaCorp',
        ]);

        $response = $this->actingAs($this->user)->getJson(route('crm.leads.assignment.unassigned.data', [
            'columns' => [
                0 => ['data' => 'lead', 'searchable' => 'true', 'orderable' => 'true'],
                1 => ['data' => 'company', 'searchable' => 'true', 'orderable' => 'true'],
                2 => ['data' => 'source', 'searchable' => 'true', 'orderable' => 'false'],
                3 => ['data' => 'created', 'searchable' => 'false', 'orderable' => 'true'],
            ],
            'order' => [
                0 => ['column' => '0', 'dir' => 'asc'],
            ],
            'search' => ['value' => 'UnassignedAlpha'],
        ]));

        $response->assertOk()
            ->assertJsonStructure(['data', 'recordsTotal', 'recordsFiltered', 'draw']);

        $this->assertNull($response->json('error'));
        $this->assertGreaterThan(0, $response->json('recordsTotal'));
        $this->assertNotEmpty($response->json('data'));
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

        $response = $this->actingAs($this->user)->getJson(route('crm.leads.assignment.history.data', [
            'columns' => [
                0 => ['data' => 'lead', 'searchable' => 'true', 'orderable' => 'false'],
                1 => ['data' => 'assigned_to', 'searchable' => 'true', 'orderable' => 'false'],
                2 => ['data' => 'strategy', 'searchable' => 'false', 'orderable' => 'true'],
                3 => ['data' => 'assigned_by', 'searchable' => 'true', 'orderable' => 'false'],
                4 => ['data' => 'when', 'searchable' => 'false', 'orderable' => 'true'],
            ],
            'order' => [
                0 => ['column' => '2', 'dir' => 'desc'],
            ],
            'strategy' => 'round_robin',
        ]));

        $response->assertOk()
            ->assertJsonStructure(['data', 'recordsTotal', 'recordsFiltered', 'draw']);

        $this->assertNull($response->json('error'));
        $this->assertGreaterThan(0, $response->json('recordsTotal'));
        $this->assertNotEmpty($response->json('data'));
        $this->assertSame($this->user->name, $response->json('data.0.assigned_by'));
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

    public function test_updating_lead_without_assigned_to_id_preserves_assignment_and_does_not_unassign(): void
    {
        $lead = Lead::factory()->create([
            'owner_id' => $this->user->id,
            'assigned_to_id' => $this->user->id,
            'status' => 'new',
            'first_name' => 'Original',
            'last_name' => 'Name',
        ]);

        $initialHistoryCount = LeadAssignmentHistory::query()->where('lead_id', $lead->id)->count();

        $response = $this->actingAs($this->user)->put(route('crm.leads.update', $lead), [
            'first_name' => 'Updated',
            'last_name' => 'Name',
            'status' => 'new',
            'owner_id' => $this->user->id,
        ]);

        $response->assertRedirect(route('crm.leads.show', $lead));

        $lead->refresh();
        $this->assertSame('Updated', $lead->first_name);
        $this->assertSame($this->user->id, $lead->assigned_to_id);
        $this->assertSame($initialHistoryCount, LeadAssignmentHistory::query()->where('lead_id', $lead->id)->count());
    }
}
