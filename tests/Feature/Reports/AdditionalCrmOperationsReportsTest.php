<?php

namespace Tests\Feature\Reports;

use App\Models\BusinessDocument;
use App\Models\Campaign;
use App\Models\ContractedService;
use App\Models\Customer;
use App\Models\Ticket;
use App\Models\Timesheet;
use App\Models\User;
use App\Reports\Definitions\BpoServiceDeskReport;
use App\Reports\Definitions\CrmCampaignRoiReport;
use App\Reports\Definitions\CrmCustomerHealthReport;
use App\Reports\Definitions\CrmServiceRenewalsReport;
use App\Reports\Definitions\DocumentComplianceReport;
use App\Reports\Definitions\TimesheetComplianceReport;
use App\Reports\Definitions\TimesheetHoursUtilizationReport;
use App\Reports\ReportContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\InteractsWithAccessControl;
use Tests\TestCase;

class AdditionalCrmOperationsReportsTest extends TestCase
{
    use InteractsWithAccessControl;
    use RefreshDatabase;

    public function test_crm_service_renewals_report_runs(): void
    {
        $viewer = $this->userWithPermissions([
            'reports.view',
            'crm_customers.view',
        ]);

        $report = app(CrmServiceRenewalsReport::class);
        $this->assertEquals('crm-service-renewals', $report->key());
        $this->assertEquals('CRM', $report->group());

        $ctx = ReportContext::make($viewer, $report, ['preset' => 'all'], 500);
        $result = $report->run($ctx);
        $payload = $result->toArray();

        $this->assertNotEmpty($payload['cards']);
        $this->assertNotEmpty($payload['sections']);

        $this->actingAs($viewer)
            ->get(route('reports.show', 'crm-service-renewals'))
            ->assertOk();
    }

    public function test_crm_campaign_roi_report_runs(): void
    {
        $viewer = $this->userWithPermissions([
            'reports.view',
            'crm_campaigns.view',
        ]);

        $report = app(CrmCampaignRoiReport::class);
        $this->assertEquals('crm-campaign-roi', $report->key());

        $ctx = ReportContext::make($viewer, $report, ['preset' => 'all'], 500);
        $result = $report->run($ctx);
        $payload = $result->toArray();

        $this->assertNotEmpty($payload['cards']);

        $this->actingAs($viewer)
            ->get(route('reports.show', 'crm-campaign-roi'))
            ->assertOk();
    }

    public function test_crm_customer_health_report_runs(): void
    {
        $viewer = $this->userWithPermissions([
            'reports.view',
            'crm_customers.view',
        ]);

        $customer = Customer::factory()->create(['owner_id' => $viewer->id]);

        $report = app(CrmCustomerHealthReport::class);
        $this->assertEquals('crm-customer-health', $report->key());

        $ctx = ReportContext::make($viewer, $report, ['preset' => 'all'], 500);
        $result = $report->run($ctx);
        $payload = $result->toArray();

        $this->assertNotEmpty($payload['cards']);
        $this->assertNotEmpty($payload['sections']);

        $this->actingAs($viewer)
            ->get(route('reports.show', 'crm-customer-health'))
            ->assertOk();
    }

    public function test_bpo_service_desk_report_runs(): void
    {
        $viewer = $this->userWithPermissions([
            'reports.view',
            'tickets.view',
        ]);

        $report = app(BpoServiceDeskReport::class);
        $this->assertEquals('bpo-service-desk', $report->key());
        $this->assertEquals('Operations', $report->group());

        $ctx = ReportContext::make($viewer, $report, ['preset' => 'this_month'], 500);
        $result = $report->run($ctx);
        $payload = $result->toArray();

        $this->assertNotEmpty($payload['cards']);

        $this->actingAs($viewer)
            ->get(route('reports.show', 'bpo-service-desk'))
            ->assertOk();
    }

    public function test_timesheet_reports_run(): void
    {
        $viewer = $this->userWithPermissions([
            'reports.view',
            'timesheets.view',
        ]);

        $compliance = app(TimesheetComplianceReport::class);
        $this->assertEquals('timesheet-compliance', $compliance->key());
        $this->assertEquals('Operations', $compliance->group());

        $ctx = ReportContext::make($viewer, $compliance, ['preset' => 'this_month'], 500);
        $res = $compliance->run($ctx);
        $this->assertNotEmpty($res->toArray()['cards']);

        $this->actingAs($viewer)
            ->get(route('reports.show', 'timesheet-compliance'))
            ->assertOk();

        $util = app(TimesheetHoursUtilizationReport::class);
        $this->assertEquals('timesheet-hours-utilization', $util->key());

        $ctx2 = ReportContext::make($viewer, $util, ['preset' => 'this_month'], 500);
        $res2 = $util->run($ctx2);
        $this->assertNotEmpty($res2->toArray()['cards']);

        $this->actingAs($viewer)
            ->get(route('reports.show', 'timesheet-hours-utilization'))
            ->assertOk();
    }

    public function test_document_compliance_report_runs(): void
    {
        $viewer = $this->userWithPermissions([
            'reports.view',
            'documents.view',
        ]);

        $report = app(DocumentComplianceReport::class);
        $this->assertEquals('document-compliance', $report->key());
        $this->assertEquals('Operations', $report->group());

        $ctx = ReportContext::make($viewer, $report, ['preset' => 'all'], 500);
        $result = $report->run($ctx);
        $payload = $result->toArray();

        $this->assertNotEmpty($payload['cards']);

        $this->actingAs($viewer)
            ->get(route('reports.show', 'document-compliance'))
            ->assertOk();
    }
}
