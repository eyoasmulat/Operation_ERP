<?php

namespace Tests\Feature\Crm;

use App\Authorization\DataScope;
use App\Models\Permission;
use App\Models\Product;
use App\Models\User;
use Database\Seeders\CrmReferenceSeeder;
use Database\Seeders\LookupSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\CreatesCrmUsers;
use Tests\TestCase;

class ProductDataTablesAndExportTest extends TestCase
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
            ->filter(fn (string $name) => str_starts_with($name, 'crm_') || str_starts_with($name, 'system_settings.'))
            ->values()
            ->all();

        $this->user = $this->userWithPermissions($names, DataScope::All);
    }

    public function test_products_datatable_endpoint_returns_json(): void
    {
        Product::query()->delete();

        Product::factory()->create([
            'name' => 'Solar Panel Alpha',
            'sku' => 'SP-001',
            'is_active' => true,
        ]);
        Product::factory()->create([
            'name' => 'Inverter Beta',
            'sku' => 'INV-002',
            'is_active' => false,
        ]);

        $response = $this->actingAs($this->user)->getJson(route('crm.products.data'));

        $response->assertOk()
            ->assertJsonStructure(['data', 'recordsTotal', 'recordsFiltered', 'draw']);

        $this->assertCount(2, $response->json('data'));

        // Test filtering by active status
        $filteredResponse = $this->actingAs($this->user)->getJson(route('crm.products.data', ['status' => 'active']));
        $filteredResponse->assertOk();
        $this->assertCount(1, $filteredResponse->json('data'));
    }

    public function test_products_export_returns_streamed_csv(): void
    {
        Product::factory()->count(2)->create();

        $response = $this->actingAs($this->user)->get(route('crm.products.export', ['format' => 'csv']));

        $response->assertOk();
        $this->assertTrue(
            str_contains((string) $response->headers->get('content-type'), 'text/csv') ||
            str_contains((string) $response->headers->get('content-disposition'), '.csv')
        );
    }
}
