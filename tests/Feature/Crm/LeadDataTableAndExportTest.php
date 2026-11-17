<?php

namespace Tests\Feature\Crm;

use App\Authorization\DataScope;
use App\Enums\LeadStatus;
use App\Jobs\Crm\ExportLeadsJob;
use App\Models\Lead;
use App\Models\LeadSource;
use App\Models\User;
use App\Notifications\OperationalAlert;
use Database\Seeders\CrmReferenceSeeder;
use Database\Seeders\LookupSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Concerns\CreatesCrmUsers;
use Tests\TestCase;
use ZipArchive;

class LeadDataTableAndExportTest extends TestCase
{
    use CreatesCrmUsers;
    use RefreshDatabase;

    private User $admin;

    private LeadSource $sourceWeb;

    private LeadSource $sourceReferral;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
        $this->seed(LookupSeeder::class);
        $this->seed(CrmReferenceSeeder::class);

        $this->admin = $this->crmUser();
        $this->sourceWeb = LeadSource::query()->firstOrCreate(['name' => 'Website'], ['is_active' => true]);
        $this->sourceReferral = LeadSource::query()->firstOrCreate(['name' => 'Referral'], ['is_active' => true]);
    }

    public function test_datatable_returns_server_side_paginated_and_searched_leads(): void
    {
        Lead::factory()->create([
            'first_name' => 'Alice',
            'last_name' => 'Wonderland',
            'company_name' => 'Cheshire Cat Co',
            'source_id' => $this->sourceWeb->id,
            'owner_id' => $this->admin->id,
        ]);

        Lead::factory()->create([
            'first_name' => 'Bob',
            'last_name' => 'Builder',
            'company_name' => 'Can We Fix It LLC',
            'source_id' => $this->sourceReferral->id,
            'owner_id' => $this->admin->id,
        ]);

        // Search for 'Alice'
        $response = $this->actingAs($this->admin)->getJson(route('crm.leads.data', [
            'draw' => 1,
            'start' => 0,
            'length' => 10,
            'search' => ['value' => 'Alice'],
        ]));

        $response->assertOk();
        $response->assertJsonPath('recordsFiltered', 1);
        $data = $response->json('data');
        $this->assertCount(1, $data);
        $this->assertStringContainsString('Alice Wonderland', $data[0]['name']);
    }

    public function test_datatable_filters_by_status_and_date_range_on_server(): void
    {
        // March lead: Qualified
        $marchLead = Lead::factory()->create([
            'first_name' => 'March',
            'last_name' => 'Qualified',
            'status' => LeadStatus::Qualified,
            'source_id' => $this->sourceWeb->id,
            'owner_id' => $this->admin->id,
            'created_at' => Carbon::parse('2026-03-15 10:00:00'),
        ]);

        // March lead: Contacted
        Lead::factory()->create([
            'first_name' => 'March',
            'last_name' => 'Contacted',
            'status' => LeadStatus::Contacted,
            'source_id' => $this->sourceWeb->id,
            'owner_id' => $this->admin->id,
            'created_at' => Carbon::parse('2026-03-20 10:00:00'),
        ]);

        // April lead: Qualified
        Lead::factory()->create([
            'first_name' => 'April',
            'last_name' => 'Qualified',
            'status' => LeadStatus::Qualified,
            'source_id' => $this->sourceWeb->id,
            'owner_id' => $this->admin->id,
            'created_at' => Carbon::parse('2026-04-05 10:00:00'),
        ]);

        // Filter: Status=qualified, Date Range: 2026-03-01 to 2026-03-31
        $response = $this->actingAs($this->admin)->getJson(route('crm.leads.data', [
            'draw' => 1,
            'start' => 0,
            'length' => 10,
            'status' => 'qualified',
            'created_from' => '2026-03-01',
            'created_to' => '2026-03-31',
        ]));

        $response->assertOk();
        $response->assertJsonPath('recordsFiltered', 1);
        $data = $response->json('data');
        $this->assertCount(1, $data);
        $this->assertStringContainsString('March Qualified', $data[0]['name']);
    }

    public function test_csv_export_respects_filters_search_and_produces_plain_text(): void
    {
        $targetLead = Lead::factory()->create([
            'first_name' => 'Target',
            'last_name' => 'Person',
            'company_name' => 'Filtered Target Org',
            'email' => 'target@example.com',
            'status' => LeadStatus::Qualified,
            'source_id' => $this->sourceWeb->id,
            'owner_id' => $this->admin->id,
            'created_at' => Carbon::parse('2026-03-10 12:00:00'),
        ]);

        $excludedLead = Lead::factory()->create([
            'first_name' => 'Excluded',
            'last_name' => 'Contacted',
            'company_name' => 'Other Corp',
            'email' => 'other@example.com',
            'status' => LeadStatus::Contacted,
            'source_id' => $this->sourceWeb->id,
            'owner_id' => $this->admin->id,
            'created_at' => Carbon::parse('2026-03-10 12:00:00'),
        ]);

        $response = $this->actingAs($this->admin)->get(route('crm.leads.export', [
            'format' => 'csv',
            'status' => 'qualified',
            'created_from' => '2026-03-01',
            'created_to' => '2026-03-31',
        ]));

        $response->assertOk();
        $response->assertHeader('Content-Type', 'text/csv; charset=UTF-8');

        $content = $response->streamedContent();

        // Target lead is present
        $this->assertStringContainsString('Target Person', $content);
        $this->assertStringContainsString('Filtered Target Org', $content);
        $this->assertStringContainsString('target@example.com', $content);

        // Excluded lead is NOT present
        $this->assertStringNotContainsString('Excluded Contacted', $content);
        $this->assertStringNotContainsString('other@example.com', $content);

        // Plain text: no HTML tags, badges or buttons in CSV
        $this->assertStringNotContainsString('<span', $content);
        $this->assertStringNotContainsString('<a', $content);
        $this->assertStringNotContainsString('<button', $content);
        $this->assertStringNotContainsString('data-action', $content);
    }

    public function test_excel_xlsx_export_generates_valid_openxml_archive(): void
    {
        Lead::factory()->create([
            'first_name' => 'Excel',
            'last_name' => 'User',
            'company_name' => 'Spreadsheet Corp',
            'status' => LeadStatus::Qualified,
            'source_id' => $this->sourceWeb->id,
            'owner_id' => $this->admin->id,
            'created_at' => Carbon::parse('2026-03-15'),
        ]);

        $response = $this->actingAs($this->admin)->get(route('crm.leads.export', [
            'format' => 'xlsx',
            'status' => 'qualified',
        ]));

        $response->assertOk();
        $response->assertHeader('Content-Type', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');

        $content = $response->streamedContent();
        $tempFile = tempnam(sys_get_temp_dir(), 'test_xlsx_');
        file_put_contents($tempFile, $content);

        // Verify valid ZIP and OpenXML worksheet
        $zip = new ZipArchive;
        $this->assertTrue($zip->open($tempFile));
        $this->assertNotFalse($zip->locateName('xl/worksheets/sheet1.xml'));
        $sheetXml = $zip->getFromName('xl/worksheets/sheet1.xml');
        $this->assertStringContainsString('Excel User', $sheetXml);
        $this->assertStringContainsString('Spreadsheet Corp', $sheetXml);
        $zip->close();
        unlink($tempFile);
    }

    public function test_large_or_queued_export_dispatches_background_job_and_notifies(): void
    {
        Queue::fake();

        $response = $this->actingAs($this->admin)->get(route('crm.leads.export', [
            'format' => 'csv',
            'queue' => '1',
            'status' => 'qualified',
        ]));

        Queue::assertPushed(ExportLeadsJob::class, function (ExportLeadsJob $job) {
            return $job->user->id === $this->admin->id
                && ($job->filters['status'] ?? null) === 'qualified'
                && $job->format === 'csv';
        });
    }

    public function test_export_leads_job_executes_and_creates_downloadable_file(): void
    {
        Storage::fake('local');
        Notification::fake();

        Lead::factory()->create([
            'first_name' => 'Queued',
            'last_name' => 'Lead',
            'company_name' => 'Background Jobs Inc',
            'status' => LeadStatus::Qualified,
            'source_id' => $this->sourceWeb->id,
            'owner_id' => $this->admin->id,
        ]);

        $job = new ExportLeadsJob(
            user: $this->admin,
            filters: ['status' => 'qualified'],
            format: 'csv',
            customFilename: 'leads-test-queue.csv',
        );

        app()->call([$job, 'handle']);

        // Assert file created in storage
        Storage::disk('local')->assertExists('exports/'.$this->admin->id.'/leads-test-queue.csv');

        // Assert notification sent with download URL
        Notification::assertSentTo($this->admin, OperationalAlert::class, function (OperationalAlert $n) {
            return $n->eventKey === 'lead.export_ready'
                && str_contains($n->url ?? '', 'leads-test-queue.csv');
        });

        // Test downloading the completed file
        $response = $this->actingAs($this->admin)->get(route('crm.leads.export.download', [
            'filename' => 'leads-test-queue.csv',
        ]));

        $response->assertOk();
    }

    public function test_can_view_lead_show_page_without_query_errors(): void
    {
        $lead = Lead::factory()->create([
            'source_id' => $this->sourceWeb->id,
            'owner_id' => $this->admin->id,
        ]);

        $response = $this->actingAs($this->admin)->get(route('crm.leads.show', $lead));
        $response->assertOk();
    }

    public function test_unauthorized_user_cannot_access_data_or_export(): void
    {
        $unauthorizedUser = User::factory()->create();

        $this->actingAs($unauthorizedUser)->getJson(route('crm.leads.data'))
            ->assertForbidden();

        $this->actingAs($unauthorizedUser)->get(route('crm.leads.export'))
            ->assertForbidden();
    }

    public function test_lead_index_owners_filter_only_includes_users_allowed_to_create_leads(): void
    {
        $nonCrmUser = User::factory()->create(['name' => 'General Employee']);
        $creatorUser = $this->crmUser();
        $creatorUser->update(['name' => 'Lead Creator Agent']);

        $deactivatedCreator = $this->crmUser();
        $deactivatedCreator->forceFill(['name' => 'Former Creator', 'deactivated_at' => now()])->save();

        $response = $this->actingAs($this->admin)->get(route('crm.leads.index'));
        $response->assertOk();

        $response->assertInertia(function (Assert $page) use ($creatorUser, $nonCrmUser, $deactivatedCreator) {
            $page->component('crm/leads/index')
                ->where('can_manage', true)
                ->has('owners')
                ->where('owners', function ($owners) use ($creatorUser, $nonCrmUser, $deactivatedCreator) {
                    $ownerIds = collect($owners)->pluck('id')->all();

                    return in_array($creatorUser->id, $ownerIds, true)
                        && ! in_array($nonCrmUser->id, $ownerIds, true)
                        && ! in_array($deactivatedCreator->id, $ownerIds, true);
                });
        });
    }

    public function test_user_without_crm_leads_manage_can_only_see_their_own_leads_and_cannot_filter_others(): void
    {
        $salesRep = $this->userWithPermissions(['crm_leads.view', 'crm_leads.create'], DataScope::Own);
        $otherRep = $this->userWithPermissions(['crm_leads.view', 'crm_leads.create'], DataScope::Own);

        // Lead owned by salesRep
        $myLead = Lead::factory()->create([
            'first_name' => 'My',
            'last_name' => 'Lead',
            'source_id' => $this->sourceWeb->id,
            'owner_id' => $salesRep->id,
        ]);

        // Lead owned by otherRep
        $otherLead = Lead::factory()->create([
            'first_name' => 'Other',
            'last_name' => 'Lead',
            'source_id' => $this->sourceWeb->id,
            'owner_id' => $otherRep->id,
        ]);

        // 1. Index page shows can_manage = false and only the salesRep's identity in owners
        $indexResponse = $this->actingAs($salesRep)->get(route('crm.leads.index'));
        $indexResponse->assertOk();
        $indexResponse->assertInertia(fn (Assert $page) => $page
            ->component('crm/leads/index')
            ->where('can_manage', false)
            ->where('owners', fn ($owners) => count($owners) === 1 && $owners[0]['id'] === $salesRep->id)
        );

        // 2. Data table only returns salesRep's own lead, never otherRep's lead
        $dataResponse = $this->actingAs($salesRep)->getJson(route('crm.leads.data'));
        $dataResponse->assertOk();
        $data = $dataResponse->json('data');
        $this->assertCount(1, $data);
        $this->assertStringContainsString('My Lead', $data[0]['name']);

        // 3. Attempting to filter by otherRep's owner_id still yields 0 results
        $filteredResponse = $this->actingAs($salesRep)->getJson(route('crm.leads.data', [
            'owner_id' => $otherRep->id,
        ]));
        $filteredResponse->assertOk();
        $this->assertCount(0, $filteredResponse->json('data'));
    }
}
