<?php

namespace Tests\Feature\Reports;

use App\Models\OrganizationalUnit;
use App\Models\Project;
use App\Models\Task;
use App\Models\TaskStatusHistory;
use App\Reports\Definitions\TaskCompletionReport;
use App\Reports\ReportContext;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\InteractsWithAccessControl;
use Tests\TestCase;

class TaskCompletionReportTest extends TestCase
{
    use InteractsWithAccessControl;
    use RefreshDatabase;

    public function test_task_completion_report_generates_three_summary_cards_and_detailed_sections(): void
    {
        $viewer = $this->userWithPermissions([
            'reports.view',
            'tasks.view',
            'projects.view',
            'organizational_units.view',
        ]);

        $unit = OrganizationalUnit::factory()->create(['name' => 'Backend Development']);

        $project = Project::factory()->create([
            'project_number' => 'PRJ-301',
            'name' => 'API Gateway Refactoring',
            'status' => 'in_progress',
            'organizational_unit_id' => $unit->id,
            'owner_user_id' => $viewer->id,
            'lead_user_id' => $viewer->id,
            'start_date' => '2026-11-01',
            'planned_end_date' => '2026-11-30',
        ]);

        // Task 1: Completed On Time
        $t1 = Task::factory()->create([
            'project_id' => $project->id,
            'organizational_unit_id' => $unit->id,
            'assignee_user_id' => $viewer->id,
            'title' => 'Define Gateway Routes',
            'status' => 'completed',
            'due_date' => '2026-11-18',
            'original_due_date' => '2026-11-18',
            'completed_at' => '2026-11-17 16:00:00',
        ]);

        // Task 2: Completed Late (Approved Extension but past original)
        $t2 = Task::factory()->create([
            'project_id' => $project->id,
            'organizational_unit_id' => $unit->id,
            'assignee_user_id' => $viewer->id,
            'title' => 'Implement Rate Limiting',
            'status' => 'completed',
            'due_date' => '2026-11-19',
            'original_due_date' => '2026-11-15',
            'completed_at' => '2026-11-20 10:00:00', // late by 1 day
            'delay_reason' => 'Redis configuration complexity',
        ]);

        // Task 3: Still Open and Overdue
        $t3 = Task::factory()->create([
            'project_id' => $project->id,
            'organizational_unit_id' => $unit->id,
            'assignee_user_id' => $viewer->id,
            'title' => 'SSL Termination Setup',
            'status' => 'in_progress',
            'due_date' => '2026-11-14', // overdue
            'delay_reason' => 'Waiting on certificate authority issuance',
        ]);

        // Task 4: Blocked Task
        $t4 = Task::factory()->create([
            'project_id' => $project->id,
            'organizational_unit_id' => $unit->id,
            'assignee_user_id' => $viewer->id,
            'title' => 'Load Balancer Integration',
            'status' => 'blocked',
            'due_date' => '2026-11-20',
            'delay_reason' => 'Network team firewall port dependency',
        ]);

        // Task Status History with a review return (rework)
        TaskStatusHistory::create([
            'task_id' => $t2->id,
            'from_status' => 'review',
            'to_status' => 'in_progress',
            'decision' => 'returned',
            'reason' => 'Token bucket algorithm needs unit tests',
            'changed_by' => $viewer->id,
        ]);
        TaskStatusHistory::create([
            'task_id' => $t2->id,
            'from_status' => 'review',
            'to_status' => 'completed',
            'decision' => 'approved',
            'reason' => 'Unit tests approved',
            'changed_by' => $viewer->id,
        ]);

        $report = new TaskCompletionReport;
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

        // 1. Verify exactly 3 compact KPI cards
        $this->assertCount(3, $data['cards']);
        $cardsByLabel = collect($data['cards'])->keyBy('label');

        $this->assertTrue($cardsByLabel->has('Completion rate'));
        $this->assertEquals('50%', $cardsByLabel['Completion rate']['value']); // 2 completed of 4 due

        $this->assertTrue($cardsByLabel->has('Completed on time'));
        $this->assertEquals('50%', $cardsByLabel['Completed on time']['value']); // 1 of 2 completed on time

        $this->assertTrue($cardsByLabel->has('Completed on original deadline'));
        $this->assertEquals('50%', $cardsByLabel['Completed on original deadline']['value']); // 1 of 2 completed on original deadline

        // 2. Verify Sections exist
        $sectionTitles = collect($data['sections'])->pluck('title')->all();
        $this->assertContains('By assignee', $sectionTitles);
        $this->assertContains('By project', $sectionTitles);
        $this->assertContains('Task delay root-causes and rework analysis', $sectionTitles);
        $this->assertContains('Common delay reasons and frequency', $sectionTitles);
        $this->assertContains('Tasks requiring attention', $sectionTitles);
        $this->assertContains('Completed late', $sectionTitles);
        $this->assertContains('Still open and overdue', $sectionTitles);

        // 3. Verify columns in By Assignee
        $assigneeSection = collect($data['sections'])->firstWhere('title', 'By assignee');
        $this->assertNotNull($assigneeSection);
        $assigneeColumns = collect($assigneeSection['columns'])->pluck('key')->all();
        $expectedColumns = [
            'name', 'total', 'completed', 'on_time', 'late', 'open',
            'overdue', 'completion', 'punctuality', 'avg_delay',
        ];
        foreach ($expectedColumns as $col) {
            $this->assertContains($col, $assigneeColumns);
        }
        $this->assertCount(10, $assigneeSection['columns']);

        // 4. Verify columns in By Project
        $projectSection = collect($data['sections'])->firstWhere('title', 'By project');
        $this->assertNotNull($projectSection);
        $projectColumns = collect($projectSection['columns'])->pluck('key')->all();
        foreach ($expectedColumns as $col) {
            $this->assertContains($col, $projectColumns);
        }
        $this->assertCount(10, $projectSection['columns']);

        // 5. Verify Charts exist
        $chartTitles = collect($data['charts'])->pluck('title')->all();
        $this->assertContains('Task delivery lifecycle overview', $chartTitles);
        $this->assertContains('Completed vs open work distribution', $chartTitles);
    }

