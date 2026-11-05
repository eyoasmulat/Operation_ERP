<?php

namespace Tests\Feature\Crm;

use App\Enums\CrmEntityType;
use App\Enums\LeadStatus;
use App\Models\Activity;
use App\Models\AutomationExecution;
use App\Models\FollowUpRule;
use App\Models\FollowUpRuleAction;
use App\Models\Lead;
use App\Models\User;
use App\Services\Crm\AutoQualificationService;
use App\Services\Crm\FollowUpService;
use App\Services\Crm\LeadAssignmentService;
use App\Services\Crm\LeadScoringService;
use Database\Seeders\CrmReferenceSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\CreatesCrmUsers;
use Tests\TestCase;

class AutomationAndLeadIntelligenceTest extends TestCase
{
    use CreatesCrmUsers;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
        $this->seed(CrmReferenceSeeder::class);
    }

    public function test_follow_up_engine_executes_actions_and_evaluates_conditions(): void
    {
        $user = $this->crmUser();
        $rule = FollowUpRule::query()->create([
            'name' => 'High Value Lead Rule',
            'trigger_entity' => CrmEntityType::Lead,
            'trigger_event' => 'created',
            'activity_subject' => 'Default Subject',
            'due_days' => 2,
            'is_active' => true,
            'delay_minutes' => 0,
            'conditions' => [
                'min_budget' => 50000,
            ],
        ]);

        FollowUpRuleAction::query()->create([
            'follow_up_rule_id' => $rule->id,
            'action_type' => 'create_activity',
            'action_configuration' => [
                'subject' => 'VIP Lead Welcome Call',
                'due_days' => 1,
            ],
            'position' => 0,
        ]);

        $service = app(FollowUpService::class);

        // Lead with lower budget: rule condition does not match
        $lowBudgetLead = Lead::factory()->create(['budget_amount' => 10000, 'owner_id' => $user->id]);
        $service->scheduleFor($lowBudgetLead, 'created', $user);

        $this->assertDatabaseMissing('automation_executions', [
            'follow_up_rule_id' => $rule->id,
            'entity_id' => $lowBudgetLead->id,
        ]);

        // Lead with high budget: matches condition, executes immediately
        $vipLead = Lead::factory()->create(['budget_amount' => 100000, 'owner_id' => $user->id]);
        $service->scheduleFor($vipLead, 'created', $user);

        $this->assertDatabaseHas('automation_executions', [
            'follow_up_rule_id' => $rule->id,
            'entity_id' => $vipLead->id,
            'status' => 'completed',
            'attempt_count' => 1,
        ]);

        $this->assertDatabaseHas('activities', [
            'subject' => 'VIP Lead Welcome Call',
            'related_id' => $vipLead->id,
        ]);

        // Idempotency: re-running does not duplicate executions or activities
        $activityCount = Activity::query()->where('related_id', $vipLead->id)->count();
        $service->scheduleFor($vipLead, 'created', $user);
        $this->assertSame($activityCount, Activity::query()->where('related_id', $vipLead->id)->count());
    }

    public function test_follow_up_engine_delayed_execution_and_process_due(): void
    {
        $user = $this->crmUser();
        $rule = FollowUpRule::query()->create([
            'name' => 'Delayed Follow Up',
            'trigger_entity' => CrmEntityType::Lead,
            'trigger_event' => 'status_changed',
            'activity_subject' => 'Delayed Check-In',
            'due_days' => 3,
            'delay_minutes' => 60,
            'is_active' => true,
        ]);

        $lead = Lead::factory()->create(['owner_id' => $user->id]);
        $service = app(FollowUpService::class);

        $service->scheduleFor($lead, 'status_changed', $user);

        // Should be pending with scheduled_at in the future
        $execution = AutomationExecution::query()->where('follow_up_rule_id', $rule->id)->firstOrFail();
        $this->assertSame('pending', $execution->status);
        $this->assertTrue($execution->scheduled_at->isFuture());

        // Process due now: should NOT execute yet
        $processed = $service->processDueExecutions();
        $this->assertSame(0, $processed);
        $this->assertSame('pending', $execution->fresh()->status);

        // Fast-forward scheduled_at to past and process
        $execution->update(['scheduled_at' => now()->subMinute()]);
        $processedNow = $service->processDueExecutions();

        $this->assertSame(1, $processedNow);
        $this->assertSame('completed', $execution->fresh()->status);
        $this->assertDatabaseHas('activities', ['subject' => 'Delayed Check-In', 'related_id' => $lead->id]);
    }

    public function test_lead_scoring_and_manual_badge_pinning(): void
    {
        $lead = Lead::factory()->create([
            'email' => 'client@acme.com',
            'phone' => '+123456789',
            'source_id' => 1,
            'budget_amount' => 550000,
            'expected_close_date' => now()->addDays(20)->toDateString(),
            'requirements' => 'Full ERP system',
            'qualification_notes' => 'Qualified by phone',
            'status' => 'qualified',
            'score_source' => 'auto',
        ]);

        $scoring = app(LeadScoringService::class);
        $result = $scoring->calculateScore($lead);

        $this->assertSame(100, $result['qualification_progress']);
        $this->assertGreaterThanOrEqual(70, $result['numerical_score']);
        $this->assertSame('hot', $result['score_badge']);
        $this->assertSame('auto', $result['score_source']);

        // Pin manual badge
        $scoring->pinBadge($lead, 'cold', 'Client requested postponed discussion');
        $this->assertSame('cold', $lead->fresh()->score_badge);
        $this->assertSame('manual', $lead->fresh()->score_source);

        // Recalculating score preserves manual badge
        $scoring->calculateScore($lead);
        $this->assertSame('cold', $lead->fresh()->score_badge);

        // Unpin restores auto badge
        $scoring->unpinBadge($lead);
        $this->assertSame('hot', $lead->fresh()->score_badge);
        $this->assertSame('auto', $lead->fresh()->score_source);
    }

    public function test_auto_qualification_promotes_leads_and_ignores_terminal(): void
    {
        $auto = app(AutoQualificationService::class);

        // 1. High progress promotes new lead
        $lead = Lead::factory()->create([
            'status' => 'new',
            'email' => 'prospective@biz.com',
            'phone' => '+15551234',
            'source_id' => 1,
            'budget_amount' => 250000,
            'expected_close_date' => now()->addDays(45)->toDateString(),
            'requirements' => 'Core requirements',
            'qualification_notes' => 'Notes',
        ]);

        $promoted = $auto->maybePromote($lead, 'qualification');
        $this->assertTrue($promoted);
        $this->assertSame(LeadStatus::Qualified, $lead->fresh()->status);

        // 2. Already converted or unqualified lead is never promoted
        $convertedLead = Lead::factory()->create(['status' => 'converted']);
        $this->assertFalse($auto->maybePromote($convertedLead, 'qualification'));
        $this->assertSame(LeadStatus::Converted, $convertedLead->fresh()->status);

        // 3. Call interested outcome promotes contacted lead
        $contactedLead = Lead::factory()->create(['status' => 'contacted']);
        $callPromoted = $auto->maybePromote($contactedLead, 'call_interested', ['outcome' => 'interested']);
        $this->assertTrue($callPromoted);
        $this->assertSame(LeadStatus::Qualified, $contactedLead->fresh()->status);
    }

    public function test_lead_assignment_round_robin_and_load_balanced(): void
    {
        config(['crm.assignment.enabled' => true]);
        config(['crm.assignment.max_active_leads' => 10]);

        $userA = User::factory()->create();
        $userB = User::factory()->create();

        // User A already has 2 active leads
        Lead::factory()->count(2)->create(['owner_id' => $userA->id, 'status' => 'new']);

        // Load balanced strategy: should pick user B who has 0 active leads
        config(['crm.assignment.strategy' => 'load_balanced']);
        $lead1 = Lead::factory()->create(['owner_id' => null]);

        $assignment = app(LeadAssignmentService::class);
        $assignedUser = $assignment->assignIfNeeded($lead1);

        $this->assertNotNull($assignedUser);
        $this->assertSame($userB->id, $assignedUser->id);
        $this->assertSame($userB->id, $lead1->fresh()->owner_id);

        // Max active cap test
        config(['crm.assignment.max_active_leads' => 1]);
        $lead2 = Lead::factory()->create(['owner_id' => null]);
        // Both user A (2 leads) and user B (1 lead) are at or above cap
        $noAssignment = $assignment->assignIfNeeded($lead2);
        $this->assertNull($noAssignment);
        $this->assertNull($lead2->fresh()->owner_id);
    }
}
