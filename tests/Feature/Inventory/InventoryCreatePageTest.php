<?php

namespace Tests\Feature\Inventory;

use App\Models\InventoryCategory;
use App\Models\InventoryWarehouse;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Concerns\InteractsWithAccessControl;
use Tests\TestCase;

class InventoryCreatePageTest extends TestCase
{
    use InteractsWithAccessControl;
    use RefreshDatabase;

    public function test_item_create_page_is_rendered_with_form_options(): void
    {
        $user = $this->userWithPermissions(['inventory.items_create']);

        $this->actingAs($user)->get('/inventory/items/create')
            ->assertOk()
            ->assertInertia(fn (Assert $page): Assert => $page
                ->component('inventory/items/create')
                ->has('categories')
                ->has('warehouses')
                ->has('units')
            );
    }

    public function test_warehouse_create_page_is_rendered_with_manager_options(): void
    {
        $user = $this->userWithPermissions(['inventory.warehouses_manage']);

        $this->actingAs($user)->get('/inventory/warehouses/create')
            ->assertOk()
            ->assertInertia(fn (Assert $page): Assert => $page
                ->component('inventory/warehouses/create')
                ->has('managers')
            );
    }

    public function test_material_request_create_page_is_rendered_with_form_options(): void
    {
        $user = $this->userWithPermissions(['inventory.requests_create']);

        $this->actingAs($user)->get('/inventory/material-requests/create')
            ->assertOk()
            ->assertInertia(fn (Assert $page): Assert => $page
                ->component('inventory/material-requests/create')
                ->has('warehouses')
                ->has('departments')
                ->has('items')
            );
    }

    public function test_assignment_create_page_is_rendered_with_form_options(): void
    {
        $user = $this->userWithPermissions(['inventory.assignments_manage']);

        $this->actingAs($user)->get('/inventory/assignments/create')
            ->assertOk()
            ->assertInertia(fn (Assert $page): Assert => $page
                ->component('inventory/assignments/create')
                ->has('employees')
                ->has('warehouses')
                ->has('available_items')
            );
    }

    public function test_maintenance_create_page_is_rendered_with_item_options(): void
    {
        $user = $this->userWithPermissions(['inventory.maintenance_manage']);

        $this->actingAs($user)->get('/inventory/maintenance/create')
            ->assertOk()
            ->assertInertia(fn (Assert $page): Assert => $page
                ->component('inventory/maintenance/create')
                ->has('items')
            );
    }

    public function test_item_create_page_requires_create_permission(): void
    {
        $user = $this->userWithPermissions(['inventory.items_view']);

        $this->actingAs($user)->get('/inventory/items/create')->assertForbidden();
    }

    public function test_inertia_item_submission_redirects_to_item_list(): void
    {
        $user = $this->userWithPermissions(['inventory.items_create']);
        $category = InventoryCategory::create([
            'name' => 'Office Supplies',
            'code' => 'OFFC',
            'track_individually' => false,
        ]);
        $warehouse = InventoryWarehouse::create([
            'code' => 'WH1',
            'name' => 'Main Warehouse',
            'location' => 'Main Building',
        ]);

        $this->actingAs($user)
            ->withHeader('X-Inertia', 'true')
            ->post('/inventory/items', [
                'name' => 'A4 Paper',
                'category_id' => $category->id,
                'warehouse_id' => $warehouse->id,
                'unit' => 'ream',
                'quantity' => 5,
            ])
            ->assertRedirect('/inventory/items');

        $this->assertDatabaseCount('inventory_items', 1);
    }
}
