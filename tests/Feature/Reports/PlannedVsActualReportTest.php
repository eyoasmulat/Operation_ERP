<?php

namespace Tests\Feature\Reports;

use App\Models\OrganizationalUnit;
use App\Models\Project;
use App\Models\ProjectDeliverable;
use App\Models\User;
use App\Models\WeeklyCommitment;
use App\Models\WeeklyPlan;
use App\Reports\Definitions\PlannedVsActualReport;
use App\Reports\ReportContext;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\InteractsWithAccessControl;
use Tests\TestCase;

class PlannedVsActualReportTest extends TestCase
{
    use InteractsWithAccessControl;
    use RefreshDatabase;

    public function test_planned_vs_actual_report_generates_all_thirteen_kpi_cards_and_five_sections(): void
    {
        $viewer = $this->userWithPermissions([
            'reports.view',
            'weekly_plans.view',
            'projects.view',
            'organizational_units.view',
        ]);

        $unit = OrganizationalUnit::factory()->create(['name' => 'Software Engineering']);
        $project = Project::factory()->create([
            'project_number' => 'PRJ-101',
            'name' => 'Omnichannel Platform',
        ]);

        $engineer = User::factory()->create(['name' => 'Alex Turner']);

        // Plan 1 (Earlier week: Nov 03 - Nov 09)
        $plan1 = WeeklyPlan::create([
            'plan_number' => 'WP-2026-45',
            'organizational_unit_id' => $unit->id,
            'project_id' => $project->id,
            'owner_user_id' => $viewer->id,
            'period_start' => '2026-11-03',
            'period_end' => '2026-11-09',
            'status' => 'approved',
        ]);

        // Commitment 0: Original commitment in Plan 1
        $c0 = WeeklyCommitment::create([
            'weekly_plan_id' => $plan1->id,
            'title' => 'Design Payment Gateway Adapter',
            'assignee_user_id' => $engineer->id,
            'due_date' => '2026-11-08',
            'status' => 'carried_over',
            'expected_output' => 'Swagger specs',
            'actual_output' => 'Partial draft',
            'variance_reason' => 'Technical Issues',
        ]);

        // Plan 2 (Active Period: Nov 10 - Nov 16)
        $plan2 = WeeklyPlan::create([
            'plan_number' => 'WP-2026-46',
            'organizational_unit_id' => $unit->id,
            'project_id' => $project->id,
            'owner_user_id' => $viewer->id,
            'period_start' => '2026-11-10',
            'period_end' => '2026-11-16',
            'status' => 'approved',
        ]);

        // Commitment 1: Delivered on time
        $c1 = WeeklyCommitment::create([
            'weekly_plan_id' => $plan2->id,
            'title' => 'Implement User Authentication',
            'assignee_user_id' => $engineer->id,
            'due_date' => '2026-11-12',
            'actual_completed_date' => '2026-11-12',
            'status' => 'completed',
            'expected_output' => 'Auth middleware',
            'actual_output' => 'Auth middleware implemented',
        ]);

        // Commitment 2: Carried from Commitment 0, and carried again (Chronic Carry-Over)
        $c2 = WeeklyCommitment::create([
            'weekly_plan_id' => $plan2->id,
            'title' => 'Design Payment Gateway Adapter - Continuation',
            'assignee_user_id' => $engineer->id,
            'due_date' => '2026-11-15',
            'status' => 'carried_over',
            'carried_from_commitment_id' => $c0->id,
            'variance_reason' => 'Dependency Delays',
        ]);
        $c0->update(['carried_to_commitment_id' => $c2->id]);

        // Commitment 3: Missed commitment
        $c3 = WeeklyCommitment::create([
            'weekly_plan_id' => $plan2->id,
            'title' => 'Setup CI/CD Pipeline for Mobile',
            'assignee_user_id' => $engineer->id,
            'due_date' => '2026-11-14',
            'status' => 'missed',
            'variance_reason' => 'Resource Shortage',
        ]);

        // Project Deliverables for Project
        $d1 = ProjectDeliverable::create([
            'project_id' => $project->id,
            'title' => 'Core Architecture Sign-off',
            'due_date' => '2026-11-11',
            'accepted_at' => '2026-11-11 12:00:00',
            'status' => ProjectDeliverable::ACCEPTED,
        ]);

        $d2 = ProjectDeliverable::create([
            'project_id' => $project->id,
            'title' => 'Security Audit Report',
            'due_date' => '2026-11-18', // overdue on Nov 20
            'status' => ProjectDeliverable::PENDING,
        ]);

        $report = new PlannedVsActualReport;
        $ctx = new ReportContext(
            user: $viewer,
            today: CarbonImmutable::parse('2026-11-20'),
            preset: 'this_month',
            from: CarbonImmutable::parse('2026-11-01'),
            to: CarbonImmutable::parse('2026-11-30'),
            unitId: null,
            unitIds: null,
            projectId: null,
            userId: null,
            limit: 50,
        );

        $result = $report->run($ctx);
        $data = $result->toArray();

        // 1. Verify exactly 13 KPI cards
        $this->assertCount(13, $data['cards']);
        $cardsByLabel = collect($data['cards'])->keyBy('label');

        // Existing 9 cards
        $this->assertTrue($cardsByLabel->has('Commitments planned'));
        $this->assertTrue($cardsByLabel->has('Delivered'));
        $this->assertTrue($cardsByLabel->has('Delivered on time'));
        $this->assertTrue($cardsByLabel->has('Average delay when late'));
        $this->assertTrue($cardsByLabel->has('Missed'));
        $this->assertTrue($cardsByLabel->has('Still open'));
        $this->assertTrue($cardsByLabel->has('Project deliverables due'));
        $this->assertTrue($cardsByLabel->has('Delivered or accepted'));
        $this->assertTrue($cardsByLabel->has('Overdue deliverables'));

        // 4 New Carry-Over cards
        $this->assertTrue($cardsByLabel->has('Carry-Over Rate'));
        $this->assertTrue($cardsByLabel->has('Carried-Over Commitments'));
        $this->assertTrue($cardsByLabel->has('Chronic Carry-Over Items (2+ weeks)'));
        $this->assertTrue($cardsByLabel->has('Missed Commitments Count'));

        $this->assertGreaterThan(0, $cardsByLabel['Carried-Over Commitments']['value']);

        // 2. Verify all 3 charts exist
        $chartTitles = collect($data['charts'])->pluck('title')->all();
        $this->assertContains('Planned versus delivered', $chartTitles);
        $this->assertContains('Weekly Delivery Performance Trend', $chartTitles);
        $this->assertContains('Carry-Over Trend Analysis', $chartTitles);

        // 3. Verify all 5 sections exist
        $sectionTitles = collect($data['sections'])->pluck('title')->all();
        $this->assertContains('Weekly commitments by person', $sectionTitles);
        $this->assertContains('Weekly commitments: planned versus actual', $sectionTitles);
        $this->assertContains('Project deliverables: planned versus actual', $sectionTitles);
        $this->assertContains('Delivery delay root-cause analysis', $sectionTitles);
        $this->assertContains('Commitment carry-over history & tracking', $sectionTitles);

        // 4. Verify columns in Weekly Commitments by Person
        $personSection = collect($data['sections'])->firstWhere('title', 'Weekly commitments by person');
        $personCols = collect($personSection['columns'])->pluck('key')->all();
        $expectedPersonCols = [
            'name', 'planned', 'delivered', 'on_time', 'late', 'missed', 'open', 'rate', 'delay',
            'carried', 'chronic_carried', 'completion_rate', 'on_time_rate', 'avg_delay', 'missed_rate',
        ];
        foreach ($expectedPersonCols as $col) {
            $this->assertContains($col, $personCols);
        }

        // 5. Verify columns in Weekly Commitments Planned vs Actual
        $detailSection = collect($data['sections'])->firstWhere('title', 'Weekly commitments: planned versus actual');
        $detailCols = collect($detailSection['columns'])->pluck('key')->all();
        $expectedDetailCols = [
            'plan', 'title', 'assignee', 'planned', 'actual', 'target', 'completed', 'variance', 'status', 'reason',
            'carry_overs', 'action',
        ];
        foreach ($expectedDetailCols as $col) {
            $this->assertContains($col, $detailCols);
        }

        // 6. Verify columns in Project Deliverables Planned vs Actual
        $projSection = collect($data['sections'])->firstWhere('title', 'Project deliverables: planned versus actual');
        $projCols = collect($projSection['columns'])->pluck('key')->all();
        $expectedProjCols = [
            'project', 'title', 'due', 'status', 'accepted', 'variance', 'flag',
            'planned_count', 'completed_count', 'pending_count', 'overdue_count', 'acceptance_rate', 'delivery_progress', 'avg_delay', 'delivery_health',
        ];
        foreach ($expectedProjCols as $col) {
            $this->assertContains($col, $projCols);
        }

        // 7. Verify columns in Delivery Delay Root-Cause Analysis
        $delaySection = collect($data['sections'])->firstWhere('title', 'Delivery delay root-cause analysis');
        $delayCols = collect($delaySection['columns'])->pluck('key')->all();
        $expectedDelayCols = [
            'commitment_task', 'project', 'assignee', 'planned_date', 'actual_date', 'delay_days', 'variance_reason', 'status',
        ];
        foreach ($expectedDelayCols as $col) {
            $this->assertContains($col, $delayCols);
        }

        // 8. Verify columns in Commitment Carry-Over History
        $carrySection = collect($data['sections'])->firstWhere('title', 'Commitment carry-over history & tracking');
        $carryCols = collect($carrySection['columns'])->pluck('key')->all();
        $expectedCarryCols = [
            'title', 'assignee', 'original_week', 'original_date', 'current_week', 'carry_over_count', 'completion_date', 'delay_days', 'variance_reason', 'status', 'action',
        ];
        foreach ($expectedCarryCols as $col) {
            $this->assertContains($col, $carryCols);
        }
    }

