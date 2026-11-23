<?php

namespace Tests\Feature\Reports;

use App\Models\OrganizationalUnit;
use App\Models\Project;
use App\Models\Ticket;
use App\Models\TicketCategory;
use App\Models\TicketEscalationLog;
use App\Models\TicketEscalationRule;
use App\Models\TicketType;
use App\Reports\Definitions\TicketIssueReport;
use App\Reports\ReportContext;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\InteractsWithAccessControl;
use Tests\TestCase;

class TicketIssueReportTest extends TestCase
{
    use InteractsWithAccessControl;
    use RefreshDatabase;

    public function test_ticket_issue_report_generates_five_kpi_cards_and_detailed_tables(): void
    {
        $viewer = $this->userWithPermissions([
            'reports.view',
            'tickets.view',
            'projects.view',
            'organizational_units.view',
        ]);

        $unit = OrganizationalUnit::factory()->create(['name' => 'IT Support Services']);
        $project = Project::factory()->create([
            'project_number' => 'PRJ-501',
            'name' => 'Cloud Migration Phase 2',
        ]);

        $category = TicketCategory::create([
            'name' => 'Network & Connectivity',
            'code' => 'NET',
            'is_active' => true,
        ]);

        $type = TicketType::create([
            'name' => 'Incident',
            'code' => 'INC',
            'kind' => 'issue',
        ]);

        // Ticket 1: Met both response and resolution SLA
        $t1 = Ticket::factory()->create([
            'ticket_number' => 'TCK-1001',
            'title' => 'VPN Gateway Latency',
            'organizational_unit_id' => $unit->id,
            'project_id' => $project->id,
            'ticket_type_id' => $type->id,
            'ticket_category_id' => $category->id,
            'owner_user_id' => $viewer->id,
            'status' => 'resolved',
            'priority' => 'high',
            'severity' => 'high',
            'reported_on' => '2026-11-10',
            'first_response_due_at' => '2026-11-10 14:00:00',
            'first_responded_at' => '2026-11-10 11:30:00', // on time
            'resolution_due_at' => '2026-11-12 18:00:00',
            'resolved_at' => '2026-11-11 15:00:00', // on time
            'sla_breached' => false,
            'sla_paused_seconds' => 3600, // 1 hour pause
        ]);

        // Ticket 2: Breached resolution SLA with escalation
        $t2 = Ticket::factory()->create([
            'ticket_number' => 'TCK-1002',
            'title' => 'DNS Resolution Failure',
            'organizational_unit_id' => $unit->id,
            'project_id' => $project->id,
            'ticket_type_id' => $type->id,
            'ticket_category_id' => $category->id,
            'owner_user_id' => $viewer->id,
            'status' => 'in_progress',
            'priority' => 'critical',
            'severity' => 'critical',
            'reported_on' => '2026-11-12',
            'first_response_due_at' => '2026-11-12 10:00:00',
            'first_responded_at' => '2026-11-12 09:30:00',
            'resolution_due_at' => '2026-11-13 12:00:00', // breached (now is 2026-11-20)
            'resolved_at' => null,
            'sla_breached' => true,
            'sla_status' => 'breached',
            'sla_paused_seconds' => 7200, // 2 hours pause
        ]);

        // Ticket 3: Warning / Near Breach
        $t3 = Ticket::factory()->create([
            'ticket_number' => 'TCK-1003',
            'title' => 'Firewall Rule Request',
            'organizational_unit_id' => $unit->id,
            'project_id' => null,
            'ticket_type_id' => $type->id,
            'ticket_category_id' => $category->id,
            'owner_user_id' => $viewer->id,
            'status' => 'new',
            'priority' => 'medium',
            'severity' => 'medium',
            'reported_on' => '2026-11-18',
            'first_response_due_at' => '2026-11-25 10:00:00',
            'first_responded_at' => null,
            'resolution_due_at' => '2026-11-26 12:00:00',
            'sla_status' => 'warning',
            'sla_breached' => false,
            'sla_paused_seconds' => 0,
        ]);

        // Escalation Rule and Log for T2
        $rule = TicketEscalationRule::create([
            'name' => 'Critical Incident Breached SLA Notice',
            'trigger_type' => TicketEscalationRule::TRIGGER_RESOLUTION_OVERDUE,
            'priority' => 'critical',
            'is_active' => true,
        ]);

        TicketEscalationLog::create([
            'ticket_id' => $t2->id,
            'ticket_escalation_rule_id' => $rule->id,
            'triggered_at' => '2026-11-13 13:00:00',
            'notified_user_ids' => [$viewer->id],
        ]);

        $report = new TicketIssueReport;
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

        // 1. Verify exactly 5 KPI cards
        $this->assertCount(5, $data['cards']);
        $cardsByLabel = collect($data['cards'])->keyBy('label');

        $this->assertTrue($cardsByLabel->has('First-Response SLA Met'));
        $this->assertEquals('100%', $cardsByLabel['First-Response SLA Met']['value']); // 2 of 2 responded on time

        $this->assertTrue($cardsByLabel->has('Resolution SLA Met'));
        $this->assertEquals('50%', $cardsByLabel['Resolution SLA Met']['value']); // 1 of 2 resolved within SLA

        $this->assertTrue($cardsByLabel->has('Total SLA Breaches'));
        $this->assertEquals(1, $cardsByLabel['Total SLA Breaches']['value']);
        $this->assertEquals('bad', $cardsByLabel['Total SLA Breaches']['tone']);

        $this->assertTrue($cardsByLabel->has('Total Escalations'));
        $this->assertEquals(1, $cardsByLabel['Total Escalations']['value']);

        $this->assertTrue($cardsByLabel->has('Average SLA Paused Time'));
        $this->assertEquals('1.5h', $cardsByLabel['Average SLA Paused Time']['value']); // (3600 + 7200) / 2 = 5400s = 1.5h

        // 2. Verify Sections exist
        $sectionTitles = collect($data['sections'])->pluck('title')->all();
        $this->assertContains('Ticket category performance', $sectionTitles);
        $this->assertContains('Tickets reported in the period', $sectionTitles);
        $this->assertContains('Urgent tickets requiring immediate attention', $sectionTitles);
        $this->assertContains('Ticket escalation audit log', $sectionTitles);

        // 3. Verify columns in Ticket Category Performance
        $catSection = collect($data['sections'])->firstWhere('title', 'Ticket category performance');
        $this->assertNotNull($catSection);
        $catColumns = collect($catSection['columns'])->pluck('key')->all();
        $expectedCatColumns = [
            'unit', 'category', 'priority', 'total', 'response_sla',
            'resolution_sla', 'near_breach', 'breached', 'escalations', 'avg_pause',
        ];
        foreach ($expectedCatColumns as $col) {
            $this->assertContains($col, $catColumns);
        }
        $this->assertCount(10, $catSection['columns']);

        // 4. Verify columns in Ticket Details Table
        $detailSection = collect($data['sections'])->firstWhere('title', 'Tickets reported in the period');
        $this->assertNotNull($detailSection);
        $detailColumns = collect($detailSection['columns'])->pluck('key')->all();
        $expectedDetailColumns = [
            'number', 'title', 'type_category', 'project', 'owner',
            'status', 'priority_severity', 'reported_on', 'target', 'age', 'resolution_time',
        ];
        foreach ($expectedDetailColumns as $col) {
            $this->assertContains($col, $detailColumns);
        }
        $this->assertCount(11, $detailSection['columns']);

        // 5. Verify Charts exist
        $chartTitles = collect($data['charts'])->pluck('title')->all();
        $this->assertContains('Service desk ticket throughput and SLA metrics', $chartTitles);
        $this->assertContains('SLA compliance & risk breakdown', $chartTitles);
        $this->assertContains('Tickets by status', $chartTitles);
        $this->assertContains('Tickets by priority', $chartTitles);
        $this->assertContains('Open tickets by age', $chartTitles);
    }

