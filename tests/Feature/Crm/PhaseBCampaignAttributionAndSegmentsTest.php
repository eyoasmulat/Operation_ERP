<?php

namespace Tests\Feature\Crm;

use App\Authorization\DataScope;
use App\Enums\LeadStatus;
use App\Models\Campaign;
use App\Models\CrmSegment;
use App\Models\Lead;
use App\Models\LeadSource;
use App\Models\Opportunity;
use App\Models\PipelineStage;
use App\Models\User;
use App\Services\Crm\CampaignAttributionService;
use App\Services\Crm\LeadConversionService;
use App\Services\Crm\LeadIntakeService;
use App\Services\Crm\SegmentEvaluationService;
use Database\Seeders\CrmReferenceSeeder;
use Database\Seeders\LookupSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Tests\Concerns\CreatesCrmUsers;
use Tests\TestCase;

class PhaseBCampaignAttributionAndSegmentsTest extends TestCase
{
    use CreatesCrmUsers;
    use RefreshDatabase;

    private LeadSource $source;

    private PipelineStage $stage;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
        $this->seed(LookupSeeder::class);
        $this->seed(CrmReferenceSeeder::class);

        $this->source = LeadSource::query()->firstOrCreate(['name' => 'Website'], ['is_active' => true]);
        $this->stage = PipelineStage::query()->where('slug', 'qualification')->firstOrFail();
    }

    public function test_first_touch_campaign_is_immutable_last_touch_updates_and_touch_history_is_append_only(): void
    {
        $actor = $this->crmUser();
        $lead = Lead::factory()->create([
            'source_id' => $this->source->id,
            'owner_id' => $actor->id,
            'first_touch_campaign_id' => null,
            'last_touch_campaign_id' => null,
        ]);

        $campaignA = Campaign::factory()->create(['name' => 'Campaign A', 'owner_id' => $actor->id]);
        $campaignB = Campaign::factory()->create(['name' => 'Campaign B', 'owner_id' => $actor->id]);

        $attribution = app(CampaignAttributionService::class);

        // Touch 1: Campaign A
        $touch1 = $attribution->recordTouch($lead, $campaignA, [
            'touch_channel' => 'Email',
            'utm_source' => 'newsletter',
            'utm_medium' => 'email',
        ], $actor);

        $lead->refresh();
        $this->assertSame($campaignA->id, $lead->first_touch_campaign_id);
        $this->assertSame($campaignA->id, $lead->last_touch_campaign_id);
        $this->assertSame('first_touch', $touch1->touch_role);
        $this->assertDatabaseCount('campaign_attribution_touches', 1);

        // Touch 2: Campaign B (First touch MUST remain Campaign A, last touch becomes Campaign B)
        $touch2 = $attribution->recordTouch($lead, $campaignB, [
            'touch_channel' => 'Search',
            'utm_source' => 'google',
            'utm_medium' => 'cpc',
        ], $actor);

        $lead->refresh();
        $this->assertSame($campaignA->id, $lead->first_touch_campaign_id, 'First-touch campaign must remain immutable once recorded.');
        $this->assertSame($campaignB->id, $lead->last_touch_campaign_id, 'Last-touch campaign must update to the latest touching campaign.');
        $this->assertSame('last_touch', $touch2->touch_role);

        // Assert append-only touch history has 2 distinct touches
        $this->assertDatabaseCount('campaign_attribution_touches', 2);
        $this->assertDatabaseHas('campaign_attribution_touches', [
            'lead_id' => $lead->id,
            'campaign_id' => $campaignA->id,
            'touch_role' => 'first_touch',
        ]);
        $this->assertDatabaseHas('campaign_attribution_touches', [
            'lead_id' => $lead->id,
            'campaign_id' => $campaignB->id,
            'touch_role' => 'last_touch',
        ]);

        // Assert campaign_leads pivot rows exist
        $this->assertDatabaseHas('campaign_leads', [
            'lead_id' => $lead->id,
            'campaign_id' => $campaignA->id,
        ]);
        $this->assertDatabaseHas('campaign_leads', [
            'lead_id' => $lead->id,
            'campaign_id' => $campaignB->id,
        ]);
    }

    public function test_lead_intake_service_records_campaign_touch_when_campaign_id_supplied(): void
    {
        $actor = $this->crmUser();
        $campaign = Campaign::factory()->create(['owner_id' => $actor->id]);

        $intake = app(LeadIntakeService::class);
        $lead = $intake->create([
            'source_id' => $this->source->id,
            'first_name' => 'Sarah',
            'last_name' => 'Connor',
            'email' => 'sarah@skynet-defense.com',
            'phone' => '555-1234',
            'company_name' => 'Cyberdyne Systems',
            'owner_id' => $actor->id,
            'campaign_id' => $campaign->id,
            'utm_source' => 'linkedin',
            'utm_medium' => 'sponsored',
        ], $actor);

        $lead->refresh();
        $this->assertSame($campaign->id, $lead->first_touch_campaign_id);
        $this->assertSame($campaign->id, $lead->last_touch_campaign_id);

        $this->assertDatabaseHas('campaign_attribution_touches', [
            'lead_id' => $lead->id,
            'campaign_id' => $campaign->id,
            'touch_role' => 'first_touch',
            'utm_source' => 'linkedin',
        ]);

        $this->assertDatabaseHas('campaign_leads', [
            'lead_id' => $lead->id,
            'campaign_id' => $campaign->id,
            'member_status' => 'responded',
        ]);
    }

    public function test_lead_conversion_propagates_conversion_campaign_to_opportunity(): void
    {
        $actor = $this->crmUser();
        $campaign1 = Campaign::factory()->create(['owner_id' => $actor->id]);
        $campaign2 = Campaign::factory()->create(['owner_id' => $actor->id]);

        $lead = Lead::factory()->create([
            'source_id' => $this->source->id,
            'owner_id' => $actor->id,
            'first_name' => 'Miles',
            'last_name' => 'Dyson',
            'email' => 'miles@cyberdyne.com',
            'company_name' => 'Cyberdyne Research',
            'status' => LeadStatus::Qualified,
            'first_touch_campaign_id' => $campaign1->id,
            'last_touch_campaign_id' => $campaign2->id,
        ]);

        // Record touches so campaign_leads exist
        $attribution = app(CampaignAttributionService::class);
        $attribution->recordTouch($lead, $campaign1, [], $actor);
        $attribution->recordTouch($lead, $campaign2, [], $actor);

        // Convert lead with opportunity creation
        $converter = app(LeadConversionService::class);
        $result = $converter->convert($lead, [
            'target_type' => 'organization',
            'confirm_create_organization' => true,
            'create_customer' => true,
            'create_opportunity' => true,
            'opportunity_name' => 'Cyberdyne Enterprise Deal',
            'opportunity_amount' => 75000,
            'opportunity_stage_id' => $this->stage->id,
        ], $actor);

        $lead->refresh();
        $this->assertSame($campaign2->id, $lead->conversion_campaign_id);

        $opportunity = Opportunity::query()->where('lead_id', $lead->id)->first();
        $this->assertNotNull($opportunity);
        $this->assertSame($campaign2->id, $opportunity->campaign_id);

        // Verify conversion touch in append-only history
        $this->assertDatabaseHas('campaign_attribution_touches', [
            'lead_id' => $lead->id,
            'campaign_id' => $campaign2->id,
            'opportunity_id' => $opportunity->id,
            'touch_role' => 'conversion',
        ]);

        // Verify campaign_leads member_status updated to converted
        $this->assertDatabaseHas('campaign_leads', [
            'lead_id' => $lead->id,
            'campaign_id' => $campaign2->id,
            'member_status' => 'converted',
        ]);
    }

    public function test_sales_handoff_review_lifecycle_and_validation(): void
    {
        $actor = $this->crmUser();
        $campaign = Campaign::factory()->create(['owner_id' => $actor->id]);
        $lead = Lead::factory()->create([
            'source_id' => $this->source->id,
            'owner_id' => $actor->id,
        ]);

        $attribution = app(CampaignAttributionService::class);
        $attribution->recordTouch($lead, $campaign, [], $actor);

        // 1. Mark as MQL
        $attribution->reviewSalesHandoff($lead, 'mql', null, $actor);
        $lead->refresh();
        $this->assertSame('mql', $lead->handoff_status);
        $this->assertDatabaseHas('campaign_leads', [
            'lead_id' => $lead->id,
            'campaign_id' => $campaign->id,
            'member_status' => 'mql',
        ]);

        // 2. Mark as SQL Accepted
        $attribution->reviewSalesHandoff($lead, 'sql_accepted', 'Lead meets enterprise B2B revenue criteria.', $actor);
        $lead->refresh();
        $this->assertSame('sql_accepted', $lead->handoff_status);
        $this->assertDatabaseHas('campaign_leads', [
            'lead_id' => $lead->id,
            'campaign_id' => $campaign->id,
            'member_status' => 'sql_accepted',
            'sales_handoff_reason' => 'Lead meets enterprise B2B revenue criteria.',
        ]);

        // 3. Mark as SQL Rejected WITHOUT reason must fail validation
        $this->expectException(ValidationException::class);
        $attribution->reviewSalesHandoff($lead, 'sql_rejected', null, $actor);
    }

    public function test_sales_handoff_review_with_rejection_reason_succeeds(): void
    {
        $actor = $this->crmUser();
        $campaign = Campaign::factory()->create(['owner_id' => $actor->id]);
        $lead = Lead::factory()->create([
            'source_id' => $this->source->id,
            'owner_id' => $actor->id,
        ]);

        $attribution = app(CampaignAttributionService::class);
        $attribution->recordTouch($lead, $campaign, [], $actor);

        $attribution->reviewSalesHandoff($lead, 'sql_rejected', 'Insufficient annual technology budget.', $actor);
        $lead->refresh();
        $this->assertSame('sql_rejected', $lead->handoff_status);
        $this->assertSame('Insufficient annual technology budget.', $lead->handoff_reason);

        $this->assertDatabaseHas('campaign_leads', [
            'lead_id' => $lead->id,
            'campaign_id' => $campaign->id,
            'member_status' => 'sql_rejected',
            'sales_handoff_reason' => 'Insufficient annual technology budget.',
        ]);
    }

    public function test_dynamic_segment_evaluation_with_filters_and_access_control(): void
    {
        $userAll = $this->crmUser(DataScope::All);
        $userOwn = $this->crmUser(DataScope::Own);

        // Create Leads: one hot owned by userOwn, one cold owned by userOwn, one hot owned by userAll
        $hotLeadOwn = Lead::factory()->create([
            'source_id' => $this->source->id,
            'owner_id' => $userOwn->id,
            'score_badge' => 'hot',
        ]);
        $coldLeadOwn = Lead::factory()->create([
            'source_id' => $this->source->id,
            'owner_id' => $userOwn->id,
            'score_badge' => 'cold',
        ]);
        $hotLeadOther = Lead::factory()->create([
            'source_id' => $this->source->id,
            'owner_id' => $userAll->id,
            'score_badge' => 'hot',
        ]);

        // Dynamic Segment for Hot Leads
        $segment = CrmSegment::query()->create([
            'name' => 'Hot Leads Dynamic Segment',
            'entity_type' => 'lead',
            'segment_type' => 'dynamic',
            'filter_rules_json' => ['score_badge' => 'hot'],
            'owner_id' => $userAll->id,
            'is_active' => true,
        ]);

        $segmentService = app(SegmentEvaluationService::class);

        // Evaluate for user with DataScope::Own -> only sees their own hot lead
        $ownCount = $segmentService->count($segment, $userOwn);
        $this->assertSame(1, $ownCount);

        $ownResults = $segmentService->evaluate($segment, $userOwn);
        $this->assertCount(1, $ownResults);
        $this->assertSame($hotLeadOwn->id, $ownResults->first()->id);

        // Evaluate for user with DataScope::All -> sees both hot leads
        $allCount = $segmentService->count($segment, $userAll);
        $this->assertSame(2, $allCount);

        $allResults = $segmentService->evaluate($segment, $userAll);
        $this->assertCount(2, $allResults);
    }

    public function test_static_segment_membership_sync(): void
    {
        $actor = $this->crmUser();
        $lead1 = Lead::factory()->create(['source_id' => $this->source->id, 'owner_id' => $actor->id]);
        $lead2 = Lead::factory()->create(['source_id' => $this->source->id, 'owner_id' => $actor->id]);
        $lead3 = Lead::factory()->create(['source_id' => $this->source->id, 'owner_id' => $actor->id]);

        $segment = CrmSegment::query()->create([
            'name' => 'VIP Static Lead List',
            'entity_type' => 'lead',
            'segment_type' => 'static',
            'owner_id' => $actor->id,
            'is_active' => true,
        ]);

        $segmentService = app(SegmentEvaluationService::class);
        $segmentService->syncStaticMembers($segment, [$lead1->id, $lead2->id], $actor);

        $this->assertSame(2, $segmentService->count($segment, $actor));
        $this->assertDatabaseHas('crm_segment_members', ['segment_id' => $segment->id, 'entity_id' => $lead1->id]);
        $this->assertDatabaseHas('crm_segment_members', ['segment_id' => $segment->id, 'entity_id' => $lead2->id]);
        $this->assertDatabaseMissing('crm_segment_members', ['segment_id' => $segment->id, 'entity_id' => $lead3->id]);

        // Sync again with [lead2, lead3]
        $segmentService->syncStaticMembers($segment, [$lead2->id, $lead3->id], $actor);
        $this->assertSame(2, $segmentService->count($segment, $actor));
        $this->assertDatabaseMissing('crm_segment_members', ['segment_id' => $segment->id, 'entity_id' => $lead1->id]);
        $this->assertDatabaseHas('crm_segment_members', ['segment_id' => $segment->id, 'entity_id' => $lead3->id]);
    }

    public function test_campaign_http_endpoints(): void
    {
        $actor = $this->crmUser();

        // 1. Create Campaign
        $response = $this->actingAs($actor)->post('/crm/campaigns', [
            'name' => 'Q4 Cloud Solutions Launch',
            'code' => 'CLOUD-Q4',
            'type' => 'email',
            'channel' => 'Mailchimp',
            'status' => 'active',
            'owner_id' => $actor->id,
            'currency' => 'USD',
            'planned_budget' => 15000,
            'actual_spend' => 3500,
        ]);

        $response->assertRedirect();
        $campaign = Campaign::query()->where('code', 'CLOUD-Q4')->first();
        $this->assertNotNull($campaign);

        // 2. Index page
        $this->actingAs($actor)->get('/crm/campaigns')->assertOk();

        // 3. Show page
        $this->actingAs($actor)->get("/crm/campaigns/{$campaign->id}")->assertOk();

        // 4. Leads nested page
        $this->actingAs($actor)->get("/crm/campaigns/{$campaign->id}/leads")->assertOk();

        // 5. Update Campaign
        $this->actingAs($actor)->put("/crm/campaigns/{$campaign->id}", [
            'name' => 'Q4 Cloud Solutions Launch (Updated)',
            'code' => 'CLOUD-Q4-V2',
            'type' => 'email',
            'status' => 'active',
            'owner_id' => $actor->id,
            'currency' => 'USD',
            'planned_budget' => 20000,
            'actual_spend' => 5000,
        ])->assertRedirect("/crm/campaigns/{$campaign->id}");

        $campaign->refresh();
        $this->assertSame('Q4 Cloud Solutions Launch (Updated)', $campaign->name);

        // 6. Delete Campaign
        $this->actingAs($actor)->delete("/crm/campaigns/{$campaign->id}")->assertRedirect('/crm/campaigns');
        $this->assertSoftDeleted('campaigns', ['id' => $campaign->id]);
    }

    public function test_campaign_sales_handoff_review_http_endpoint(): void
    {
        $actor = $this->crmUser();
        $campaign = Campaign::factory()->create(['owner_id' => $actor->id]);
        $lead = Lead::factory()->create([
            'source_id' => $this->source->id,
            'owner_id' => $actor->id,
        ]);

        app(CampaignAttributionService::class)->recordTouch($lead, $campaign, [], $actor);

        $response = $this->actingAs($actor)->post("/crm/campaigns/{$campaign->id}/review-handoff", [
            'lead_id' => $lead->id,
            'decision' => 'sql_accepted',
            'reason' => 'Passed technical qualification call.',
        ]);

        $response->assertRedirect();
        $lead->refresh();
        $this->assertSame('sql_accepted', $lead->handoff_status);
        $this->assertSame('Passed technical qualification call.', $lead->handoff_reason);
    }

    public function test_segment_http_endpoints(): void
    {
        $actor = $this->crmUser();

        // 1. Create Segment
        $response = $this->actingAs($actor)->post('/crm/segments', [
            'name' => 'Inbound Tech Leads',
            'description' => 'Targeting leads from inbound tech campaigns',
            'entity_type' => 'lead',
            'segment_type' => 'dynamic',
            'filter_rules_json' => ['score_badge' => 'warm'],
            'is_active' => true,
        ]);

        $response->assertRedirect();
        $segment = CrmSegment::query()->where('name', 'Inbound Tech Leads')->first();
        $this->assertNotNull($segment);

        // 2. Index page
        $this->actingAs($actor)->get('/crm/segments')->assertOk();

        // 3. JSON Preview via Show endpoint
        $previewResponse = $this->actingAs($actor)->getJson("/crm/segments/{$segment->id}");
        $previewResponse->assertOk()
            ->assertJsonStructure([
                'segment' => ['id', 'name', 'entity_type'],
                'preview',
                'total_count',
            ]);

        // 4. Delete Segment
        $this->actingAs($actor)->delete("/crm/segments/{$segment->id}")->assertRedirect();
        $this->assertSoftDeleted('crm_segments', ['id' => $segment->id]);
    }

    public function test_lead_store_http_endpoint_associates_optional_campaign(): void
    {
        $actor = $this->crmUser();
        $campaign = Campaign::factory()->create(['owner_id' => $actor->id]);

        $response = $this->actingAs($actor)->post('/crm/leads', [
            'entry_mode' => 'new_person',
            'first_name' => 'Kyle',
            'last_name' => 'Reese',
            'email' => 'kyle@resistance.org',
            'phone' => '555-8888',
            'company_name' => 'Tech Resistance',
            'source_id' => $this->source->id,
            'campaign_id' => $campaign->id,
        ]);

        $response->assertRedirect();
        $lead = Lead::query()->where('email', 'kyle@resistance.org')->first();
        $this->assertNotNull($lead);
        $this->assertSame($campaign->id, $lead->first_touch_campaign_id);
        $this->assertSame($campaign->id, $lead->last_touch_campaign_id);

        $this->assertDatabaseHas('campaign_leads', [
            'lead_id' => $lead->id,
            'campaign_id' => $campaign->id,
            'member_status' => 'responded',
        ]);
    }

    public function test_campaign_types_and_statuses_lookup_management(): void
    {
        $actor = $this->crmUser();

        // 1. Visit lookup management pages
        $this->actingAs($actor)->get('/crm/campaigns/types')->assertOk();
        $this->actingAs($actor)->get('/crm/campaigns/statuses')->assertOk();

        // 2. Create new Campaign Type
        $this->actingAs($actor)->post('/settings/lookups/campaign_types', [
            'name' => 'Podcast Sponsorship',
            'code' => 'podcast',
            'color' => 'indigo',
            'description' => 'Sponsorships on industry podcasts',
        ])->assertRedirect();

        $this->assertDatabaseHas('lookups', [
            'type' => 'campaign_types',
            'code' => 'podcast',
            'name' => 'Podcast Sponsorship',
        ]);

        // 3. Create new Campaign Status
        $this->actingAs($actor)->post('/settings/lookups/campaign_statuses', [
            'name' => 'Under Review',
            'code' => 'under_review',
            'color' => 'amber',
            'description' => 'Awaiting legal and budget review',
        ])->assertRedirect();

        $this->assertDatabaseHas('lookups', [
            'type' => 'campaign_statuses',
            'code' => 'under_review',
            'name' => 'Under Review',
        ]);

        // 4. Create Campaign using the newly added custom type and status
        $this->actingAs($actor)->post('/crm/campaigns', [
            'name' => 'AI Today Podcast Q4',
            'code' => 'POD-AI-Q4',
            'type' => 'podcast',
            'status' => 'under_review',
            'owner_id' => $actor->id,
            'currency' => 'USD',
            'planned_budget' => 8000,
            'actual_spend' => 0,
        ])->assertRedirect();

        $this->assertDatabaseHas('campaigns', [
            'name' => 'AI Today Podcast Q4',
            'type' => 'podcast',
            'status' => 'under_review',
        ]);
    }

    public function test_master_data_pages_are_strictly_gated_by_entity_manage_settings_permission(): void
    {
        // User with only view permissions on leads & campaigns
        $viewOnlyUser = $this->userWithPermissions(['crm_leads.view', 'crm_campaigns.view']);

        // Gated: Attempting to access settings/lookup pages must return 403 Forbidden
        $this->actingAs($viewOnlyUser)->get('/crm/leads/statuses')->assertForbidden();
        $this->actingAs($viewOnlyUser)->get('/crm/leads/sources')->assertForbidden();
        $this->actingAs($viewOnlyUser)->get('/crm/campaigns/types')->assertForbidden();
        $this->actingAs($viewOnlyUser)->get('/crm/campaigns/statuses')->assertForbidden();

        // Gated: Attempting to mutate lookups without manage_settings must return 403 Forbidden
        $this->actingAs($viewOnlyUser)->post('/settings/lookups/campaign_types', [
            'name' => 'Unauthorized Type',
            'code' => 'unauth',
        ])->assertForbidden();

        // User with entity manage_settings permission
        $settingsUser = $this->userWithPermissions([
            'crm_leads.view',
            'crm_leads.manage_settings',
            'crm_campaigns.view',
            'crm_campaigns.manage_settings',
        ]);

        // Allowed: Can view and manage their specific entity's settings
        $this->actingAs($settingsUser)->get('/crm/leads/statuses')->assertOk();
        $this->actingAs($settingsUser)->get('/crm/leads/sources')->assertOk();
        $this->actingAs($settingsUser)->get('/crm/campaigns/types')->assertOk();
        $this->actingAs($settingsUser)->get('/crm/campaigns/statuses')->assertOk();

        // Allowed: Can mutate their specific entity's settings
        $this->actingAs($settingsUser)->post('/settings/lookups/campaign_types', [
            'name' => 'Authorized Partner Type',
            'code' => 'auth_partner',
        ])->assertRedirect();

        $this->assertDatabaseHas('lookups', [
            'type' => 'campaign_types',
            'code' => 'auth_partner',
        ]);
    }
}
