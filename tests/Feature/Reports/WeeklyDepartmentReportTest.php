<?php

namespace Tests\Feature\Reports;

use App\Models\Meeting;
use App\Models\OrganizationalUnit;
use App\Models\Task;
use App\Models\Ticket;
use App\Models\WeeklyCommitment;
use App\Models\WeeklyPlan;
use App\Reports\Definitions\WeeklyDepartmentReport;
use App\Reports\ReportContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\InteractsWithAccessControl;
use Tests\TestCase;

class WeeklyDepartmentReportTest extends TestCase
{
    use InteractsWithAccessControl;
    use RefreshDatabase;

    public function test_weekly_department_report_generates_exactly_three_summary_cards_and_detailed_sections(): void
    {
        $viewer = $this->userWithPermissions([
            'reports.view',
            'tasks.view',
            'tickets.view',
            'meetings.view',
            'weekly_plans.view',
            'organizational_units.view',
        ]);

        $unitA = OrganizationalUnit::factory()->create(['name' => 'Engineering']);
        $unitB = OrganizationalUnit::factory()->create(['name' => 'Operations']);

        // Tasks in week for Unit A
        Task::factory()->create([
            'organizational_unit_id' => $unitA->id,
            'title' => 'Feature Implementation',
            'due_date' => '2026-11-18',
            'status' => 'completed',
            'completed_at' => '2026-11-18 15:00:00',
        ]);
        Task::factory()->create([
            'organizational_unit_id' => $unitA->id,
            'title' => 'Overdue Bug',
            'due_date' => '2026-11-10',
            'status' => 'in_progress',
            'priority' => 'critical',
        ]);

        // Tickets in week for Unit A
        Ticket::factory()->create([
            'organizational_unit_id' => $unitA->id,
            'title' => 'Server Outage',
            'reported_on' => '2026-11-17',
            'status' => 'new',
            'priority' => 'critical',
            'severity' => 'critical',
        ]);

        // Weekly Plan & Commitments for Unit B
        $plan = WeeklyPlan::factory()->create([
            'organizational_unit_id' => $unitB->id,
            'period_start' => '2026-11-16',
            'period_end' => '2026-11-22',
        ]);
        WeeklyCommitment::create([
            'weekly_plan_id' => $plan->id,
            'title' => 'Deliver SOP Audit',
            'status' => 'approved',
            'due_date' => '2026-11-20',
        ]);
        WeeklyCommitment::create([
            'weekly_plan_id' => $plan->id,
            'title' => 'Data Cleanup',
            'status' => 'missed',
            'due_date' => '2026-11-20',
        ]);

        // Meeting in week for Unit B
        Meeting::factory()->create([
            'organizational_unit_id' => $unitB->id,
            'title' => 'Weekly Sync',
            'starts_at' => '2026-11-19 10:00:00',
            'ends_at' => '2026-11-19 11:00:00',
            'status' => 'completed',
        ]);

        $report = new WeeklyDepartmentReport;
        $ctx = ReportContext::make($viewer, $report, [
            'preset' => 'custom',
            'from' => '2026-11-16',
            'to' => '2026-11-22',
        ], 100);

        $result = $report->run($ctx);
        $payload = $result->toArray();

        // 1. STRICT REQUIREMENT: Maximum THREE KPI cards!
        $this->assertCount(3, $payload['cards'], 'Weekly Department Report must strictly contain exactly 3 summary cards.');
        $cardLabels = array_column($payload['cards'], 'label');
        $this->assertSame(['Departments with activity', 'Weekly commitment delivery', 'Meetings held'], $cardLabels);

        $activeDeptsCard = collect($payload['cards'])->firstWhere('label', 'Departments with activity');
        $this->assertSame(2, $activeDeptsCard['value']);

        $deliveryCard = collect($payload['cards'])->firstWhere('label', 'Weekly commitment delivery');
        $this->assertSame('50%', $deliveryCard['value']);

        $meetingsCard = collect($payload['cards'])->firstWhere('label', 'Meetings held');
        $this->assertSame(1, $meetingsCard['value']);

        // 2. Main Department Performance Table
        $sectionTitles = array_column($payload['sections'], 'title');
        $this->assertContains('Department performance comparison', $sectionTitles);
        $this->assertNotContains('Weekly tasks overview', $sectionTitles);
        $this->assertNotContains('Weekly tickets & service desk overview', $sectionTitles);
        $this->assertContains('Weekly commitment performance by department', $sectionTitles);
        $this->assertContains('Department task completion and timeliness', $sectionTitles);
        $this->assertContains('Department service desk & ticket SLA performance', $sectionTitles);
        $this->assertContains('Department meeting execution & action items', $sectionTitles);

        // 3. Analytics Charts
        $this->assertNotEmpty($payload['charts']);
        $chartTitles = array_column($payload['charts'], 'title');
        $this->assertContains('Tasks completed by department', $chartTitles);
        $this->assertContains('Weekly commitment delivery by department (%)', $chartTitles);
    }
}
