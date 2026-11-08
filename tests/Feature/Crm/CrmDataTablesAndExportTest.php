<?php

namespace Tests\Feature\Crm;

use App\Enums\ActivityStatus;
use App\Enums\ActivityType;
use App\Enums\CustomerPartyType;
use App\Models\Activity;
use App\Models\Contact;
use App\Models\Customer;
use App\Models\Opportunity;
use App\Models\Organization;
use App\Models\PipelineStage;
use App\Models\User;
use Database\Seeders\CrmReferenceSeeder;
use Database\Seeders\LookupSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\CreatesCrmUsers;
use Tests\TestCase;

class CrmDataTablesAndExportTest extends TestCase
{
    use CreatesCrmUsers;
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
        $this->seed(LookupSeeder::class);
        $this->seed(CrmReferenceSeeder::class);

        $this->admin = $this->crmUser();
    }

    public function test_organization_datatable_and_export(): void
    {
        $org = Organization::factory()->create([
            'name' => 'Acme Corporation',
            'industry' => 'Technology',
            'city' => 'Nairobi',
            'owner_id' => $this->admin->id,
        ]);

        Organization::factory()->create([
            'name' => 'Beta Logistics',
            'industry' => 'Logistics',
            'city' => 'Mombasa',
            'owner_id' => $this->admin->id,
        ]);

        // DataTable search
        $response = $this->actingAs($this->admin)->getJson(route('crm.organizations.data', [
            'search' => ['value' => 'Acme'],
        ]));

        $response->assertOk();
        $data = $response->json('data');
        $this->assertCount(1, $data);
        $this->assertStringContainsString('Acme Corporation', $data[0]['name']);
        $this->assertStringContainsString('/crm/organizations/'.$org->id, $data[0]['actions']);

        // CSV export
        $csvResponse = $this->actingAs($this->admin)->get(route('crm.organizations.export', [
            'format' => 'csv',
            'industry' => 'Technology',
        ]));
        $csvResponse->assertOk();
        $csvResponse->assertHeader('content-type', 'text/csv; charset=UTF-8');

        // XLSX export
        $xlsxResponse = $this->actingAs($this->admin)->get(route('crm.organizations.export', [
            'format' => 'xlsx',
        ]));
        $xlsxResponse->assertOk();
        $xlsxResponse->assertHeader('content-type', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
    }

    public function test_contact_datatable_and_export(): void
    {
        $org = Organization::factory()->create(['owner_id' => $this->admin->id]);

        $contact = Contact::factory()->create([
            'first_name' => 'Jane',
            'last_name' => 'Doe',
            'organization_id' => $org->id,
            'owner_id' => $this->admin->id,
        ]);

        Contact::factory()->create([
            'first_name' => 'John',
            'last_name' => 'Smith',
            'owner_id' => $this->admin->id,
        ]);

        // DataTable search
        $response = $this->actingAs($this->admin)->getJson(route('crm.contacts.data', [
            'search' => ['value' => 'Jane'],
        ]));

        $response->assertOk();
        $data = $response->json('data');
        $this->assertCount(1, $data);
        $this->assertStringContainsString('Jane Doe', $data[0]['name']);
        $this->assertStringContainsString('/crm/contacts/'.$contact->id, $data[0]['actions']);

        // Filter by organization
        $filterResponse = $this->actingAs($this->admin)->getJson(route('crm.contacts.data', [
            'organization_id' => $org->id,
        ]));
        $filterResponse->assertOk();
        $this->assertCount(1, $filterResponse->json('data'));

        // CSV export
        $csvResponse = $this->actingAs($this->admin)->get(route('crm.contacts.export', [
            'format' => 'csv',
        ]));
        $csvResponse->assertOk();
        $csvResponse->assertHeader('content-type', 'text/csv; charset=UTF-8');
    }

    public function test_customer_datatable_and_export(): void
    {
        $org = Organization::factory()->create(['owner_id' => $this->admin->id]);
        $customer = Customer::factory()->create([
            'party_type' => CustomerPartyType::Organization,
            'organization_id' => $org->id,
            'status' => 'active',
            'owner_id' => $this->admin->id,
        ]);

        $contact = Contact::factory()->create(['owner_id' => $this->admin->id]);
        Customer::factory()->create([
            'party_type' => CustomerPartyType::Individual,
            'contact_id' => $contact->id,
            'status' => 'inactive',
            'owner_id' => $this->admin->id,
        ]);

        // DataTable filter by status
        $response = $this->actingAs($this->admin)->getJson(route('crm.customers.data', [
            'status' => 'active',
        ]));

        $response->assertOk();
        $data = $response->json('data');
        $this->assertCount(1, $data);
        $this->assertStringContainsString('/crm/customers/'.$customer->id, $data[0]['actions']);

        // CSV export
        $csvResponse = $this->actingAs($this->admin)->get(route('crm.customers.export', [
            'format' => 'csv',
            'party_type' => 'organization',
        ]));
        $csvResponse->assertOk();
        $csvResponse->assertHeader('content-type', 'text/csv; charset=UTF-8');
    }

    public function test_opportunity_datatable_and_export(): void
    {
        $stage1 = PipelineStage::query()->firstOrCreate(['slug' => 'discovery'], ['name' => 'Discovery', 'sort_order' => 1]);
        $stage2 = PipelineStage::query()->firstOrCreate(['slug' => 'closed-won'], ['name' => 'Closed Won', 'sort_order' => 5, 'is_won' => true]);

        $opp = Opportunity::factory()->create([
            'name' => 'Mega Enterprise Deal',
            'pipeline_stage_id' => $stage1->id,
            'estimated_amount' => 75000,
            'owner_id' => $this->admin->id,
        ]);

        Opportunity::factory()->create([
            'name' => 'Small Support Contract',
            'pipeline_stage_id' => $stage2->id,
            'estimated_amount' => 5000,
            'owner_id' => $this->admin->id,
        ]);

        // DataTable filter by stage
        $response = $this->actingAs($this->admin)->getJson(route('crm.opportunities.data', [
            'stage' => $stage1->id,
        ]));

        $response->assertOk();
        $data = $response->json('data');
        $this->assertCount(1, $data);
        $this->assertStringContainsString('Mega Enterprise Deal', $data[0]['name']);
        $this->assertStringContainsString('/crm/opportunities/'.$opp->id, $data[0]['actions']);

        // CSV export
        $csvResponse = $this->actingAs($this->admin)->get(route('crm.opportunities.export', [
            'format' => 'csv',
        ]));
        $csvResponse->assertOk();
        $csvResponse->assertHeader('content-type', 'text/csv; charset=UTF-8');
    }

    public function test_activity_datatable_and_export(): void
    {
        $activity = Activity::factory()->create([
            'subject' => 'Call with Decision Maker',
            'type' => ActivityType::Call,
            'status' => ActivityStatus::Open,
            'assigned_to_id' => $this->admin->id,
            'owner_id' => $this->admin->id,
        ]);

        Activity::factory()->create([
            'subject' => 'Follow up on proposal',
            'type' => ActivityType::Task,
            'status' => ActivityStatus::Completed,
            'owner_id' => $this->admin->id,
        ]);

        // DataTable filter by type
        $response = $this->actingAs($this->admin)->getJson(route('crm.activities.data', [
            'type' => 'call',
        ]));

        $response->assertOk();
        $data = $response->json('data');
        $this->assertCount(1, $data);
        $this->assertStringContainsString('Call with Decision Maker', $data[0]['subject']);
        $this->assertStringContainsString('/crm/activities/'.$activity->id, $data[0]['actions']);

        // CSV export
        $csvResponse = $this->actingAs($this->admin)->get(route('crm.activities.export', [
            'format' => 'csv',
        ]));
        $csvResponse->assertOk();
        $csvResponse->assertHeader('content-type', 'text/csv; charset=UTF-8');
    }
}
