<?php

namespace Tests\Feature\Reports;

use App\Models\OrganizationalUnit;
use App\Models\Project;
use App\Models\ProjectMilestone;
use App\Models\ProjectRisk;
use App\Models\ProjectScopeChange;
use App\Models\Task;
use App\Models\Ticket;
use App\Reports\Definitions\WeeklyProjectReport;
use App\Reports\ReportContext;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\InteractsWithAccessControl;
use Tests\TestCase;

class WeeklyProjectReportTest extends TestCase
{
    use InteractsWithAccessControl;
    use RefreshDatabase;

    public function test_weekly_project_report_generates_five_summary_cards_and_detailed_sections(): void
    {
        $viewer = $this->userWithPermissions([
            'reports.view',
            'projects.view',
            'tasks.view',
            'tickets.view',
            'organizational_units.view',
        ]);

        $unit = OrganizationalUnit::factory()->create(['name' => 'Software Engineering']);

        $projA = Project::factory()->create([
            'project_number' => 'PRJ-101',
            'name' => 'Mobile ERP Client',
            'status' => 'in_progress',
            'organizational_unit_id' => $unit->id,
            'owner_user_id' => $viewer->id,
            'lead_user_id' => $viewer->id,
            'start_date' => '2026-11-01',
            'planned_end_date' => '2026-11-30',
            'original_planned_end_date' => '2026-11-30',
        ]);

        $projB = Project::factory()->create([
            'project_number' => 'PRJ-102',
            'name' => 'Core Infrastructure Migration',
            'status' => 'in_progress',
            'organizational_unit_id' => $unit->id,
            'owner_user_id' => $viewer->id,
            'lead_user_id' => $viewer->id,
            'start_date' => '2026-10-01',
            'planned_end_date' => '2026-11-10', // past planned end date => At risk
            'original_planned_end_date' => '2026-10-25', // schedule slip
        ]);

        // Tasks in Period for Proj A
        Task::factory()->create([
            'project_id' => $projA->id,
            'title' => 'Setup CI Pipeline',
            'status' => 'completed',
            'due_date' => '2026-11-18',
            'completed_at' => '2026-11-18 14:00:00',
            'progress_weight' => 2,
        ]);
        Task::factory()->create([
            'project_id' => $projA->id,
            'title' => 'Design API Schema',
            'status' => 'in_progress',
            'due_date' => '2026-11-28',
            'progress_weight' => 3,
        ]);

        // Overdue & Blocked tasks for Proj B
        Task::factory()->create([
            'project_id' => $projB->id,
            'title' => 'Migrate Auth Database',
            'status' => 'in_progress',
            'due_date' => '2026-11-10', // overdue
            'delay_reason' => 'Waiting for DB credentials',
            'progress_weight' => 5,
        ]);
        Task::factory()->create([
            'project_id' => $projB->id,
            'title' => 'Storage Volume Allocation',
            'status' => 'blocked',
            'due_date' => '2026-11-25',
            'delay_reason' => 'Storage cluster quota reached',
            'progress_weight' => 2,
        ]);

        // Milestones
        ProjectMilestone::create([
            'project_id' => $projA->id,
            'title' => 'Architecture Sign-off',
            'due_date' => '2026-11-15',
            'status' => 'completed',
            'completed_at' => '2026-11-15 12:00:00',
        ]);
        ProjectMilestone::create([
            'project_id' => $projB->id,
            'title' => 'Staging DB Cutover',
            'due_date' => '2026-11-12', // overdue milestone
            'status' => 'in_progress',
        ]);

        // Risks
        ProjectRisk::create([
            'project_id' => $projB->id,
            'title' => 'Data loss risk during migration',
            'category' => 'Technical',
            'probability' => 4,
            'impact' => 5, // 4 * 5 = 20 >= 15 => high risk
            'status' => 'open',
            'owner_user_id' => $viewer->id,
            'target_resolution_date' => '2026-11-15', // overdue mitigation
        ]);

        // Scope Changes
        ProjectScopeChange::create([
            'project_id' => $projB->id,
            'title' => 'Include Legacy Analytics Tables',
            'description' => 'Business requested historical reports migration',
            'status' => 'pending',
            'requested_by' => $viewer->id,
            'requested_planned_end_date' => '2026-12-15',
            'schedule_impact' => '+14 days',
            'budget_impact' => 5000,
        ]);

        // Ticket
        Ticket::factory()->create([
            'project_id' => $projB->id,
            'title' => 'Database timeout error',
            'status' => 'in_progress',
            'priority' => 'critical',
            'severity' => 'critical',
            'reported_on' => '2026-11-17',
        ]);

        $report = new WeeklyProjectReport;
        $ctx = new ReportContext(
            user: $viewer,
            today: CarbonImmutable::parse('2026-11-20'),
            preset: 'custom',
            from: CarbonImmutable::parse('2026-11-16'),
            to: CarbonImmutable::parse('2026-11-22'),
            unitId: null,
            unitIds: null,
            projectId: null,
            userId: null,
            limit: 50,
        );

        $result = $report->run($ctx);
        $data = $result->toArray();

        // 1. Verify exactly 5 KPI cards
        $this->assertCount(5, $data['cards']);
        $cardsByLabel = collect($data['cards'])->keyBy('label');

        $this->assertTrue($cardsByLabel->has('Projects in report'));
        $this->assertEquals(2, $cardsByLabel['Projects in report']['value']);

        $this->assertTrue($cardsByLabel->has('Projects at risk'));
        $this->assertGreaterThanOrEqual(1, $cardsByLabel['Projects at risk']['value']);
        $this->assertEquals('bad', $cardsByLabel['Projects at risk']['tone']);

        $this->assertTrue($cardsByLabel->has('Tasks completed in period'));
        $this->assertEquals(1, $cardsByLabel['Tasks completed in period']['value']);

        $this->assertTrue($cardsByLabel->has('Overdue tasks'));
        $this->assertGreaterThanOrEqual(1, $cardsByLabel['Overdue tasks']['value']);

        $this->assertTrue($cardsByLabel->has('Overdue milestones'));
        $this->assertGreaterThanOrEqual(1, $cardsByLabel['Overdue milestones']['value']);
        $this->assertEquals('bad', $cardsByLabel['Overdue milestones']['tone']);

        // 2. Verify Sections exist and have correct titles
        $sectionTitles = collect($data['sections'])->pluck('title')->all();
        $this->assertContains('Projects', $sectionTitles);
        $this->assertContains('Milestone progress and schedule status', $sectionTitles);
        $this->assertContains('Project risk register and mitigations', $sectionTitles);
        $this->assertContains('Project scope change requests and impact', $sectionTitles);
        $this->assertContains('Task delay root-causes and blockers', $sectionTitles);
        $this->assertContains('Projects requiring immediate intervention', $sectionTitles);

        // 3. Verify 17 columns in Main Project Section
        $mainSection = collect($data['sections'])->firstWhere('title', 'Projects');
        $this->assertNotNull($mainSection);
        $columnKeys = collect($mainSection['columns'])->pluck('key')->all();
        $expectedColumns = [
            'project', 'unit', 'status', 'lead', 'health', 'progress', 'tasks',
            'done_period', 'overdue', 'blocked', 'milestones', 'milestones_overdue',
            'tickets', 'risks', 'scope', 'planned_end', 'slip',
        ];
        foreach ($expectedColumns as $col) {
            $this->assertContains($col, $columnKeys, "Missing expected column [{$col}] in Projects table");
        }
        $this->assertCount(17, $mainSection['columns']);

        // 4. Verify charts exist
        $chartTitles = collect($data['charts'])->pluck('title')->all();
        $this->assertContains('Projects by status', $chartTitles);
        $this->assertContains('Project health breakdown', $chartTitles);
    }

