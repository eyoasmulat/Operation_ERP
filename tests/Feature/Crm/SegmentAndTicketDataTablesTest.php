<?php

namespace Tests\Feature\Crm;

use App\Authorization\DataScope;
use App\Models\CrmSegment;
use App\Models\Customer;
use App\Models\Permission;
use App\Models\Ticket;
use App\Models\User;
use Database\Seeders\CrmReferenceSeeder;
use Database\Seeders\LookupSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\CreatesCrmUsers;
use Tests\TestCase;

class SegmentAndTicketDataTablesTest extends TestCase
{
    use CreatesCrmUsers;
    use RefreshDatabase;

    protected User $user;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(LookupSeeder::class);
        $this->seed(CrmReferenceSeeder::class);
        $this->syncPermissions();

        $names = Permission::query()->pluck('name')
            ->filter(fn (string $name) => str_starts_with($name, 'crm_'))
            ->push('tickets.view')
            ->values()
            ->all();

        $this->user = $this->userWithPermissions($names, DataScope::All);
    }

    public function test_segments_datatable_endpoint_returns_json(): void
    {
        CrmSegment::factory()->count(3)->create();

        $response = $this->actingAs($this->user)->getJson(route('crm.segments.data'));

        $response->assertOk()
            ->assertJsonStructure(['data', 'recordsTotal', 'recordsFiltered', 'draw']);

        $this->assertCount(3, $response->json('data'));
    }

    public function test_segments_export_csv_and_xlsx(): void
    {
        CrmSegment::factory()->count(2)->create();

        $csv = $this->actingAs($this->user)->get(route('crm.segments.export', ['format' => 'csv']));
        $csv->assertOk();
        $this->assertTrue(str_contains((string) $csv->headers->get('content-type'), 'text/csv'));

        $xlsx = $this->actingAs($this->user)->get(route('crm.segments.export', ['format' => 'xlsx']));
        $xlsx->assertOk();
        $this->assertTrue(str_contains((string) $xlsx->headers->get('content-type'), 'spreadsheetml'));
    }

    public function test_crm_tickets_datatable_and_export(): void
    {
        $customer = Customer::factory()->create();
        Ticket::factory()->create([
            'customer_id' => $customer->id,
            'title' => 'VIP Customer Inbound Request',
            'priority' => 'high',
            'status' => 'new',
        ]);

        $response = $this->actingAs($this->user)->getJson(route('crm.tickets.data'));
        $response->assertOk()
            ->assertJsonStructure(['data', 'recordsTotal', 'recordsFiltered']);
        $this->assertCount(1, $response->json('data'));

        $csv = $this->actingAs($this->user)->get(route('crm.tickets.export', ['format' => 'csv']));
        $csv->assertOk();
        $this->assertTrue(str_contains((string) $csv->headers->get('content-type'), 'text/csv'));
    }
}
