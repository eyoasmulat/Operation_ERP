<?php

namespace Tests\Feature\Crm;

use App\Authorization\DataScope;
use App\Enums\ActivityStatus;
use App\Enums\ActivityType;
use App\Enums\CrmEntityType;
use App\Models\Activity;
use App\Models\Lead;
use App\Models\LeadAssignmentHistory;
use App\Models\Opportunity;
use App\Models\PipelineStage;
use App\Models\User;
use Database\Seeders\CrmReferenceSeeder;
use Database\Seeders\LookupSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Concerns\CreatesCrmUsers;
use Tests\TestCase;

class ReportTeamMemberFilterTest extends TestCase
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

    public function test_omitted_user_id_returns_all_team_members_and_unfiltered_aggregates(): void
    {
        $viewer = $this->crmUser(DataScope::All);
        $agentA = User::factory()->create(['name' => 'Agent Alpha']);
        $agentB = User::factory()->create(['name' => 'Agent Beta']);

        Lead::factory()->create([
            'assigned_to_id' => $agentA->id,
            'owner_id' => $agentA->id,
            'status' => 'new',
            'created_at' => now(),
        ]);

        Lead::factory()->create([
            'assigned_to_id' => $agentB->id,
            'owner_id' => $agentB->id,
            'status' => 'qualified',
            'created_at' => now(),
        ]);

        $response = $this->actingAs($viewer)->get(route('crm.reports.index'));

        $response->assertOk();
        $response->assertInertia(fn (Assert $page) => $page
            ->component('crm/reports/index')
            ->where('filters.user_id', null)
            ->where('leads.total', 2)
            ->has('employee_performance', 2)
        );
    }

    public function test_valid_user_id_filters_team_and_cohort_and_won_data_to_that_agent_only(): void
    {
        $viewer = $this->crmUser(DataScope::All);
        $agentA = User::factory()->create(['name' => 'Agent Alpha']);
        $agentB = User::factory()->create(['name' => 'Agent Beta']);

        $wonStage = PipelineStage::query()->where('is_won', true)->first()
            ?? PipelineStage::query()->create(['name' => 'Closed Won', 'slug' => 'closed_won', 'is_won' => true, 'is_lost' => false, 'sort_order' => 10]);

        // Agent A: 1 lead, 1 won opportunity ($5,000)
        $leadA = Lead::factory()->create([
            'assigned_to_id' => $agentA->id,
            'owner_id' => $agentA->id,
            'status' => 'qualified',
            'created_at' => now(),
        ]);

        LeadAssignmentHistory::query()->create([
            'lead_id' => $leadA->id,
            'new_assigned_to_id' => $agentA->id,
            'new_owner_id' => $agentA->id,
            'assigned_by_user_id' => $viewer->id,
            'assignment_strategy' => 'manual',
            'assigned_at' => now(),
        ]);

        Opportunity::factory()->create([
            'lead_id' => $leadA->id,
            'owner_id' => $agentA->id,
            'assigned_to_id' => $agentA->id,
            'pipeline_stage_id' => $wonStage->id,
            'estimated_amount' => 5000,
            'currency' => 'USD',
            'won_at' => now(),
        ]);

        // Agent B: 1 lead, 1 won opportunity ($10,000)
        $leadB = Lead::factory()->create([
            'assigned_to_id' => $agentB->id,
            'owner_id' => $agentB->id,
            'status' => 'new',
            'created_at' => now(),
        ]);

        LeadAssignmentHistory::query()->create([
            'lead_id' => $leadB->id,
            'new_assigned_to_id' => $agentB->id,
            'new_owner_id' => $agentB->id,
            'assigned_by_user_id' => $viewer->id,
            'assignment_strategy' => 'manual',
            'assigned_at' => now(),
        ]);

        Opportunity::factory()->create([
            'lead_id' => $leadB->id,
            'owner_id' => $agentB->id,
            'assigned_to_id' => $agentB->id,
            'pipeline_stage_id' => $wonStage->id,
            'estimated_amount' => 10000,
            'currency' => 'USD',
            'won_at' => now(),
        ]);

        // Request filtered to Agent A only
        $response = $this->actingAs($viewer)->get(route('crm.reports.index', ['user_id' => $agentA->id]));

        $response->assertOk();
        $response->assertInertia(fn (Assert $page) => $page
            ->component('crm/reports/index')
            ->where('filters.user_id', (string) $agentA->id)
            ->where('leads.total', 1)
            ->where('pipeline.won.0.amount', 5000)
            ->has('employee_performance', 1)
            ->where('employee_performance.0.user_id', $agentA->id)
            ->where('employee_performance.0.won_revenue', 5000)
        );
    }

    public function test_viewer_without_access_to_requested_agent_is_forbidden_403(): void
    {
        // Viewer with Own scope can only see their own records
        $viewerOwnScope = $this->crmUser(DataScope::Own);
        $otherAgent = User::factory()->create(['name' => 'Other Agent']);

        Lead::factory()->create([
            'assigned_to_id' => $otherAgent->id,
            'owner_id' => $otherAgent->id,
            'status' => 'new',
            'created_at' => now(),
        ]);

        $response = $this->actingAs($viewerOwnScope)->get(route('crm.reports.index', ['user_id' => $otherAgent->id]));

        $response->assertForbidden();
    }

    public function test_invalid_or_unknown_user_id_returns_validation_error(): void
    {
        $viewer = $this->crmUser(DataScope::All);

        // Non-existent user id
        $response = $this->actingAs($viewer)->get(route('crm.reports.index', ['user_id' => 999999]));
        $response->assertSessionHasErrors(['user_id']);

        // Non-integer user id
        $responseAlpha = $this->actingAs($viewer)->get(route('crm.reports.index', ['user_id' => 'not-a-number']));
        $responseAlpha->assertSessionHasErrors(['user_id']);
    }

    public function test_deactivated_agent_with_in_period_activity_is_reported_with_zero_active_workload(): void
    {
        $viewer = $this->crmUser(DataScope::All);
        $deactivatedAgent = User::factory()->create([
            'name' => 'Former Agent Smith',
            'deactivated_at' => now()->subDay(),
        ]);

        // Historical activity in period
        Activity::query()->create([
            'number' => 'ACT-HIST-01',
            'type' => ActivityType::Call,
            'subject' => 'Completed former consultation',
            'status' => ActivityStatus::Completed,
            'owner_id' => $deactivatedAgent->id,
            'performed_by_user_id' => $deactivatedAgent->id,
            'completed_at' => now()->subHours(10),
            'related_type' => CrmEntityType::Lead,
            'related_id' => 1,
        ]);

        // Historical active lead (should not count towards active workload for deactivated user)
        Lead::factory()->create([
            'assigned_to_id' => $deactivatedAgent->id,
            'owner_id' => $deactivatedAgent->id,
            'status' => 'contacted',
            'created_at' => now()->subHours(12),
        ]);

        $response = $this->actingAs($viewer)->get(route('crm.reports.index', ['user_id' => $deactivatedAgent->id]));

        $response->assertOk();
        $response->assertInertia(fn (Assert $page) => $page
            ->component('crm/reports/index')
            ->where('filters.user_id', (string) $deactivatedAgent->id)
            ->where('employee_performance.0.user_id', $deactivatedAgent->id)
            ->where('employee_performance.0.is_deactivated', true)
            ->where('employee_performance.0.activities_performed', 1)
            ->where('employee_performance.0.active_workload', 0) // Excluded from capacity/active workload
        );
    }

    public function test_agent_with_no_data_in_period_renders_empty_state_and_is_not_forbidden(): void
    {
        $viewer = $this->crmUser(DataScope::All);
        $agentNoData = User::factory()->create(['name' => 'Quiet Agent']);

        $response = $this->actingAs($viewer)->get(route('crm.reports.index', ['user_id' => $agentNoData->id]));

        $response->assertOk();
        $response->assertInertia(fn (Assert $page) => $page
            ->component('crm/reports/index')
            ->where('filters.user_id', (string) $agentNoData->id)
            ->where('leads.total', 0)
            ->where('pipeline.open', [])
            ->where('employee_performance.0.user_id', $agentNoData->id)
            ->where('employee_performance.0.assigned_cohort', 0)
            ->where('employee_performance.0.activities_performed', 0)
            ->where('employee_performance.0.opportunities_won', 0)
        );
    }
}
