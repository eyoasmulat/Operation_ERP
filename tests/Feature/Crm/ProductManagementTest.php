<?php

namespace Tests\Feature\Crm;

use App\Models\Lookup;
use App\Models\Opportunity;
use App\Models\OpportunityLineItem;
use App\Models\Product;
use Database\Seeders\CrmReferenceSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Concerns\CreatesCrmUsers;
use Tests\TestCase;

class ProductManagementTest extends TestCase
{
    use CreatesCrmUsers;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
        $this->seed(CrmReferenceSeeder::class);
    }

    public function test_products_index_requires_permission(): void
    {
        $this->get(route('crm.products.index'))->assertRedirect('/login');

        $this->actingAs($this->userWithPermissions(['crm_leads.view']))
            ->get(route('crm.products.index'))
            ->assertForbidden();

        $this->actingAs($this->crmUser())
            ->get(route('crm.products.index'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('crm/products/index')
                ->has('filters')
                ->has('currencies')
                ->has('types'));
    }

    public function test_can_create_a_product(): void
    {
        $admin = $this->crmUser();

        $this->actingAs($admin)
            ->post(route('crm.products.store'), [
                'name' => 'Enterprise Cloud Hosting',
                'sku' => 'SRV-CLOUD-01',
                'type' => 'subscription',
                'unit_price' => 499.00,
                'currency' => 'USD',
                'is_active' => true,
            ])
            ->assertSessionHasNoErrors()
            ->assertRedirect();

        $this->assertDatabaseHas('products', [
            'name' => 'Enterprise Cloud Hosting',
            'sku' => 'SRV-CLOUD-01',
            'type' => 'subscription',
        ]);
    }

    public function test_can_update_a_product(): void
    {
        $admin = $this->crmUser();
        $product = Product::factory()->create([
            'name' => 'Old Product Name',
            'unit_price' => 100,
        ]);

        $this->actingAs($admin)
            ->put(route('crm.products.update', $product), [
                'name' => 'Updated Product Name',
                'unit_price' => 150,
            ])
            ->assertSessionHasNoErrors()
            ->assertRedirect();

        $this->assertSame('Updated Product Name', $product->fresh()->name);
        $this->assertEquals(150, $product->fresh()->unit_price);
    }

    public function test_can_toggle_product_active_state(): void
    {
        $admin = $this->crmUser();
        $product = Product::factory()->create(['is_active' => true]);

        $this->actingAs($admin)
            ->patch(route('crm.products.toggle', $product))
            ->assertRedirect();

        $this->assertFalse($product->fresh()->is_active);

        $this->actingAs($admin)
            ->patch(route('crm.products.toggle', $product))
            ->assertRedirect();

        $this->assertTrue($product->fresh()->is_active);
    }

    public function test_deleting_product_referenced_by_opportunity_line_items_is_blocked(): void
    {
        $admin = $this->crmUser();
        $product = Product::factory()->create(['name' => 'Referenced Product']);

        $opportunity = Opportunity::factory()->create();
        OpportunityLineItem::query()->create([
            'opportunity_id' => $opportunity->id,
            'product_id' => $product->id,
            'quantity' => 1,
            'unit_price' => 50,
            'currency' => 'USD',
            'sort_order' => 0,
        ]);

        $this->actingAs($admin)
            ->delete(route('crm.products.destroy', $product))
            ->assertSessionHasErrors(['product']);

        $this->assertDatabaseHas('products', ['id' => $product->id]);
    }

    public function test_can_delete_unreferenced_product(): void
    {
        $admin = $this->crmUser();
        $product = Product::factory()->create(['name' => 'Unused Product']);

        $this->actingAs($admin)
            ->delete(route('crm.products.destroy', $product))
            ->assertSessionHasNoErrors()
            ->assertRedirect();

        $this->assertDatabaseMissing('products', ['id' => $product->id]);
    }

    public function test_dynamic_product_catalog_types(): void
    {
        $admin = $this->crmUser();

        Lookup::query()->create([
            'type' => 'product_types',
            'code' => 'managed_infrastructure',
            'name' => 'Managed Infrastructure',
            'color' => 'indigo',
            'is_active' => true,
            'position' => 10,
        ]);

        $this->actingAs($admin)
            ->get(route('crm.products.index'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('crm/products/index')
                ->where('types', fn ($types) => collect($types)->contains('value', 'managed_infrastructure'))
            );

        $this->actingAs($admin)
            ->post(route('crm.products.store'), [
                'name' => 'Dedicated Bare-Metal Cluster',
                'sku' => 'INFRA-BM-01',
                'type' => 'managed_infrastructure',
                'unit_price' => 1200.00,
                'currency' => 'USD',
                'is_active' => true,
            ])
            ->assertSessionHasNoErrors()
            ->assertRedirect();

        $this->assertDatabaseHas('products', [
            'name' => 'Dedicated Bare-Metal Cluster',
            'sku' => 'INFRA-BM-01',
            'type' => 'managed_infrastructure',
        ]);
    }
}
