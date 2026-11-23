<?php

namespace Tests\Feature\Reports;

use App\Models\OrganizationalUnit;
use App\Models\Project;
use App\Models\ProjectDeliverable;
use App\Models\ProjectMilestone;
use App\Models\ProjectRisk;
use App\Models\ProjectScopeChange;
use App\Models\Task;
use App\Reports\Definitions\ProjectMilestoneReport;
use App\Reports\ReportContext;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\InteractsWithAccessControl;
use Tests\TestCase;

class ProjectMilestoneReportTest extends TestCase
{
    use InteractsWithAccessControl;
    use RefreshDatabase;

    public function test_project_milestone_report_generates_all_cards_charts_and_sections(): void
    {
        $viewer = $this->userWithPermissions([
            'reports.view',
            'reports.export',
            'projects.view',
            'tasks.view',
            'organizational_units.view',
            'employees.view',
        ]);

        $unit = OrganizationalUnit::factory()->create(['name' => 'Technology Solutions']);

        $project = Project::factory()->create([
            'project_number' => 'PRJ-201',
            'name' => 'ERP Milestone Overhaul',
            'status' => 'in_progress',
            'priority' => 'high',
            'organizational_unit_id' => $unit->id,
            'owner_user_id' => $viewer->id,
            'lead_user_id' => $viewer->id,
            'start_date' => '2026-10-01',
            'planned_end_date' => '2026-12-31',
        ]);

        // Milestone 1: Completed on time
        $m1 = ProjectMilestone::create([
            'project_id' => $project->id,
            'title' => 'Architecture Sign-off',
            'status' => 'completed',
            'due_date' => '2026-10-15',
            'completed_at' => '2026-10-14 10:00:00',
            'sort_order' => 1,
        ]);

        // Milestone 2: Completed late
        $m2 = ProjectMilestone::create([
            'project_id' => $project->id,
            'title' => 'Database Schema Migration',
            'status' => 'completed',
            'due_date' => '2026-10-25',
            'completed_at' => '2026-10-30 16:00:00',
            'sort_order' => 2,
        ]);

        // Milestone 3: Overdue
        $m3 = ProjectMilestone::create([
            'project_id' => $project->id,
            'title' => 'Core API Development',
            'status' => 'in_progress',
            'due_date' => '2026-11-10', // past today (2026-11-22)
            'completed_at' => null,
            'sort_order' => 3,
        ]);

        // Milestone 4: Due soon
        $m4 = ProjectMilestone::create([
            'project_id' => $project->id,
            'title' => 'Integration Gateway',
            'status' => 'pending',
            'due_date' => '2026-11-25', // within 7 days
            'completed_at' => null,
            'sort_order' => 4,
        ]);

        // Milestone 5: Upcoming
        $m5 = ProjectMilestone::create([
            'project_id' => $project->id,
            'title' => 'User Acceptance Testing',
            'status' => 'pending',
            'due_date' => '2026-12-20',
            'completed_at' => null,
            'sort_order' => 5,
        ]);

        // Linked Tasks
        Task::factory()->create([
            'project_id' => $project->id,
            'milestone_id' => $m3->id,
            'title' => 'Build OAuth module',
            'status' => 'in_progress',
            'due_date' => '2026-11-08',
            'delay_reason' => 'Vendor API latency',
        ]);

        // Linked Deliverable
        ProjectDeliverable::create([
            'project_id' => $project->id,
            'milestone_id' => $m3->id,
            'title' => 'API Specification Document',
            'status' => 'pending',
            'due_date' => '2026-11-09',
        ]);

        // Project Risk
        ProjectRisk::create([
            'project_id' => $project->id,
            'title' => 'Resource contention during peak sprint',
            'probability' => 4,
            'impact' => 4, // 4 x 4 = 16 >= 15 High Risk
            'status' => 'open',
            'target_resolution_date' => '2026-11-15',
        ]);

        // Scope Change
        ProjectScopeChange::create([
            'project_id' => $project->id,
            'title' => 'Add Advanced Analytics Module',
            'description' => 'Business needs advanced analytics.',
            'status' => 'approved',
            'requested_by' => $viewer->id,
            'schedule_impact' => '10 days added',
        ]);

        $report = new ProjectMilestoneReport;
        $ctx = new ReportContext(
            user: $viewer,
            today: CarbonImmutable::parse('2026-11-22'),
            preset: 'all',
            from: null,
            to: null,
            unitId: null,
            unitIds: null,
            projectId: null,
            userId: null,
            limit: 500
        );

        $result = $report->run($ctx);
        $payload = $result->toArray();

        // 1. Verify KPI cards
        $cardLabels = array_column($payload['cards'], 'label');

        // Preserved 6 cards
        $this->assertContains('Milestones', $cardLabels);
        $this->assertContains('Overdue', $cardLabels);
        $this->assertContains('Due soon', $cardLabels);
        $this->assertContains('Upcoming', $cardLabels);
        $this->assertContains('Completed on time', $cardLabels);
        $this->assertContains('Completed late', $cardLabels);

        // Additional Milestone Progress cards
        $this->assertContains('Milestones In Progress', $cardLabels);
        $this->assertContains('Pending Milestones', $cardLabels);
        $this->assertContains('Blocked Milestones', $cardLabels);
        $this->assertContains('Milestone Completion Rate (%)', $cardLabels);

        // Additional Milestone Performance cards
        $this->assertContains('Average Milestone Delay (Days)', $cardLabels);
        $this->assertContains('On-Time Completion Rate (%)', $cardLabels);
        $this->assertContains('Delayed Milestones', $cardLabels);
        $this->assertContains('Milestones Without Linked Tasks', $cardLabels);
        $this->assertContains('Milestones Without Deliverables', $cardLabels);

        // Additional Project Accountability cards
        $this->assertContains('Projects With Overdue Milestones', $cardLabels);
        $this->assertContains('Projects With Upcoming Milestones', $cardLabels);
        $this->assertContains('Projects With Completed Milestones', $cardLabels);
        $this->assertContains('Projects At Risk', $cardLabels);

        // Verify values
        $cardValues = array_combine($cardLabels, array_column($payload['cards'], 'value'));
        $this->assertSame(5, $cardValues['Milestones']);
        $this->assertSame(1, $cardValues['Overdue']);
        $this->assertSame(1, $cardValues['Due soon']);
        $this->assertSame(1, $cardValues['Upcoming']);
        $this->assertSame(1, $cardValues['Completed late']);
        $this->assertSame(2, $cardValues['Delayed Milestones']); // 1 overdue + 1 completed late
        $this->assertSame(1, $cardValues['Projects With Overdue Milestones']);
        $this->assertSame(1, $cardValues['Projects At Risk']);

        // 2. Verify Charts
        $chartTitles = array_column($payload['charts'], 'title');
        $this->assertContains('Milestone Status Distribution', $chartTitles);
        $this->assertContains('Monthly Milestone Completion Trend', $chartTitles);
        $this->assertContains('Milestone Deadline Trend', $chartTitles);
        $this->assertContains('Project Milestone Performance', $chartTitles);

        // 3. Verify Sections
        $sectionTitles = array_column($payload['sections'], 'title');
        $this->assertSame('Milestones', $sectionTitles[0]);
        $this->assertSame('Milestone Task & Deliverable Performance', $sectionTitles[1]);
        $this->assertSame('Milestone Dependency Analysis', $sectionTitles[2]);
        $this->assertSame('Project Milestone Risk Analysis', $sectionTitles[3]);
        $this->assertSame('Project Lead Performance', $sectionTitles[4]);
        $this->assertSame('Milestone Delay Analysis', $sectionTitles[5]);

        // Verify Section 0 columns preserve all 10 original columns
        $section0Cols = array_column($payload['sections'][0]['columns'], 'key');
        $expectedCols = ['project', 'title', 'lead', 'due', 'status', 'outcome', 'completed', 'days', 'deliverables', 'tasks'];
        foreach ($expectedCols as $col) {
            $this->assertContains($col, $section0Cols, "Column {$col} missing from Milestones section");
        }
        // And optional columns
        $this->assertContains('priority', $section0Cols);
        $this->assertContains('progress', $section0Cols);
        $this->assertContains('delay_days', $section0Cols);
        $this->assertContains('risk_status', $section0Cols);
        $this->assertContains('dependency_status', $section0Cols);

        // Section 2 (Dependency Analysis) should have sequence dependencies
        $this->assertGreaterThanOrEqual(1, $payload['sections'][2]['rowCount']);

        // Section 3 (Project Milestone Risk Analysis)
        $this->assertSame(1, $payload['sections'][3]['rowCount']);

        // Section 4 (Project Lead Performance)
        $this->assertSame(1, $payload['sections'][4]['rowCount']);

        // Section 5 (Milestone Delay Analysis)
        $this->assertGreaterThanOrEqual(1, $payload['sections'][5]['rowCount']);
    }