    public function test_ticket_issue_report_filters_by_category_and_unit(): void
    {
        $viewer = $this->userWithPermissions([
            'reports.view',
            'tickets.view',
            'organizational_units.view',
        ]);

        $unitA = OrganizationalUnit::factory()->create(['name' => 'Department A']);
        $unitB = OrganizationalUnit::factory()->create(['name' => 'Department B']);

        $category = TicketCategory::create([
            'name' => 'Hardware Support',
            'code' => 'HW',
            'is_active' => true,
        ]);

        Ticket::factory()->create([
            'ticket_number' => 'TCK-2001',
            'title' => 'Laptop Screen Replacement',
            'organizational_unit_id' => $unitA->id,
            'ticket_category_id' => $category->id,
            'reported_on' => '2026-11-15',
            'status' => 'new',
        ]);

        Ticket::factory()->create([
            'ticket_number' => 'TCK-2002',
            'title' => 'Server RAM Upgrade',
            'organizational_unit_id' => $unitB->id,
            'ticket_category_id' => $category->id,
            'reported_on' => '2026-11-16',
            'status' => 'new',
        ]);

        $report = new TicketIssueReport;
        $ctx = new ReportContext(
            user: $viewer,
            today: CarbonImmutable::parse('2026-11-20'),
            preset: 'this_month',
            from: CarbonImmutable::parse('2026-11-01'),
            to: CarbonImmutable::parse('2026-11-30'),
            unitId: $unitA->id,
            unitIds: [$unitA->id],
            projectId: null,
            userId: null,
            limit: 50,
        );

        $result = $report->run($ctx);
        $data = $result->toArray();

        $detailSection = collect($data['sections'])->firstWhere('title', 'Tickets reported in the period');
        $this->assertEquals(1, $detailSection['rowCount']);
    }

    public function test_ticket_issue_report_handles_empty_dataset_gracefully(): void
    {
        $viewer = $this->userWithPermissions([
            'reports.view',
            'tickets.view',
        ]);

        $report = new TicketIssueReport;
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

        $this->assertCount(5, $data['cards']);
        $cardsByLabel = collect($data['cards'])->keyBy('label');
        $this->assertEquals('—', $cardsByLabel['First-Response SLA Met']['value']);
        $this->assertEquals('—', $cardsByLabel['Resolution SLA Met']['value']);
        $this->assertEquals(0, $cardsByLabel['Total SLA Breaches']['value']);
        $this->assertEquals(0, $cardsByLabel['Total Escalations']['value']);
        $this->assertEquals('0.0h', $cardsByLabel['Average SLA Paused Time']['value']);
    }

    public function test_ticket_issue_report_controller_endpoint_renders_successfully(): void
    {
        $viewer = $this->userWithPermissions([
            'reports.view',
            'tickets.view',
        ]);

        $response = $this->actingAs($viewer)->get(route('reports.show', 'tickets'));

        $response->assertOk();
        $response->assertInertia(fn ($page) => $page
            ->component('reports/show')
            ->has('report')
            ->has('options.ticket_statuses')
            ->has('options.ticket_categories')
            ->has('options.workflow_areas')
            ->where('report.key', 'tickets')
        );
    }
}
