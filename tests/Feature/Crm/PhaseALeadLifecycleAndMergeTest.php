<?php

namespace Tests\Feature\Crm;

use App\Enums\ActivityStatus;
use App\Enums\ActivityType;
use App\Enums\CrmEntityType;
use App\Enums\CustomerPartyType;
use App\Enums\LeadStatus;
use App\Models\Activity;
use App\Models\ActivityLink;
use App\Models\Contact;
use App\Models\CrmUserCapacity;
use App\Models\Customer;
use App\Models\Lead;
use App\Models\LeadAssignmentHistory;
use App\Models\LeadScoreHistory;
use App\Models\LeadSource;
use App\Models\Opportunity;
use App\Models\Organization;
use App\Models\PipelineStage;
use App\Models\User;
use App\Services\Crm\ActivityService;
use App\Services\Crm\DuplicateMergeService;
use App\Services\Crm\LeadAssignmentService;
use App\Services\Crm\LeadScoringService;
use Database\Seeders\CrmReferenceSeeder;
use Database\Seeders\LookupSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Tests\Concerns\CreatesCrmUsers;
use Tests\TestCase;

class PhaseALeadLifecycleAndMergeTest extends TestCase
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

    public function test_first_response_sets_first_response_time_minutes_once_and_triggers_score_calculation_and_history(): void
    {
        $actor = $this->crmUser();
        $lead = Lead::factory()->create([
            'status' => LeadStatus::New,
            'source_id' => $this->source->id,
            'first_response_at' => null,
            'first_response_time_minutes' => null,
            'created_at' => now()->subMinutes(25),
        ]);

        $activityService = app(ActivityService::class);

        // Record a human response activity (Call)
        $activityService->create([
            'type' => ActivityType::Call,
            'subject' => 'Initial discovery phone call',
            'related_type' => CrmEntityType::Lead,
            'related_id' => $lead->id,
            'idempotency_key' => 'idemp-resp-1',
        ], $actor);

        $lead->refresh();

        $this->assertNotNull($lead->first_response_at);
        $this->assertNotNull($lead->first_contacted_at);
        $this->assertSame($actor->id, $lead->first_response_by);
        $this->assertNotNull($lead->first_response_time_minutes);
        $this->assertGreaterThanOrEqual(24, $lead->first_response_time_minutes);

        // Assert score calculation was triggered and history logged
        $history = LeadScoreHistory::query()->where('lead_id', $lead->id)->first();
        $this->assertNotNull($history);
        $this->assertSame('calculated', $history->score_source);
        $this->assertNotNull($history->breakdown_json);
        $this->assertArrayHasKey('demographic', $history->breakdown_json);
        $this->assertArrayHasKey('response', $history->breakdown_json);

        $initialResponseAt = $lead->first_response_at;
        $initialTimeMinutes = $lead->first_response_time_minutes;

        // Perform second interaction later; first response must NOT be overwritten
        $this->travel(30)->minutes();
        $activityService->create([
            'type' => ActivityType::Meeting,
            'subject' => 'Follow up product meeting',
            'related_type' => CrmEntityType::Lead,
            'related_id' => $lead->id,
            'idempotency_key' => 'idemp-resp-2',
        ], $actor);

        $lead->refresh();
        $this->assertEquals($initialResponseAt->timestamp, $lead->first_response_at->timestamp);
        $this->assertSame($initialTimeMinutes, $lead->first_response_time_minutes);
    }

    public function test_manual_badge_pin_requires_reason_and_logs_lead_score_histories(): void
    {
        $actor = $this->crmUser();
        $lead = Lead::factory()->create(['score_badge' => 'cold', 'score_source' => 'auto']);
        $scoring = app(LeadScoringService::class);

        // 1. Calling pinBadge with empty reason must throw ValidationException
        $this->expectException(ValidationException::class);
        $scoring->pinBadge($lead, 'hot', '', $actor);
    }

    public function test_manual_badge_pin_with_valid_reason_saves_and_records_history(): void
    {
        $actor = $this->crmUser();
        $lead = Lead::factory()->create(['score_badge' => 'cold', 'score_source' => 'auto']);
        $scoring = app(LeadScoringService::class);

        $reason = 'High-priority VIP executive referral from board member.';
        $scoring->pinBadge($lead, 'hot', $reason, $actor);

        $lead->refresh();
        $this->assertSame('hot', $lead->score_badge);
        $this->assertSame('manual', $lead->score_source);
        $this->assertSame($reason, $lead->score_override_reason);

        // Assert score history
        $history = LeadScoreHistory::query()
            ->where('lead_id', $lead->id)
            ->where('score_source', 'manual')
            ->first();

        $this->assertNotNull($history);
        $this->assertSame('hot', $history->score_badge);
        $this->assertSame($reason, $history->override_reason);
        $this->assertSame($actor->id, $history->changed_by_user_id);

        // Test via controller endpoint
        $response = $this->actingAs($actor)->post("/crm/leads/{$lead->id}/badge", [
            'action' => 'pin',
            'badge' => 'warm',
            'reason' => 'Downgraded after client requested budget postponement.',
        ]);

        $response->assertRedirect();
        $lead->refresh();
        $this->assertSame('warm', $lead->score_badge);
        $this->assertSame('Downgraded after client requested budget postponement.', $lead->score_override_reason);
    }

    public function test_auto_assignment_respects_deactivated_at_and_user_capacity_and_writes_history(): void
    {
        $admin = $this->crmUser();
        CrmUserCapacity::query()->create([
            'user_id' => $admin->id,
            'is_available' => false,
        ]);

        // Agent A: Eligible active user
        $agentA = $this->userWithPermissions(['crm_leads.view', 'crm_leads.update']);

        // Agent B: Deactivated user
        $agentB = $this->userWithPermissions(['crm_leads.view', 'crm_leads.update']);
        $agentB->forceFill(['deactivated_at' => now()])->save();

        // Agent C: Unavailable in CrmUserCapacity
        $agentC = $this->userWithPermissions(['crm_leads.view', 'crm_leads.update']);
        CrmUserCapacity::query()->create([
            'user_id' => $agentC->id,
            'is_available' => false,
        ]);

        // Agent D: Capped at 1 active lead and already has 1 active lead
        $agentD = $this->userWithPermissions(['crm_leads.view', 'crm_leads.update']);
        CrmUserCapacity::query()->create([
            'user_id' => $agentD->id,
            'is_available' => true,
            'max_active_leads' => 1,
        ]);
        Lead::factory()->create([
            'status' => LeadStatus::New,
            'assigned_to_id' => $agentD->id,
            'owner_id' => $agentD->id,
        ]);

        $assignmentService = app(LeadAssignmentService::class);
        $eligible = $assignmentService->getEligibleUsers();

        $this->assertTrue($eligible->contains('id', $agentA->id));
        $this->assertFalse($eligible->contains('id', $agentB->id));
        $this->assertFalse($eligible->contains('id', $agentC->id));
        $this->assertFalse($eligible->contains('id', $agentD->id));

        // Assign unassigned lead
        $lead = Lead::factory()->create(['assigned_to_id' => null, 'owner_id' => null]);
        $assigned = $assignmentService->assignLead($lead, $admin, 'round_robin', 'Initial assignment');

        $this->assertSame($agentA->id, $assigned->id);
        $lead->refresh();
        $this->assertSame($agentA->id, $lead->assigned_to_id);

        // Check assignment history
        $history = LeadAssignmentHistory::query()->where('lead_id', $lead->id)->first();
        $this->assertNotNull($history);
        $this->assertSame($agentA->id, $history->new_assigned_to_id);
        $this->assertSame('round_robin', $history->assignment_strategy);

        // Reassign to agent D (manual override)
        $reassigned = $assignmentService->reassignLead($lead, $agentD->id, $agentD->id, $admin, 'manual', 'Manager reassignment');
        $this->assertSame($agentD->id, $reassigned->assigned_to_id);

        $histories = LeadAssignmentHistory::query()->where('lead_id', $lead->id)->get();
        $this->assertCount(2, $histories);
        $this->assertSame('Manager reassignment', $histories->last()->reason);
    }

    public function test_activity_service_writes_performed_by_user_id_and_single_target_activity_links(): void
    {
        $actor = $this->crmUser();
        $lead = Lead::factory()->create();
        $activityService = app(ActivityService::class);

        // 1. Create completed activity
        $activity = $activityService->create([
            'type' => ActivityType::Call,
            'subject' => 'Completed intro call',
            'status' => ActivityStatus::Completed,
            'related_type' => CrmEntityType::Lead,
            'related_id' => $lead->id,
            'idempotency_key' => 'act-comp-1',
        ], $actor);

        $this->assertSame($actor->id, $activity->performed_by_user_id);
        $this->assertNotNull($activity->completed_at);

        // Primary link check: exactly one target FK set
        $links = $activity->links()->get();
        $this->assertCount(1, $links);
        $primaryLink = $links->first();
        $this->assertSame('primary', $primaryLink->link_type);
        $this->assertSame($lead->id, $primaryLink->lead_id);
        $this->assertNull($primaryLink->customer_id);
        $this->assertNull($primaryLink->opportunity_id);
        $this->assertNull($primaryLink->contact_id);
        $this->assertNull($primaryLink->organization_id);

        // 2. Meeting activity with external attendee
        $contact = Contact::factory()->create();
        $meeting = $activityService->create([
            'type' => ActivityType::Meeting,
            'subject' => 'Contract negotiation session',
            'starts_at' => now()->addDay()->toDateTimeString(),
            'ends_at' => now()->addDay()->addHour()->toDateTimeString(),
            'meeting_mode' => 'video',
            'meeting_url' => 'https://meet.google.com/test-123',
            'agenda' => 'Go over commercial terms.',
            'related_type' => CrmEntityType::Lead,
            'related_id' => $lead->id,
            'external_attendees' => [
                [
                    'contact_id' => $contact->id,
                    'attendance_status' => 'confirmed',
                ],
            ],
            'idempotency_key' => 'act-meeting-1',
        ], $actor);

        $this->assertSame(60, $meeting->duration_minutes);
        $attendees = $meeting->externalAttendees()->get();
        $this->assertCount(1, $attendees);
        $this->assertSame($contact->id, $attendees->first()->contact_id);
        $this->assertSame('confirmed', $attendees->first()->attendance_status);

        // Verify secondary link created for attendee contact
        $attendeeLink = $meeting->links()->where('contact_id', $contact->id)->first();
        $this->assertNotNull($attendeeLink);
        $this->assertSame('attendee', $attendeeLink->link_type);
    }

    public function test_duplicate_merge_service_merges_organizations_and_contacts_and_blocks_dual_customer_conflicts(): void
    {
        $actor = $this->crmUser();
        $mergeService = app(DuplicateMergeService::class);

        // 1. Merge Organizations
        $masterOrg = Organization::factory()->create(['name' => 'Master Corp', 'city' => null, 'phone' => null]);
        $losingOrg = Organization::factory()->create(['name' => 'Losing LLC', 'city' => 'Addis Ababa', 'phone' => '+251911000000']);

        $contact = Contact::factory()->create(['organization_id' => $losingOrg->id]);
        $lead = Lead::factory()->create(['organization_id' => $losingOrg->id]);
        $stage = PipelineStage::query()->firstOrFail();
        $opp = Opportunity::factory()->create(['organization_id' => $losingOrg->id, 'pipeline_stage_id' => $stage->id]);

        $mergedOrg = $mergeService->mergeOrganizations($masterOrg, $losingOrg, $actor, 'Consolidation of duplicate company records');

        $this->assertSame('Addis Ababa', $mergedOrg->city);
        $this->assertSame('+251911000000', $mergedOrg->phone);
        $this->assertSoftDeleted('organizations', ['id' => $losingOrg->id]);

        $this->assertSame($masterOrg->id, $contact->fresh()->organization_id);
        $this->assertSame($masterOrg->id, $lead->fresh()->organization_id);
        $this->assertSame($masterOrg->id, $opp->fresh()->organization_id);

        $this->assertDatabaseHas('merge_histories', [
            'entity_type' => 'organization',
            'master_id' => $masterOrg->id,
            'merged_id' => $losingOrg->id,
        ]);

        // 2. Organization dual-customer conflict must be blocked
        $custA = Customer::factory()->create([
            'organization_id' => $masterOrg->id,
            'party_type' => CustomerPartyType::Organization,
        ]);
        $otherOrg = Organization::factory()->create();
        $custB = Customer::factory()->create([
            'organization_id' => $otherOrg->id,
            'party_type' => CustomerPartyType::Organization,
        ]);

        try {
            $mergeService->mergeOrganizations($masterOrg, $otherOrg, $actor);
            $this->fail('Expected dual customer merge to throw ValidationException.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('merge', $e->errors());
        }

        // 3. Contact Merge
        $masterContact = Contact::factory()->create(['first_name' => 'Jane', 'last_name' => 'Doe', 'email' => 'jane@test.local', 'phone' => null]);
        $losingContact = Contact::factory()->create(['first_name' => 'Jane', 'last_name' => 'Doe', 'email' => 'jane@test.local', 'phone' => '+251922334455']);

        $contactLead = Lead::factory()->create(['contact_id' => $losingContact->id]);
        $mergedContact = $mergeService->mergeContacts($masterContact, $losingContact, $actor, 'Merged duplicate contact');

        $this->assertSame('+251922334455', $mergedContact->phone);
        $this->assertSoftDeleted('contacts', ['id' => $losingContact->id]);
        $this->assertSame($masterContact->id, $contactLead->fresh()->contact_id);

        $this->assertDatabaseHas('merge_histories', [
            'entity_type' => 'contact',
            'master_id' => $masterContact->id,
            'merged_id' => $losingContact->id,
        ]);
    }

    public function test_duplicate_merge_service_merges_leads_reassigns_dependencies_and_archives_losing_lead(): void
    {
        $actor = $this->crmUser();
        $mergeService = app(DuplicateMergeService::class);
        $stage = PipelineStage::query()->firstOrFail();

        $masterLead = Lead::factory()->create([
            'first_name' => 'John',
            'last_name' => 'Doe',
            'email' => 'john.doe@example.com',
            'phone' => null,
            'title' => null,
            'notes' => 'Existing primary inquiry note.',
            'status' => LeadStatus::New,
        ]);

        $losingLead = Lead::factory()->create([
            'first_name' => 'John',
            'last_name' => 'Doe',
            'email' => 'john.doe@example.com',
            'phone' => '+251911223344',
            'title' => 'Procurement Director',
            'notes' => 'Duplicate inbound submission note.',
            'status' => LeadStatus::Contacted,
        ]);

        // Related dependencies on losing lead
        $opp = Opportunity::factory()->create([
            'lead_id' => $losingLead->id,
            'pipeline_stage_id' => $stage->id,
        ]);

        $activity = Activity::factory()->create([
            'related_type' => CrmEntityType::Lead,
            'related_id' => $losingLead->id,
        ]);

        $activityLink = ActivityLink::query()->create([
            'activity_id' => $activity->id,
            'lead_id' => $losingLead->id,
        ]);

        $assignmentHistory = LeadAssignmentHistory::query()->create([
            'lead_id' => $losingLead->id,
            'assigned_by_user_id' => $actor->id,
            'assignment_strategy' => 'manual',
            'assigned_at' => now(),
        ]);

        $scoreHistory = LeadScoreHistory::query()->create([
            'lead_id' => $losingLead->id,
            'numerical_score' => 75,
            'score_badge' => 'warm',
            'score_source' => 'calculated',
        ]);

        $mergedLead = $mergeService->mergeLeads($masterLead, $losingLead, $actor, 'Consolidating duplicate web form submissions');

        // Verify master attributes updated
        $this->assertSame('+251911223344', $mergedLead->phone);
        $this->assertSame('Procurement Director', $mergedLead->title);
        $this->assertStringContainsString('Existing primary inquiry note.', (string) $mergedLead->notes);
        $this->assertStringContainsString('Duplicate inbound submission note.', (string) $mergedLead->notes);
        $this->assertStringContainsString("[Merged from John Doe ({$losingLead->number})]:", (string) $mergedLead->notes);

        // Verify losing lead soft-deleted
        $this->assertSoftDeleted('leads', ['id' => $losingLead->id]);

        // Verify dependent records reassigned to master lead
        $this->assertSame($masterLead->id, $opp->fresh()->lead_id);
        $this->assertSame($masterLead->id, $activity->fresh()->related_id);
        $this->assertSame($masterLead->id, $activityLink->fresh()->lead_id);
        $this->assertSame($masterLead->id, $assignmentHistory->fresh()->lead_id);
        $this->assertSame($masterLead->id, $scoreHistory->fresh()->lead_id);

        // Verify Merge History
        $this->assertDatabaseHas('merge_histories', [
            'entity_type' => 'lead',
            'master_id' => $masterLead->id,
            'merged_id' => $losingLead->id,
            'merged_by_user_id' => $actor->id,
            'reason' => 'Consolidating duplicate web form submissions',
        ]);
    }

    public function test_lead_merge_blocks_self_merge_and_blocks_converted_into_unconverted_lead(): void
    {
        $actor = $this->crmUser();
        $mergeService = app(DuplicateMergeService::class);

        $leadA = Lead::factory()->create(['status' => LeadStatus::New]);
        $leadB = Lead::factory()->create([
            'status' => LeadStatus::Converted,
            'converted_at' => now(),
        ]);

        // 1. Self merge must throw
        try {
            $mergeService->mergeLeads($leadA, $leadA, $actor);
            $this->fail('Expected self merge to throw ValidationException.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('master', $e->errors());
        }

        // 2. Converted into unconverted must throw
        try {
            $mergeService->mergeLeads($leadA, $leadB, $actor);
            $this->fail('Expected converted into unconverted lead merge to throw ValidationException.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('merge', $e->errors());
        }
    }

    public function test_lead_merge_controller_endpoint_authorizes_and_merges_leads(): void
    {
        $actor = $this->crmUser();

        $masterLead = Lead::factory()->create([
            'first_name' => 'Alice',
            'last_name' => 'Smith',
            'email' => 'alice@test.local',
            'phone' => null,
        ]);

        $losingLead = Lead::factory()->create([
            'first_name' => 'Alice',
            'last_name' => 'Smith',
            'email' => 'alice@test.local',
            'phone' => '+251911998877',
        ]);

        $response = $this->actingAs($actor)->post(route('crm.leads.merge', $masterLead), [
            'losing_lead_id' => $losingLead->id,
            'reason' => 'User confirmed duplicate lead record',
        ]);

        $response->assertRedirect(route('crm.leads.show', $masterLead));
        $response->assertSessionHas('success');

        $this->assertSoftDeleted('leads', ['id' => $losingLead->id]);
        $this->assertSame('+251911998877', $masterLead->fresh()->phone);

        $this->assertDatabaseHas('merge_histories', [
            'entity_type' => 'lead',
            'master_id' => $masterLead->id,
            'merged_id' => $losingLead->id,
            'reason' => 'User confirmed duplicate lead record',
        ]);
    }

    public function test_lead_duplicate_check_controller_returns_matching_duplicate_leads(): void
    {
        $actor = $this->crmUser();

        $lead1 = Lead::factory()->create([
            'first_name' => 'Robert',
            'last_name' => 'Taylor',
            'email' => 'robert.taylor@company.local',
            'phone' => '+251900112233',
            'company_name' => 'Acme Corp',
        ]);

        $lead2 = Lead::factory()->create([
            'first_name' => 'Rob',
            'last_name' => 'Taylor',
            'email' => 'robert.taylor@company.local',
            'phone' => '+251900112233',
            'company_name' => 'Acme Corp',
        ]);

        $response = $this->actingAs($actor)->getJson(route('crm.leads.check-duplicates', [
            'lead_id' => $lead1->id,
        ]));

        $response->assertOk();
        $json = $response->json();

        $this->assertArrayHasKey('duplicate_leads', $json);
        $this->assertNotEmpty($json['duplicate_leads']);
        $this->assertSame($lead2->id, $json['duplicate_leads'][0]['id']);
        $this->assertContains('Matching Email', $json['duplicate_leads'][0]['match_reasons']);
    }
}
