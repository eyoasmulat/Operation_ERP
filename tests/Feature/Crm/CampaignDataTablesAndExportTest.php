<?php

namespace Tests\Feature\Crm;

use App\Models\Campaign;
use App\Models\CampaignLead;
use App\Models\Lead;
use App\Models\User;
use Database\Seeders\CrmReferenceSeeder;
use Database\Seeders\LookupSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\CreatesCrmUsers;
use Tests\TestCase;

class CampaignDataTablesAndExportTest extends TestCase
{
    use CreatesCrmUsers;
    use RefreshDatabase;

    protected User $user;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(LookupSeeder::class);
        $this->seed(CrmReferenceSeeder::class);
        $this->user = $this->crmUser();
    }

    public function test_campaigns_datatable_endpoint_returns_json(): void
    {
        Campaign::factory()->count(3)->create();

        $response = $this->actingAs($this->user)->getJson(route('crm.campaigns.data'));

        $response->assertOk()
            ->assertJsonStructure(['data', 'recordsTotal', 'recordsFiltered', 'draw']);

        $this->assertCount(3, $response->json('data'));
    }

    public function test_campaigns_datatable_filtering_and_search(): void
    {
        $target = Campaign::factory()->create([
            'name' => 'Target Alpha Campaign',
            'status' => 'active',
            'type' => 'email',
        ]);
        Campaign::factory()->create([
            'name' => 'Other Beta Campaign',
            'status' => 'completed',
            'type' => 'event',
        ]);

        // Search test
        $response = $this->actingAs($this->user)->getJson(route('crm.campaigns.data', ['search' => ['value' => 'Alpha']]));
        $response->assertOk();
        $this->assertEquals(1, $response->json('recordsFiltered'));

        // Status filter test
        $response = $this->actingAs($this->user)->getJson(route('crm.campaigns.data', ['status' => 'active']));
        $response->assertOk();
        $this->assertEquals(1, $response->json('recordsFiltered'));
    }

    public function test_campaigns_export_csv_and_xlsx(): void
    {
        Campaign::factory()->count(2)->create();

        $csv = $this->actingAs($this->user)->get(route('crm.campaigns.export', ['format' => 'csv']));
        $csv->assertOk();
        $this->assertTrue(str_contains((string) $csv->headers->get('content-type'), 'text/csv'));

        $xlsx = $this->actingAs($this->user)->get(route('crm.campaigns.export', ['format' => 'xlsx']));
        $xlsx->assertOk();
        $this->assertTrue(str_contains((string) $xlsx->headers->get('content-type'), 'spreadsheetml'));
    }

    public function test_campaign_leads_datatable_and_export(): void
    {
        $campaign = Campaign::factory()->create();
        $lead = Lead::factory()->create();
        CampaignLead::query()->create([
            'campaign_id' => $campaign->id,
            'lead_id' => $lead->id,
            'touch_type' => 'first_touch',
            'member_status' => 'responded',
        ]);

        $response = $this->actingAs($this->user)->getJson(route('crm.campaigns.leads.data', $campaign));
        $response->assertOk()
            ->assertJsonStructure(['data', 'recordsTotal', 'recordsFiltered']);
        $this->assertCount(1, $response->json('data'));

        $export = $this->actingAs($this->user)->get(route('crm.campaigns.leads.export', $campaign));
        $export->assertOk();
        $this->assertTrue(str_contains((string) $export->headers->get('content-type'), 'text/csv'));
    }
}