    public function test_planned_vs_actual_report_filters_by_carry_over_status(): void
    {
        $viewer = $this->userWithPermissions([
            'reports.view',
            'weekly_plans.view',
            'projects.view',
        ]);

        $plan = WeeklyPlan::create([
            'plan_number' => 'WP-2026-47',
            'owner_user_id' => $viewer->id,
            'period_start' => '2026-11-17',
            'period_end' => '2026-11-23',
            'status' => 'approved',
        ]);

        WeeklyCommitment::create([
            'weekly_plan_id' => $plan->id,
            'title' => 'Carried task',
            'status' => 'carried_over',
        ]);

        WeeklyCommitment::create([
            'weekly_plan_id' => $plan->id,
            'title' => 'Completed task',
            'status' => 'completed',
        ]);

        $report = new PlannedVsActualReport;
        $ctx = new ReportContext(
            user: $viewer,
            today: CarbonImmutable::parse('2026-11-20'),
            preset: 'all',
            from: null,
            to: null,
            unitId: null,
            unitIds: null,
            projectId: null,
            userId: null,
            limit: 50,
            carryOverStatus: 'carried',
        );

        $result = $report->run($ctx);
        $data = $result->toArray();

        $detailSection = collect($data['sections'])->firstWhere('title', 'Weekly commitments: planned versus actual');
        $this->assertEquals(1, $detailSection['rowCount']);
    }

    public function test_planned_vs_actual_report_controller_endpoint_renders_successfully(): void
    {
        $viewer = $this->userWithPermissions([
            'reports.view',
            'weekly_plans.view',
            'projects.view',
        ]);

        $response = $this->actingAs($viewer)->get(route('reports.show', 'planned-vs-actual'));

        $response->assertOk();
        $response->assertInertia(fn ($page) => $page
            ->component('reports/show')
            ->has('report')
            ->has('options.commitment_statuses')
            ->has('options.carry_over_statuses')
            ->has('options.delivery_healths')
            ->where('report.key', 'planned-vs-actual')
        );
    }
}