    public function test_task_completion_report_filters_by_project_and_user(): void
    {
        $viewer = $this->userWithPermissions([
            'reports.view',
            'tasks.view',
            'projects.view',
        ]);

        $project1 = Project::factory()->create([
            'project_number' => 'PRJ-401',
            'name' => 'Project Alpha',
            'status' => 'in_progress',
            'owner_user_id' => $viewer->id,
            'lead_user_id' => $viewer->id,
            'start_date' => '2026-11-01',
            'planned_end_date' => '2026-11-30',
        ]);

        $project2 = Project::factory()->create([
            'project_number' => 'PRJ-402',
            'name' => 'Project Beta',
            'status' => 'in_progress',
            'owner_user_id' => $viewer->id,
            'lead_user_id' => $viewer->id,
            'start_date' => '2026-11-01',
            'planned_end_date' => '2026-11-30',
        ]);

        Task::factory()->create([
            'project_id' => $project1->id,
            'assignee_user_id' => $viewer->id,
            'title' => 'Alpha Task 1',
            'status' => 'completed',
            'due_date' => '2026-11-10',
            'completed_at' => '2026-11-09 12:00:00',
        ]);

        Task::factory()->create([
            'project_id' => $project2->id,
            'assignee_user_id' => $viewer->id,
            'title' => 'Beta Task 1',
            'status' => 'in_progress',
            'due_date' => '2026-11-15',
        ]);

        $report = new TaskCompletionReport;
        $ctx = new ReportContext(
            user: $viewer,
            today: CarbonImmutable::parse('2026-11-20'),
            preset: 'this_month',
            from: CarbonImmutable::parse('2026-11-01'),
            to: CarbonImmutable::parse('2026-11-30'),
            unitId: null,
            unitIds: null,
            projectId: $project1->id,
            userId: null,
            limit: 50,
        );

        $result = $report->run($ctx);
        $data = $result->toArray();

        $cardsByLabel = collect($data['cards'])->keyBy('label');
        $this->assertEquals('100%', $cardsByLabel['Completion rate']['value']);
    }

    public function test_task_completion_report_handles_empty_dataset_gracefully(): void
    {
        $viewer = $this->userWithPermissions([
            'reports.view',
            'tasks.view',
        ]);

        $report = new TaskCompletionReport;
        $ctx = new ReportContext(
            user: $viewer,
            today: CarbonImmutable::parse('2026-11-20'),
            preset: 'this_month',
            from: CarbonImmutable::parse('2026-11-01'),
            to: CarbonImmutable::parse('2026-11-30'),
            unitId: null,
            unitIds: null,
            projectId: 99999, // non-existent project
            userId: null,
            limit: 50,
        );

        $result = $report->run($ctx);
        $data = $result->toArray();

        $this->assertCount(3, $data['cards']);
        $cardsByLabel = collect($data['cards'])->keyBy('label');
        $this->assertEquals('0%', $cardsByLabel['Completion rate']['value']);
        $this->assertEquals('0%', $cardsByLabel['Completed on time']['value']);
        $this->assertEquals('0%', $cardsByLabel['Completed on original deadline']['value']);
    }
}
