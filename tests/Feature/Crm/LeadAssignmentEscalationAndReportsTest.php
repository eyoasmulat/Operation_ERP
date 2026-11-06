<?php

namespace Tests\Feature\Crm;

use App\Enums\ActivityStatus;
use App\Enums\ActivityType;
use App\Enums\CrmEntityType;
use App\Models\Activity;
use App\Models\Campaign;
use App\Models\CrmUserCapacity;
use App\Models\EmployeeProfile;
use App\Models\FollowUpAutomationRun;
use App\Models\Lead;
use App\Models\LeadAssignmentHistory;
use App\Models\Opportunity;
use App\Models\PipelineStage;
use App\Models\User;
use App\Notifications\CrmFollowUpDue;
use App\Services\Crm\FollowUpReminderService;
use Database\Seeders\CrmReferenceSeeder;
use Database\Seeders\LookupSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Concerns\CreatesCrmUsers;
use Tests\TestCase;

class LeadAssignmentEscalationAndReportsTest extends TestCase
{
    use CreatesCrmUsers;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $this->seed(LookupSeeder::class);
        $this->seed(CrmReferenceSeeder::class);
    }

    public function test_follow_up_escalation_routes_to_employee_profile_manager_and_writes_to_idempotency_ledger(): void
    {
        Notification::fake();

        // Create manager user and manager employee profile
        $managerUser = User::factory()->create(['name' => 'Manager Jane']);
        $managerProfile = EmployeeProfile::factory()->create([
            'user_id' => $managerUser->id,
            'full_name' => 'Manager Jane',
        ]);

        // Create subordinate user and employee profile linked to manager
        $employeeUser = User::factory()->create(['name' => 'Sales Rep Bob']);
        EmployeeProfile::factory()->create([
            'user_id' => $employeeUser->id,
            'reporting_manager_id' => $managerProfile->id,
            'full_name' => 'Sales Rep Bob',
        ]);

        // Overdue follow-up assigned to the employee where owner == assignee
        $activity = Activity::query()->create([
            'number' => 'ACT-ESC-01',
            'type' => ActivityType::FollowUp,
            'subject' => 'Follow up on quote',
            'status' => ActivityStatus::Open,
            'due_at' => now()->subHours(48), // Past escalation window (24h)
            'reminder_sent_at' => now()->subHours(48), // Reminder already delivered
            'related_type' => CrmEntityType::Lead,
            'related_id' => 1,
            'owner_id' => $employeeUser->id,
            'assigned_to_id' => $employeeUser->id,
        ]);

        $service = app(FollowUpReminderService::class);
        $result = $service->run();

        // Verify escalation succeeded
        $this->assertSame(1, $result['escalated']);
        $this->assertNotNull($activity->fresh()->escalated_at);

        // Verify notification sent to employee's manager (not silently dropped!)
        Notification::assertSentToTimes($managerUser, CrmFollowUpDue::class, 1);
        Notification::assertNotSentTo($employeeUser, CrmFollowUpDue::class);

        // Verify idempotency ledger entry in follow_up_automation_runs
        $run = FollowUpAutomationRun::query()->where('activity_id', $activity->id)->where('run_type', 'escalation')->first();
        $this->assertNotNull($run);
        $this->assertSame('completed', $run->status);
        $this->assertSame($managerUser->id, $run->recipient_user_id);
        $this->assertSame("activity_{$activity->id}_escalation", $run->idempotency_key);
        $this->assertNotNull($run->completed_at);
    }

    public function test_follow_up_escalation_is_idempotent_and_does_not_duplicate_runs_or_notifications(): void
    {
        Notification::fake();

        $managerUser = User::factory()->create();
        $managerProfile = EmployeeProfile::factory()->create(['user_id' => $managerUser->id]);

        $employeeUser = User::factory()->create();
        EmployeeProfile::factory()->create([
            'user_id' => $employeeUser->id,
            'reporting_manager_id' => $managerProfile->id,
        ]);

        $activity = Activity::query()->create([
            'number' => 'ACT-ESC-02',
            'type' => ActivityType::FollowUp,
            'subject' => 'Overdue client call',
            'status' => ActivityStatus::Open,
            'due_at' => now()->subHours(50),
            'reminder_sent_at' => now()->subHours(50),
            'related_type' => CrmEntityType::Lead,
            'related_id' => 1,
            'owner_id' => $employeeUser->id,
            'assigned_to_id' => $employeeUser->id,
        ]);

        $service = app(FollowUpReminderService::class);
        $first = $service->run();
        $second = $service->run();

        $this->assertSame(1, $first['escalated']);
        $this->assertSame(0, $second['escalated']);

        Notification::assertSentToTimes($managerUser, CrmFollowUpDue::class, 1);
        $this->assertSame(1, FollowUpAutomationRun::query()->where('activity_id', $activity->id)->where('run_type', 'escalation')->count());
    }

    public function test_lead_assignment_controller_index_and_update_agent_capacity(): void
    {
        $actor = $this->crmUser();
        $agent = User::factory()->create(['name' => 'Agent Alex']);

        // Test index page loads with agent capacities and settings
        $response = $this->actingAs($actor)->get(route('crm.leads.assignment.index'));
        $response->assertOk();
        $response->assertInertia(fn (Assert $page) => $page
            ->component('crm/leads/assignment')
            ->has('agents')
            ->has('settings')
            ->has('unassigned_count')
            ->has('recent_assignments')
        );

        // Update capacity for agent: set max_active_leads = 25 and is_available = false
        $updateResponse = $this->actingAs($actor)->patch(route('crm.leads.assignment.capacities.update', $agent), [
            'is_available' => false,
            'max_active_leads' => 25,
        ]);

        $updateResponse->assertRedirect();
        $capacity = CrmUserCapacity::query()->where('user_id', $agent->id)->first();
        $this->assertNotNull($capacity);
        $this->assertFalse($capacity->is_available);
        $this->assertSame(25, $capacity->max_active_leads);
    }

    public function test_lead_assignment_controller_update_global_settings_and_batch_run(): void
    {
        $actor = $this->crmUser();
        $agent1 = User::factory()->create(['name' => 'Agent 1']);
        $agent2 = User::factory()->create(['name' => 'Agent 2']);

        // Update global settings
        $settingsResponse = $this->actingAs($actor)->post(route('crm.leads.assignment.settings.update'), [
            'enabled' => true,
            'strategy' => 'load_balanced',
            'max_active_leads' => 30,
        ]);
        $settingsResponse->assertRedirect();

        // Create 2 unassigned leads
        $lead1 = Lead::factory()->create(['assigned_to_id' => null, 'status' => 'new']);
        $lead2 = Lead::factory()->create(['assigned_to_id' => null, 'status' => 'new']);

        // Run batch auto-assignment
        $batchResponse = $this->actingAs($actor)->post(route('crm.leads.assignment.run'), [
            'strategy' => 'load_balanced',
        ]);
        $batchResponse->assertRedirect();

        // Verify both leads were assigned to agents
        $this->assertNotNull($lead1->fresh()->assigned_to_id);
        $this->assertNotNull($lead2->fresh()->assigned_to_id);
        $this->assertDatabaseHas('lead_assignment_histories', ['lead_id' => $lead1->id]);
        $this->assertDatabaseHas('lead_assignment_histories', ['lead_id' => $lead2->id]);
    }

    public function test_lead_reassignment_updates_lead_and_creates_history(): void
    {
        $actor = $this->crmUser();
        $agentA = User::factory()->create(['name' => 'Agent A']);
        $agentB = User::factory()->create(['name' => 'Agent B']);

        $lead = Lead::factory()->create([
            'owner_id' => $agentA->id,
            'assigned_to_id' => $agentA->id,
            'status' => 'new',
        ]);

        $response = $this->actingAs($actor)->post(route('crm.leads.reassign', $lead), [
            'new_owner_id' => $agentB->id,
            'new_assigned_to_id' => $agentB->id,
            'reason' => 'Workload redistribution',
        ]);

        $response->assertRedirect();
        $this->assertSame($agentB->id, $lead->fresh()->assigned_to_id);
        $this->assertSame($agentB->id, $lead->fresh()->owner_id);

        $this->assertDatabaseHas('lead_assignment_histories', [
            'lead_id' => $lead->id,
            'previous_assigned_to_id' => $agentA->id,
            'new_assigned_to_id' => $agentB->id,
            'reason' => 'Workload redistribution',
            'assignment_strategy' => 'manual',
        ]);
    }

    public function test_crm_reports_returns_three_dimension_employee_performance_and_campaign_analytics(): void
    {
        $actor = $this->crmUser();
        $agent = User::factory()->create(['name' => 'Super Rep']);

        // Dimension 1: Lead assigned in period
        $lead = Lead::factory()->create([
            'assigned_to_id' => $agent->id,
            'owner_id' => $agent->id,
            'first_response_at' => now(),
            'first_response_by' => $agent->id,
            'first_response_time_minutes' => 12,
            'status' => 'qualified',
        ]);

        LeadAssignmentHistory::query()->create([
            'lead_id' => $lead->id,
            'new_assigned_to_id' => $agent->id,
            'new_owner_id' => $agent->id,
            'assigned_by_user_id' => $actor->id,
            'assignment_strategy' => 'round_robin',
            'assigned_at' => now(),
        ]);

        // Dimension 2: Activity performed by user
        Activity::query()->create([
            'number' => 'ACT-REP-01',
            'type' => ActivityType::Call,
            'subject' => 'Discovery call',
            'status' => ActivityStatus::Completed,
            'owner_id' => $agent->id,
            'performed_by_user_id' => $agent->id,
            'completed_at' => now(),
            'related_type' => CrmEntityType::Lead,
            'related_id' => $lead->id,
        ]);

        // Dimension 3: Opportunity won
        $wonStage = PipelineStage::query()->where('is_won', true)->first()
            ?? PipelineStage::query()->create(['name' => 'Closed Won', 'slug' => 'closed_won', 'is_won' => true, 'is_lost' => false, 'sort_order' => 10]);

        // Marketing Campaign with leads, spend, and won opportunity
        $campaign = Campaign::query()->create([
            'number' => 'CMP-2026-001',
            'name' => 'Q4 Enterprise Launch',
            'code' => 'Q4-ENT',
            'type' => 'paid_search',
            'channel' => 'Google Ads',
            'status' => 'active',
            'owner_id' => $actor->id,
            'currency' => 'USD',
            'planned_budget' => 5000,
            'actual_spend' => 4000,
        ]);

        $campaign->leads()->attach($lead->id, ['member_status' => 'converted', 'touch_type' => 'first_touch']);

        $opportunity = Opportunity::factory()->create([
            'lead_id' => $lead->id,
            'campaign_id' => $campaign->id,
            'owner_id' => $agent->id,
            'assigned_to_id' => $agent->id,
            'pipeline_stage_id' => $wonStage->id,
            'estimated_amount' => 12000,
            'currency' => 'USD',
            'won_at' => now(),
        ]);

        $response = $this->actingAs($actor)->get(route('crm.reports.index'));
        $response->assertOk();

        $response->assertInertia(fn (Assert $page) => $page
            ->component('crm/reports/index')
            ->has('employee_performance')
            ->has('campaign_analytics')
            ->has('campaign_analytics.summary')
            ->has('campaign_analytics.campaigns')
            ->where('campaign_analytics.summary.total_spend', 4000)
            ->where('campaign_analytics.summary.total_leads', 1)
            ->where('campaign_analytics.summary.total_revenue', 12000)
            ->where('campaign_analytics.summary.overall_cpl', 4000)
            ->where('campaign_analytics.summary.overall_roi', 200) // (12000 - 4000) / 4000 * 100 = 200%
        );
    }

    public function test_crm_reports_handles_users_without_first_response_times_without_undefined_key_error(): void
    {
        $actor = $this->crmUser();
        $userWithoutResponseTime = User::factory()->create(['name' => 'Agent Without Timing']);

        // Create an activity performed by this user so they appear in employee performance
        Activity::query()->create([
            'number' => 'ACT-NO-TIME-01',
            'type' => ActivityType::Call,
            'subject' => 'Cold outreach',
            'status' => ActivityStatus::Completed,
            'owner_id' => $userWithoutResponseTime->id,
            'performed_by_user_id' => $userWithoutResponseTime->id,
            'completed_at' => now(),
            'related_type' => CrmEntityType::Lead,
            'related_id' => 1,
        ]);

        $response = $this->actingAs($actor)->get(route('crm.reports.index'));
        $response->assertOk();

        $response->assertInertia(fn (Assert $page) => $page
            ->component('crm/reports/index')
            ->has('employee_performance')
            ->where('employee_performance.0.user_id', $userWithoutResponseTime->id)
            ->where('employee_performance.0.avg_first_response_minutes', null)
            ->where('employee_performance.0.activities_performed', 1)
        );
    }
}