    public function test_milestone_filters_apply_correctly(): void
    {
        $viewer = $this->userWithPermissions([
            'reports.view',
            'projects.view',
            'tasks.view',
        ]);

        $project = Project::factory()->create([
            'owner_user_id' => $viewer->id,
            'lead_user_id' => $viewer->id,
        ]);

        ProjectMilestone::create([
            'project_id' => $project->id,
            'title' => 'Alpha Stage',
            'status' => 'completed',
            'due_date' => '2026-10-10',
            'completed_at' => '2026-10-09 12:00:00',
        ]);

        ProjectMilestone::create([
            'project_id' => $project->id,
            'title' => 'Beta Stage',
            'status' => 'pending',
            'due_date' => '2026-11-01',
        ]);

        $report = new ProjectMilestoneReport;

        // Filter by milestone status = completed
        $ctxStatus = new ReportContext(
            user: $viewer,
            today: CarbonImmutable::parse('2026-11-22'),
            preset: 'all',
            from: null,
            to: null,
            unitId: null,
            unitIds: null,
            projectId: null,
            userId: null,
            limit: 500,
            milestoneStatus: 'completed'
        );

        $result = $report->run($ctxStatus);
        $payload = $result->toArray();
        $this->assertSame(1, $payload['sections'][0]['rowCount']);

        // Filter by milestone outcome = overdue
        $ctxOutcome = new ReportContext(
            user: $viewer,
            today: CarbonImmutable::parse('2026-11-22'),
            preset: 'all',
            from: null,
            to: null,
            unitId: null,
            unitIds: null,
            projectId: null,
            userId: null,
            limit: 500,
            milestoneOutcome: 'overdue'
        );

        $resultOutcome = $report->run($ctxOutcome);
        $payloadOutcome = $resultOutcome->toArray();
        $this->assertSame(1, $payloadOutcome['sections'][0]['rowCount']);
    }

    public function test_project_milestone_http_routes_work_smoothly(): void
    {
        $viewer = $this->userWithPermissions([
            'reports.view',
            'reports.export',
            'projects.view',
            'tasks.view',
        ]);

        $project = Project::factory()->create([
            'owner_user_id' => $viewer->id,
            'lead_user_id' => $viewer->id,
        ]);

        ProjectMilestone::create([
            'project_id' => $project->id,
            'title' => 'Test Milestone',
            'status' => 'in_progress',
            'due_date' => '2026-11-30',
        ]);

        $this->actingAs($viewer)
            ->get('/reports/project-milestones')
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->component('reports/show')
                ->has('report')
                ->has('result.cards')
                ->has('result.charts')
                ->has('result.sections')
                ->where('report.key', 'project-milestones')
            );

        $this->actingAs($viewer)
            ->getJson('/reports/project-milestones/data?section=0')
            ->assertOk()
            ->assertJsonStructure([
                'draw',
                'recordsTotal',
                'recordsFiltered',
                'data',
            ]);

        $this->actingAs($viewer)
            ->get('/reports/project-milestones/export')
            ->assertOk()
            ->assertHeader('content-type', 'text/csv; charset=UTF-8');
    }
}
