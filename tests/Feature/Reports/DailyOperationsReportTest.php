<?php

namespace Tests\Feature\Reports;

use App\Models\OrganizationalUnit;
use App\Models\Task;
use App\Models\Ticket;
use App\Models\Meeting;
use App\Models\WeeklyPlan;
use App\Models\WeeklyCommitment;
use App\Models\EmployeeProfile;
use App\Models\AttendanceRecord;
use App\Models\LeaveRequest;
use App\Models\LeaveType;
use App\Reports\Definitions\DailyOperationsReport;
use App\Reports\ReportContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\InteractsWithAccessControl;
use Tests\TestCase;

class DailyOperationsReportTest extends TestCase
{
    use InteractsWithAccessControl;
    use RefreshDatabase;

    public function test_daily_operations_report_calculates_task_and_ticket_kpis_and_comparisons(): void
    {
        $viewer = $this->userWithPermissions([
            'reports.view',
            'tasks.view',
            'tickets.view',
            'meetings.view',
            'weekly_plans.view',
            'employees.view',
            'attendance.view',
            'leave.view',
            'reports.view_hr',
        ]);

        $unit = OrganizationalUnit::factory()->create(['name' => 'Engineering']);

        // Create tasks
        Task::factory()->create([
            'organizational_unit_id' => $unit->id,
            'title' => 'Task Due Today',
            'due_date' => '2026-11-21',
            'status' => 'in_progress',
            'priority' => 'high',
        ]);
        Task::factory()->create([
            'organizational_unit_id' => $unit->id,
            'title' => 'Task Done Today',
            'due_date' => '2026-11-21',
            'status' => 'completed',
            'completed_at' => '2026-11-21 14:00:00',
        ]);
        Task::factory()->create([
            'organizational_unit_id' => $unit->id,
            'title' => 'Task Done Yesterday',
            'due_date' => '2026-11-20',
            'status' => 'completed',
            'completed_at' => '2026-11-20 11:00:00',
        ]);
        Task::factory()->create([
            'organizational_unit_id' => $unit->id,
            'title' => 'Overdue Task',
            'due_date' => '2026-11-18',
            'status' => 'in_progress',
            'priority' => 'critical',
        ]);

        // Create tickets
        Ticket::factory()->create([
            'organizational_unit_id' => $unit->id,
            'title' => 'Ticket Opened Today',
            'reported_on' => '2026-11-21',
            'status' => 'new',
            'priority' => 'critical',
            'severity' => 'critical',
        ]);
        Ticket::factory()->create([
            'organizational_unit_id' => $unit->id,
            'title' => 'Ticket Resolved Today',
            'reported_on' => '2026-11-20',
            'status' => 'resolved',
            'resolved_at' => '2026-11-21 16:30:00',
            'priority' => 'medium',
            'severity' => 'medium',
        ]);

        $report = new DailyOperationsReport;
        $ctx = ReportContext::make($viewer, $report, ['date' => '2026-11-21'], 100);
        $result = $report->run($ctx);
        $payload = $result->toArray();

        // Cards check
        $cards = collect($payload['cards']);
        $dueCard = $cards->firstWhere('label', 'Tasks due today');
        $this->assertNotNull($dueCard);
        $this->assertSame(1, $dueCard['value']);

        $doneCard = $cards->firstWhere('label', 'Tasks completed today');
        $this->assertNotNull($doneCard);
        $this->assertSame(1, $doneCard['value']);
        $this->assertSame('1', $doneCard['comparison']['previous']);
        $this->assertSame('0', $doneCard['comparison']['difference']);

        $overdueCard = $cards->firstWhere('label', 'Overdue tasks');
        $this->assertNotNull($overdueCard);
        $this->assertSame(1, $overdueCard['value']);

        $ticketsReceivedCard = $cards->firstWhere('label', 'Tickets received today');
        $this->assertNotNull($ticketsReceivedCard);
        $this->assertSame(1, $ticketsReceivedCard['value']);

        $ticketsResolvedCard = $cards->firstWhere('label', 'Tickets resolved today');
        $this->assertNotNull($ticketsResolvedCard);
        $this->assertSame(1, $ticketsResolvedCard['value']);

        // Check charts
        $this->assertNotEmpty($payload['charts']);
        $chartTitles = array_column($payload['charts'], 'title');
        $this->assertContains('Daily task status distribution', $chartTitles);
        $this->assertContains('Task completion performance', $chartTitles);
        $this->assertContains('Ticket status distribution', $chartTitles);

        // Check sections
        $sectionTitles = array_column($payload['sections'], 'title');
        $this->assertContains('Tasks due on this day', $sectionTitles);
        $this->assertContains('Tasks completed on this day', $sectionTitles);
        $this->assertContains('Overdue tasks', $sectionTitles);
        $this->assertContains('Tickets reported on this day', $sectionTitles);
        $this->assertContains('Open high-priority tickets', $sectionTitles);
        $this->assertContains('Department-level daily operational summary', $sectionTitles);
    }
}