    public function test_weekly_project_report_filters_by_project_id(): void
    {
        $viewer = $this->userWithPermissions([
            'reports.view',
            'projects.view',
            'tasks.view',
        ]);

        $proj1 = Project::factory()->create([
            'project_number' => 'PRJ-201',
            'name' => 'Project Alpha',
            'status' => 'in_progress',
            'owner_user_id' => $viewer->id,
            'lead_user_id' => $viewer->id,
            'start_date' => '2026-11-01',
            'planned_end_date' => '2026-11-30',
        ]);

        $proj2 = Project::factory()->create([
            'project_number' => 'PRJ-202',
            'name' => 'Project Beta',
            'status' => 'in_progress',
            'owner_user_id' => $viewer->id,
            'lead_user_id' => $viewer->id,
            'start_date' => '2026-11-01',
            'planned_end_date' => '2026-11-30',
        ]);

        $report = new WeeklyProjectReport;
        $ctx = new ReportContext(
            user: $viewer,
            today: CarbonImmutable::parse('2026-11-20'),
            preset: 'this_week',
            from: CarbonImmutable::parse('2026-11-16'),
            to: CarbonImmutable::parse('2026-11-22'),
            unitId: null,
            unitIds: null,
            projectId: $proj1->id,
            userId: null,
            limit: 50,
        );

        $result = $report->run($ctx);
        $data = $result->toArray();

        $cardsByLabel = collect($data['cards'])->keyBy('label');
        $this->assertEquals(1, $cardsByLabel['Projects in report']['value']);
    }

    public function test_weekly_project_report_handles_empty_dataset_gracefully(): void
    {
        $viewer = $this->userWithPermissions([
            'reports.view',
            'projects.view',
        ]);

        $report = new WeeklyProjectReport;
        $ctx = new ReportContext(
            user: $viewer,
            today: CarbonImmutable::parse('2026-11-20'),
            preset: 'this_week',
            from: CarbonImmutable::parse('2026-11-16'),
            to: CarbonImmutable::parse('2026-11-22'),
            unitId: null,
            unitIds: null,
            projectId: 99999, // non-existent project
            userId: null,
            limit: 50,
        );

        $result = $report->run($ctx);
        $data = $result->toArray();

        $this->assertCount(5, $data['cards']);
        $cardsByLabel = collect($data['cards'])->keyBy('label');
        $this->assertEquals(0, $cardsByLabel['Projects in report']['value']);
        $this->assertEquals(0, $cardsByLabel['Projects at risk']['value']);
        $this->assertEquals(0, $cardsByLabel['Tasks completed in period']['value']);
        $this->assertEquals(0, $cardsByLabel['Overdue tasks']['value']);
        $this->assertEquals(0, $cardsByLabel['Overdue milestones']['value']);
    }
}
