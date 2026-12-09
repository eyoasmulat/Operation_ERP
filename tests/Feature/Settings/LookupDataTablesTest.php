<?php

namespace Tests\Feature\Settings;

use App\Authorization\DataScope;
use App\Models\LeadSource;
use App\Models\User;
use Database\Seeders\LookupSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\CreatesCrmUsers;
use Tests\TestCase;

class LookupDataTablesTest extends TestCase
{
    use CreatesCrmUsers;
    use RefreshDatabase;

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(LookupSeeder::class);
        $this->syncPermissions();

        $this->user = $this->userWithPermissions([
            'system_settings.update',
            'crm_settings.manage',
        ], DataScope::All);
    }

    public function test_lookups_index_returns_ok(): void
    {
        $response = $this->actingAs($this->user)->get(route('settings.lookups.index', ['type' => 'lead_sources']));

        $response->assertOk();
    }

    public function test_lookups_datatable_endpoint_returns_json_for_lead_sources(): void
    {
        LeadSource::query()->create([
            'name' => 'Website Inbound',
            'code' => 'website_inbound',
            'color' => 'blue',
            'is_active' => true,
        ]);

        $response = $this->actingAs($this->user)->getJson(route('settings.lookups.data', ['type' => 'lead_sources']));

        $response->assertOk()
            ->assertJsonStructure(['data', 'recordsTotal', 'recordsFiltered', 'draw']);

        $this->assertGreaterThan(0, $response->json('recordsTotal'));
    }

    public function test_lookups_datatable_endpoint_returns_json_for_generic_lookup(): void
    {
        $response = $this->actingAs($this->user)->getJson(route('settings.lookups.data', ['type' => 'lead_statuses']));

        $response->assertOk()
            ->assertJsonStructure(['data', 'recordsTotal', 'recordsFiltered', 'draw']);

        $this->assertGreaterThan(0, $response->json('recordsTotal'));
    }

    public function test_lookups_export_returns_streamed_csv(): void
    {
        $response = $this->actingAs($this->user)->get(route('settings.lookups.export', [
            'type' => 'lead_sources',
            'format' => 'csv',
        ]));

        $response->assertOk();
        $this->assertTrue(
            str_contains((string) $response->headers->get('content-type'), 'text/csv') ||
            str_contains((string) $response->headers->get('content-disposition'), '.csv')
        );
    }

    public function test_crm_customer_user_without_crm_settings_manage_can_load_school_types_page_and_datatable(): void
    {
        $crmUser = $this->userWithPermissions([
            'crm_customers.view',
            'crm_customers.update',
        ], DataScope::All);

        $this->actingAs($crmUser)->get('/crm/schools/types')->assertOk();

        $this->actingAs($crmUser)
            ->getJson(route('settings.lookups.data', ['type' => 'school_types']))
            ->assertOk()
            ->assertJsonStructure(['data', 'recordsTotal', 'recordsFiltered', 'draw']);

        $this->actingAs($crmUser)
            ->getJson(route('settings.lookups.data', ['type' => 'school_document_types']))
            ->assertOk()
            ->assertJsonStructure(['data', 'recordsTotal', 'recordsFiltered', 'draw']);
    }
}
