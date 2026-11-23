<?php

namespace Tests\Feature\Reports;

use App\Models\Activity;
use App\Models\Lead;
use App\Models\Opportunity;
use App\Models\Organization;
use App\Models\PipelineStage;
use App\Reports\Definitions\CrmPipelineReport;
use App\Reports\ReportContext;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\InteractsWithAccessControl;
use Tests\TestCase;

class CrmPipelineReportTest extends TestCase
{
    use InteractsWithAccessControl;
    use RefreshDatabase;

    public function test_crm_pipeline_report_generates_all_cards_charts_and_sections(): void
    {
        $viewer = $this->userWithPermissions([
            'reports.view',
            'reports.export',
            'crm_opportunities.view',
            'crm_leads.view',
            'crm_activities.view',
        ]);

        $stageOpen1 = PipelineStage::create([
            'name' => 'Discovery',
            'slug' => 'discovery',
            'sort_order' => 1,
            'win_probability' => 20,
            'is_won' => false,
            'is_lost' => false,
            'is_active' => true,
        ]);

        $stageOpen2 = PipelineStage::create([
            'name' => 'Proposal',
            'slug' => 'proposal',
            'sort_order' => 2,
            'win_probability' => 60,
            'is_won' => false,
            'is_lost' => false,
            'is_active' => true,
        ]);

        $stageWon = PipelineStage::create([
            'name' => 'Closed Won',
            'slug' => 'closed-won',
            'sort_order' => 3,
            'win_probability' => 100,
            'is_won' => true,
            'is_lost' => false,
            'is_active' => true,
        ]);

        $stageLost = PipelineStage::create([
            'name' => 'Closed Lost',
            'slug' => 'closed-lost',
            'sort_order' => 4,
            'win_probability' => 0,
            'is_won' => false,
            'is_lost' => true,
            'is_active' => true,
        ]);

        $leadSource = DB::table('lead_sources')->insertGetId([
            'code' => 'WEB',
            'name' => 'Website Inbound',
            'position' => 1,
            'is_active' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $org = Organization::factory()->create([
            'name' => 'Acme Corporation',
            'owner_id' => $viewer->id,
        ]);

        // 1. Open deal in Discovery (due soon)
        $opp1 = Opportunity::create([
            'number' => 'OPP-001',
            'name' => 'Cloud Migration',
            'organization_id' => $org->id,
            'pipeline_stage_id' => $stageOpen1->id,
            'estimated_amount' => 50000,
            'currency' => 'USD',
            'expected_close_date' => '2026-11-28', // due in 6 days
            'owner_id' => $viewer->id,
            'created_at' => '2026-11-01 10:00:00',
        ]);

        // 2. Open deal in Proposal (overdue and stagnant > 14 days)
        $opp2 = Opportunity::create([
            'number' => 'OPP-002',
            'name' => 'Security Audit',
            'organization_id' => $org->id,
            'pipeline_stage_id' => $stageOpen2->id,
            'estimated_amount' => 30000,
            'currency' => 'USD',
            'expected_close_date' => '2026-11-10', // overdue on Nov 22
            'owner_id' => $viewer->id,
        ]);
        DB::table('opportunities')->where('id', $opp2->id)->update(['created_at' => '2026-10-15 10:00:00']);

        // 3. Won deal in period
        $oppWon = Opportunity::create([
            'number' => 'OPP-003',
            'name' => 'ERP License Deal',
            'organization_id' => $org->id,
            'pipeline_stage_id' => $stageWon->id,
            'estimated_amount' => 100000,
            'currency' => 'USD',
            'expected_close_date' => '2026-11-12',
            'actual_close_date' => '2026-11-12',
            'won_at' => '2026-11-12 14:00:00',
            'owner_id' => $viewer->id,
        ]);
        DB::table('opportunities')->where('id', $oppWon->id)->update(['created_at' => '2026-10-01 10:00:00']);

        // 4. Lost deal in period
        $oppLost = Opportunity::create([
            'number' => 'OPP-004',
            'name' => 'Legacy Refactor',
            'organization_id' => $org->id,
            'pipeline_stage_id' => $stageLost->id,
            'estimated_amount' => 20000,
            'currency' => 'USD',
            'expected_close_date' => '2026-11-05',
            'actual_close_date' => '2026-11-05',
            'lost_at' => '2026-11-05 16:00:00',
            'lost_reason' => 'Budget constraints',
            'owner_id' => $viewer->id,
        ]);
        DB::table('opportunities')->where('id', $oppLost->id)->update(['created_at' => '2026-10-10 10:00:00']);

        // Activity for OPP-001 (recent activity 2 days ago)
        Activity::create([
            'number' => 'ACT-001',
            'type' => 'call',
            'subject' => 'Scope definition call',
            'status' => 'completed',
            'completed_at' => '2026-11-20 11:00:00',
            'related_type' => 'opportunity',
            'related_id' => $opp1->id,
            'owner_id' => $viewer->id,
        ]);

        // Leads
        Lead::factory()->create([
            'number' => 'LED-001',
            'source_id' => $leadSource,
            'status' => 'qualified',
            'company_name' => 'Initech Corp',
            'first_response_at' => '2026-11-02 12:00:00',
            'owner_id' => $viewer->id,
            'created_at' => '2026-11-02 10:00:00',
        ]);

        Lead::factory()->create([
            'number' => 'LED-002',
            'source_id' => $leadSource,
            'status' => 'converted',
            'company_name' => 'Umbrella Tech',
            'converted_at' => '2026-11-10 15:00:00',
            'converted_opportunity_id' => $opp1->id,
            'owner_id' => $viewer->id,
            'created_at' => '2026-11-05 10:00:00',
        ]);

        // Untouched lead (>48h)
        Lead::factory()->create([
            'number' => 'LED-003',
            'source_id' => $leadSource,
            'status' => 'new',
            'company_name' => 'Massive Dynamic',
            'first_response_at' => null,
            'owner_id' => $viewer->id,
            'created_at' => '2026-11-18 08:00:00', // 4 days ago
        ]);

        $report = new CrmPipelineReport;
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

        // 1. Verify Preserved & Added KPI Cards
        $cardLabels = array_column($payload['cards'], 'label');

        // Preserved original cards
        $this->assertContains('Open pipeline (USD)', $cardLabels);
        $this->assertContains('Deals won in period', $cardLabels);
        $this->assertContains('Deals lost in period', $cardLabels);
        $this->assertContains('Win rate', $cardLabels);
        $this->assertContains('Past expected close date', $cardLabels);
        $this->assertContains('New leads in period', $cardLabels);
        $this->assertContains('Leads converted in period', $cardLabels);

        // Additional Pipeline Performance cards
        $this->assertContains('Total Open Deals', $cardLabels);
        $this->assertContains('Total Open Pipeline Value', $cardLabels);
        $this->assertContains('Weighted Forecast', $cardLabels);
        $this->assertContains('Average Deal Size', $cardLabels);
        $this->assertContains('Average Sales Cycle (Days)', $cardLabels);
        $this->assertContains('Total Won Revenue', $cardLabels);
        $this->assertContains('Total Lost Value', $cardLabels);

        // Additional Pipeline Health cards
        $this->assertContains('Stagnant Deals (No Activity >14 Days)', $cardLabels);
        $this->assertContains('Deals Without Recent Follow-Up', $cardLabels);
        $this->assertContains('Deals Due for Closing Within 7 Days', $cardLabels);
        $this->assertContains('Deals At Risk', $cardLabels);
        $this->assertContains('Average Days in Current Stage', $cardLabels);

        // Additional Lead Conversion cards
        $this->assertContains('Total Qualified Leads', $cardLabels);
        $this->assertContains('Lead Qualification Rate (%)', $cardLabels);
        $this->assertContains('Lead-to-Opportunity Conversion Rate (%)', $cardLabels);
        $this->assertContains('Untouched Leads (>24 Hours)', $cardLabels);
        $this->assertContains('Untouched Leads (>48 Hours)', $cardLabels);

        $cardValues = array_combine($cardLabels, array_column($payload['cards'], 'value'));
        $this->assertSame(2, $cardValues['Total Open Deals']);
        $this->assertSame(1, $cardValues['Deals won in period']);
        $this->assertSame(1, $cardValues['Deals lost in period']);
        $this->assertSame('50%', $cardValues['Win rate']);
        $this->assertSame(1, $cardValues['Past expected close date']);
        $this->assertSame(1, $cardValues['Deals Due for Closing Within 7 Days']); // OPP-001
        $this->assertSame(1, $cardValues['Stagnant Deals (No Activity >14 Days)']); // OPP-002
        $this->assertSame(1, $cardValues['Deals At Risk']);

        // 2. Verify Charts
        $chartTitles = array_column($payload['charts'], 'title');
        $this->assertContains('Opportunity Win/Loss Analysis', $chartTitles);
        $this->assertContains('Weighted Sales Forecast by Stage', $chartTitles);
        $this->assertContains('Deal Velocity Analysis (Avg Days in Stage)', $chartTitles);
        $this->assertContains('Lead Source Distribution', $chartTitles);

        // 3. Verify Sections (Preserved + New)
        $sectionTitles = array_column($payload['sections'], 'title');
        $this->assertSame('Open pipeline by stage', $sectionTitles[0]);
        $this->assertSame('Won and lost in the period', $sectionTitles[1]);
        $this->assertSame('Open pipeline by owner', $sectionTitles[2]);
        $this->assertSame('Closing within 30 days or already late', $sectionTitles[3]);
        $this->assertSame('Leads by status', $sectionTitles[4]);
        $this->assertSame('Opportunity Win/Loss Details', $sectionTitles[5]);
        $this->assertSame('Sales Representative Performance', $sectionTitles[6]);
        $this->assertSame('Stuck Deals & Pipeline Hygiene', $sectionTitles[7]);
        $this->assertSame('Sales Activity & Follow-Up Discipline', $sectionTitles[8]);
        $this->assertSame('Lead Conversion & Source Effectiveness', $sectionTitles[9]);

        // Verify Section 0 columns preserve existing columns + has enhanced columns
        $section0Cols = array_column($payload['sections'][0]['columns'], 'key');
        $expectedSection0Cols = ['stage', 'currency', 'count', 'amount', 'probability', 'weighted'];
        foreach ($expectedSection0Cols as $col) {
            $this->assertContains($col, $section0Cols);
        }
        $this->assertContains('avg_days_in_stage', $section0Cols);
        $this->assertContains('overdue_deals', $section0Cols);
        $this->assertContains('stagnant_deals', $section0Cols);
        $this->assertContains('at_risk_deals', $section0Cols);

        // Verify Section 5 (Win/Loss Details) has closed deals
        $this->assertSame(2, $payload['sections'][5]['rowCount']); // 1 won + 1 lost

        // Verify Section 6 (Sales Rep Performance)
        $this->assertSame(1, $payload['sections'][6]['rowCount']);

        // Verify Section 7 (Stuck Deals)
        $this->assertSame(1, $payload['sections'][7]['rowCount']); // OPP-002 is overdue and stagnant

        // Verify Section 8 (Activity Discipline)
        $this->assertSame(1, $payload['sections'][8]['rowCount']);

        // Verify Section 9 (Lead Source Effectiveness)
        $this->assertSame(1, $payload['sections'][9]['rowCount']);
    }

    public function test_crm_pipeline_filters_work_accurately(): void
    {
        $viewer = $this->userWithPermissions([
            'reports.view',
            'crm_opportunities.view',
        ]);

        $stageOpen = PipelineStage::create([
            'name' => 'Demo Stage',
            'slug' => 'demo-stage',
            'sort_order' => 1,
            'win_probability' => 25,
            'is_won' => false,
            'is_lost' => false,
            'is_active' => true,
        ]);

        $stageWon = PipelineStage::create([
            'name' => 'Closed Won',
            'slug' => 'closed-won',
            'sort_order' => 2,
            'win_probability' => 100,
            'is_won' => true,
            'is_lost' => false,
            'is_active' => true,
        ]);

        Opportunity::create([
            'number' => 'OPP-FILTER-1',
            'name' => 'Open Opportunity',
            'pipeline_stage_id' => $stageOpen->id,
            'estimated_amount' => 45000,
            'currency' => 'USD',
            'owner_id' => $viewer->id,
        ]);

        Opportunity::create([
            'number' => 'OPP-FILTER-2',
            'name' => 'Won Opportunity',
            'pipeline_stage_id' => $stageWon->id,
            'estimated_amount' => 90000,
            'currency' => 'USD',
            'won_at' => '2026-11-15 10:00:00',
            'owner_id' => $viewer->id,
        ]);

        $report = new CrmPipelineReport;

        // Test filtering by deal_status = won
        $ctxWon = new ReportContext(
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
            dealStatus: 'won'
        );

        $resultWon = $report->run($ctxWon);
        $payloadWon = $resultWon->toArray();
        // Section 0 should have 0 open deals because only won deals are selected
        $this->assertSame(0, $payloadWon['sections'][0]['rowCount']);

        // Test filtering by deal_status = open
        $ctxOpen = new ReportContext(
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
            dealStatus: 'open'
        );

        $resultOpen = $report->run($ctxOpen);
        $payloadOpen = $resultOpen->toArray();
        $this->assertSame(1, $payloadOpen['sections'][0]['rowCount']);
    }

    public function test_crm_pipeline_http_routes_work_smoothly(): void
    {
        $viewer = $this->userWithPermissions([
            'reports.view',
            'reports.export',
            'crm_opportunities.view',
            'crm_leads.view',
            'crm_activities.view',
        ]);

        $stage = PipelineStage::create([
            'name' => 'Qualification',
            'slug' => 'qualification',
            'sort_order' => 1,
            'win_probability' => 30,
            'is_won' => false,
            'is_lost' => false,
            'is_active' => true,
        ]);

        Opportunity::create([
            'number' => 'OPP-ROUTE-1',
            'name' => 'Route Test Opportunity',
            'pipeline_stage_id' => $stage->id,
            'estimated_amount' => 75000,
            'currency' => 'USD',
            'owner_id' => $viewer->id,
        ]);

        $this->actingAs($viewer)
            ->get('/reports/crm-pipeline')
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->component('reports/show')
                ->has('report')
                ->has('result.cards')
                ->has('result.charts')
                ->has('result.sections')
                ->where('report.key', 'crm-pipeline')
            );

        $this->actingAs($viewer)
            ->getJson('/reports/crm-pipeline/data?section=0')
            ->assertOk()
            ->assertJsonStructure([
                'draw',
                'recordsTotal',
                'recordsFiltered',
                'data',
            ]);

        $this->actingAs($viewer)
            ->get('/reports/crm-pipeline/export')
            ->assertOk()
            ->assertHeader('content-type', 'text/csv; charset=UTF-8');
    }

    public function test_crm_pipeline_report_queries_conform_to_only_full_group_by(): void
    {
        $viewer = $this->userWithPermissions([
            'reports.view',
            'reports.export',
            'crm_opportunities.view',
            'crm_leads.view',
            'crm_activities.view',
        ]);

        $stage = PipelineStage::create([
            'name' => 'Demo Stage',
            'slug' => 'demo-stage',
            'sort_order' => 1,
            'win_probability' => 50,
            'is_won' => false,
            'is_lost' => false,
            'is_active' => true,
        ]);

        Opportunity::create([
            'number' => 'OPP-GROUPBY-1',
            'name' => 'GroupBy Compliance Test',
            'pipeline_stage_id' => $stage->id,
            'estimated_amount' => 50000,
            'currency' => 'USD',
            'owner_id' => $viewer->id,
        ]);

        $executedSqls = [];
        DB::listen(function ($query) use (&$executedSqls) {
            $executedSqls[] = $query->sql;
        });

        $this->actingAs($viewer)
            ->get('/reports/crm-pipeline')
            ->assertOk();

        $this->assertNotEmpty($executedSqls);

        foreach ($executedSqls as $sql) {
            if (stripos($sql, 'group by') !== false) {
                // Ensure no query grouping by stage or owner includes opportunities.id or other individual columns in select
                if (stripos($sql, 'group by `opportunities`.`pipeline_stage_id`') !== false || stripos($sql, 'group by opportunities.pipeline_stage_id') !== false) {
                    $this->assertStringNotContainsString('opportunities.id', $sql, 'Group by pipeline_stage_id must not select unaggregated opportunities.id');
                    $this->assertStringNotContainsString('`opportunities`.`id`', $sql, 'Group by pipeline_stage_id must not select unaggregated opportunities.id');
                }
                if (stripos($sql, 'group by `opportunities`.`owner_id`') !== false || stripos($sql, 'group by opportunities.owner_id') !== false) {
                    $this->assertStringNotContainsString('opportunities.id', $sql, 'Group by owner_id must not select unaggregated opportunities.id');
                    $this->assertStringNotContainsString('`opportunities`.`id`', $sql, 'Group by owner_id must not select unaggregated opportunities.id');
                }
            }
        }
    }
}
