<?php

namespace Tests\Feature\Crm;

use App\Enums\LeadStatus;
use App\Models\Lead;
use App\Models\Status;
use App\Models\StatusTransition;
use App\Models\User;
use Database\Seeders\CrmSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\InteractsWithAccessControl;
use Tests\TestCase;

class LeadWorkflowIntegrationTest extends TestCase
{
    use InteractsWithAccessControl;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $this->seed(CrmSeeder::class);
    }

    private function adminUser(): User
    {
        return $this->userWithPermissions([
            'crm_leads.view',
            'crm_leads.create',
            'crm_leads.update',
            'crm_leads.manage',
            'crm_leads.manage_settings',
            'workflow.view',
            'workflow.manage',
        ]);
    }

    public function test_workflow_lead_page_is_accessible_and_lists_lead_statuses(): void
    {
        $user = $this->adminUser();

        $response = $this->actingAs($user)->get('/workflow/lead');
        $response->assertOk();
        $response->assertInertia(fn ($page) => $page
            ->component('workflow/index')
            ->where('type', 'lead')
            ->has('statuses')
        );
    }

    public function test_custom_status_created_in_workflow_appears_in_lead_change_status_options(): void
    {
        $user = $this->adminUser();

        // 1. Create a custom status "discovery" in the lead workflow
        $this->actingAs($user)->post('/workflow/lead/statuses', [
            'label' => 'Discovery Call',
            'key' => 'discovery',
            'color' => 'indigo',
        ])->assertRedirect();

        $this->assertDatabaseHas('statuses', [
            'type' => 'lead',
            'key' => 'discovery',
            'label' => 'Discovery Call',
        ]);

        // 2. Add an allowed transition from 'new' to 'discovery'
        $this->actingAs($user)->post('/workflow/lead/transitions', [
            'from_key' => 'new',
            'to_key' => 'discovery',
        ])->assertRedirect();

        $this->assertDatabaseHas('status_transitions', [
            'type' => 'lead',
            'from_key' => 'new',
            'to_key' => 'discovery',
        ]);

        // 3. Create a lead in 'new' status
        $lead = Lead::factory()->create([
            'owner_id' => $user->id,
            'status' => 'new',
        ]);

        // 4. View the lead page; 'discovery' must appear in next_statuses
        $response = $this->actingAs($user)->get("/crm/leads/{$lead->id}");
        $response->assertOk();
        $response->assertInertia(fn ($page) => $page
            ->where('lead.id', $lead->id)
            ->where('next_statuses', fn ($items) => collect($items)->pluck('key')->contains('discovery'))
        );

        // 5. Change status to 'discovery'
        $this->actingAs($user)->patch("/crm/leads/{$lead->id}/status", [
            'status' => 'discovery',
        ])->assertRedirect();

        $this->assertSame('discovery', (string) $lead->fresh()->status);
    }

    public function test_transitions_not_configured_in_workflow_are_rejected(): void
    {
        $user = $this->adminUser();

        // Create status "discovery" but DO NOT add a transition from 'unqualified' to 'discovery'
        Status::query()->create([
            'type' => 'lead',
            'key' => 'discovery',
            'label' => 'Discovery Call',
            'sort_order' => 10,
            'is_active' => true,
        ]);

        $lead = Lead::factory()->create([
            'owner_id' => $user->id,
            'status' => 'unqualified',
        ]);

        $this->actingAs($user)->patch("/crm/leads/{$lead->id}/status", [
            'status' => 'discovery',
        ])->assertSessionHasErrors(['status']);

        $this->assertSame(LeadStatus::Unqualified, $lead->fresh()->status);
    }

    public function test_bulk_status_update_works_with_custom_workflow_statuses(): void
    {
        $user = $this->adminUser();

        Status::query()->create([
            'type' => 'lead',
            'key' => 'in_review',
            'label' => 'In Review',
            'sort_order' => 10,
            'is_active' => true,
        ]);

        StatusTransition::query()->create([
            'type' => 'lead',
            'from_key' => 'new',
            'to_key' => 'in_review',
        ]);

        $lead1 = Lead::factory()->create(['owner_id' => $user->id, 'status' => 'new']);
        $lead2 = Lead::factory()->create(['owner_id' => $user->id, 'status' => 'new']);

        $this->actingAs($user)->post('/crm/leads/bulk-status', [
            'lead_ids' => [$lead1->id, $lead2->id],
            'status' => 'in_review',
        ])->assertRedirect();

        $this->assertSame('in_review', (string) $lead1->fresh()->status);
        $this->assertSame('in_review', (string) $lead2->fresh()->status);
    }

    public function test_leads_with_custom_workflow_status_are_included_in_assignment_queue_and_batch_assignment(): void
    {
        $user = $this->adminUser();

        // Custom non-terminal status
        Status::query()->create([
            'type' => 'lead',
            'key' => 'discovery',
            'label' => 'Discovery Call',
            'sort_order' => 10,
            'is_active' => true,
            'is_terminal' => false,
            'is_closed' => false,
        ]);

        $unassignedLead = Lead::factory()->create([
            'owner_id' => $user->id,
            'assigned_to_id' => null,
            'status' => 'discovery',
        ]);

        // 1. Assignment dashboard should include this lead in unassigned_count
        $response = $this->actingAs($user)->get('/crm/leads/assignment');
        $response->assertOk();
        $response->assertInertia(fn ($page) => $page
            ->where('stats.unassigned_count', fn ($count) => $count >= 1)
        );

        // 2. Run Queue Now (batch assign) should assign the lead
        $this->actingAs($user)->post('/crm/leads/assignment/run', [
            'strategy' => 'round_robin',
        ])->assertRedirect();

        $this->assertNotNull($unassignedLead->fresh()->assigned_to_id);
    }
}
