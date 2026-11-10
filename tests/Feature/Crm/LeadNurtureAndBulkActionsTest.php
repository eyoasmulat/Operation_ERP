<?php

namespace Tests\Feature\Crm;

use App\Enums\LeadStatus;
use App\Models\Lead;
use App\Models\LeadSource;
use App\Models\User;
use Database\Seeders\CrmReferenceSeeder;
use Database\Seeders\LookupSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\CreatesCrmUsers;
use Tests\TestCase;

class LeadNurtureAndBulkActionsTest extends TestCase
{
    use CreatesCrmUsers;
    use RefreshDatabase;

    private LeadSource $source;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
        $this->seed(LookupSeeder::class);
        $this->seed(CrmReferenceSeeder::class);

        $this->source = LeadSource::query()->firstOrCreate(['name' => 'Website'], ['is_active' => true]);
    }

    public function test_lead_can_be_disqualified_with_reason_and_moved_to_nurture(): void
    {
        $actor = $this->crmUser();

        $lead = Lead::factory()->create([
            'status' => LeadStatus::New,
            'source_id' => $this->source->id,
            'disqualification_reason' => null,
            'qualification_notes' => 'Initial inquiry',
        ]);

        $response = $this->actingAs($actor)->patch(route('crm.leads.status', $lead), [
            'status' => 'unqualified',
            'disqualification_reason' => 'Budget too low right now',
            'qualification_notes' => 'Client expressed interest but budget is below threshold. Check in next quarter.',
        ]);

        $response->assertRedirect();
        $response->assertSessionHas('success');

        $lead->refresh();
        $this->assertSame(LeadStatus::Unqualified, $lead->status);
        $this->assertSame('Budget too low right now', $lead->disqualification_reason);
        $this->assertStringContainsString('Initial inquiry', (string) $lead->qualification_notes);
        $this->assertStringContainsString('[Disqualified: Budget too low right now]:', (string) $lead->qualification_notes);
    }

    public function test_lead_can_be_reopened_from_nurture_queue(): void
    {
        $actor = $this->crmUser();

        $lead = Lead::factory()->create([
            'status' => LeadStatus::Unqualified,
            'disqualification_reason' => 'Timing / postponed',
            'qualification_notes' => 'Postponed until Q4',
        ]);

        $response = $this->actingAs($actor)->patch(route('crm.leads.status', $lead), [
            'status' => 'contacted',
        ]);

        $response->assertRedirect();
        $response->assertSessionHas('success');

        $lead->refresh();
        $this->assertSame(LeadStatus::Contacted, $lead->status);
        $this->assertStringContainsString('[Re-opened to contacted]:', (string) $lead->qualification_notes);
    }

    public function test_nurture_queue_page_renders_with_metrics_and_reasons(): void
    {
        $actor = $this->crmUser();

        Lead::factory()->count(3)->create([
            'status' => LeadStatus::Unqualified,
            'disqualification_reason' => 'Competitor chosen',
        ]);

        $response = $this->actingAs($actor)->get(route('crm.leads.nurture'));

        $response->assertOk();
        $response->assertInertia(fn ($page) => $page
            ->component('crm/leads/nurture')
            ->has('stats')
            ->has('disqualificationReasons')
            ->where('filters.status', 'unqualified')
        );
    }

    public function test_bulk_assign_reassigns_multiple_leads_and_logs_history(): void
    {
        $actor = $this->crmUser();
        $agent = User::factory()->create(['name' => 'Agent Alex']);

        $leads = Lead::factory()->count(3)->create([
            'status' => LeadStatus::New,
            'assigned_to_id' => null,
            'owner_id' => null,
        ]);

        $leadIds = $leads->pluck('id')->all();

        $response = $this->actingAs($actor)->postJson(route('crm.leads.bulk-assign'), [
            'lead_ids' => $leadIds,
            'new_assigned_to_id' => $agent->id,
            'new_owner_id' => $agent->id,
            'reason' => 'Mass assignment to agent Alex',
        ]);

        $response->assertOk();
        $response->assertJson([
            'success' => true,
            'reassigned_count' => 3,
            'skipped_count' => 0,
        ]);

        foreach ($leads as $l) {
            $l->refresh();
            $this->assertSame($agent->id, $l->assigned_to_id);
            $this->assertSame($agent->id, $l->owner_id);

            $this->assertDatabaseHas('lead_assignment_histories', [
                'lead_id' => $l->id,
                'new_assigned_to_id' => $agent->id,
                'assignment_strategy' => 'bulk_reassign',
                'reason' => 'Mass assignment to agent Alex',
            ]);
        }
    }

    public function test_bulk_status_transitions_leads_and_respects_valid_workflow_rules(): void
    {
        $actor = $this->crmUser();

        // Leads that can transition to contacted
        $leadsToContact = Lead::factory()->count(2)->create([
            'status' => LeadStatus::New,
        ]);

        // A lead that is already converted (cannot be bulk changed)
        $convertedLead = Lead::factory()->create([
            'status' => LeadStatus::Converted,
            'converted_at' => now(),
        ]);

        $allIds = [...$leadsToContact->pluck('id')->all(), $convertedLead->id];

        $response = $this->actingAs($actor)->postJson(route('crm.leads.bulk-status'), [
            'lead_ids' => $allIds,
            'status' => 'contacted',
            'reason' => 'Followed up during cold calling session',
        ]);

        $response->assertOk();
        $response->assertJson([
            'success' => true,
            'updated_count' => 2,
            'skipped_count' => 1, // Converted lead skipped
        ]);

        foreach ($leadsToContact as $l) {
            $l->refresh();
            $this->assertSame(LeadStatus::Contacted, $l->status);
        }

        $convertedLead->refresh();
        $this->assertSame(LeadStatus::Converted, $convertedLead->status);
    }

    public function test_bulk_disqualification_sets_reason_on_selected_leads(): void
    {
        $actor = $this->crmUser();

        $leads = Lead::factory()->count(3)->create([
            'status' => LeadStatus::New,
        ]);

        $response = $this->actingAs($actor)->postJson(route('crm.leads.bulk-status'), [
            'lead_ids' => $leads->pluck('id')->all(),
            'status' => 'unqualified',
            'disqualification_reason' => 'Not a fit for product / outside target',
            'reason' => 'Mass disqualification of non-target companies',
        ]);

        $response->assertOk();
        $response->assertJson([
            'success' => true,
            'updated_count' => 3,
            'skipped_count' => 0,
        ]);

        foreach ($leads as $l) {
            $l->refresh();
            $this->assertSame(LeadStatus::Unqualified, $l->status);
            $this->assertSame('Not a fit for product / outside target', $l->disqualification_reason);
            $this->assertStringContainsString('Mass disqualification of non-target companies', (string) $l->qualification_notes);
        }
    }
}
