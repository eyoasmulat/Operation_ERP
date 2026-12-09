<?php

namespace Tests\Feature\Inventory;

use App\Models\InventoryCategory;
use App\Models\InventoryItem;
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
            ->assertInertia(
                fn (Assert $page): Assert => $page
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
            ->assertInertia(
                fn (Assert $page): Assert => $page
                    ->component('inventory/warehouses/create')
                    ->has('managers')
            );
    }

    public function test_material_request_create_page_is_rendered_with_form_options(): void
    {
        $user = $this->userWithPermissions(['inventory.requests_create']);

        $this->actingAs($user)->get('/inventory/material-requests/create')
            ->assertOk()
            ->assertInertia(
                fn (Assert $page): Assert => $page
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
            ->assertInertia(
                fn (Assert $page): Assert => $page
                    ->component('inventory/assignments/create')
                    ->has('employees')
                    ->has('warehouses')
                    ->has('available_items')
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
                'tracking_mode' => 'quantity',
            ])
            ->assertRedirect('/inventory/items');

        $this->assertDatabaseCount('inventory_items', 1);
    }

    public function test_item_create_page_accepts_safe_return_to_and_rejects_external_urls(): void
    {
        $user = $this->userWithPermissions(['inventory.items_create']);

        $this->actingAs($user)
            ->get('/inventory/items/create?return_to=/procurement/requisitions/create&line_index=1&name=Projector')
            ->assertOk()
            ->assertInertia(
                fn (Assert $page): Assert => $page
                    ->component('inventory/items/create')
                    ->where('return_to', '/procurement/requisitions/create')
                    ->where('line_index', 1)
                    ->where('prefill_name', 'Projector')
            );

        $this->actingAs($user)
            ->get('/inventory/items/create?return_to=https://evil.example/phish')
            ->assertOk()
            ->assertInertia(
                fn (Assert $page): Assert => $page
                    ->component('inventory/items/create')
                    ->where('return_to', null)
            );
    }

    public function test_inertia_item_submission_with_return_to_redirects_back_to_requisition_form(): void
    {
        $user = $this->userWithPermissions(['inventory.items_create']);
        $category = InventoryCategory::create([
            'name' => 'IT Equipment',
            'code' => 'ITEQ',
        ]);
        $warehouse = InventoryWarehouse::create([
            'code' => 'WH-IT',
            'name' => 'IT Store',
            'location' => 'Building B',
        ]);

        $response = $this->actingAs($user)
            ->withHeader('X-Inertia', 'true')
            ->post('/inventory/items', [
                'name' => 'Epson Projector',
                'category_id' => $category->id,
                'warehouse_id' => $warehouse->id,
                'unit' => 'pcs',
                'quantity' => 2,
                'tracking_mode' => 'serial_number',
                'return_to' => '/procurement/requisitions/create',
                'line_index' => 2,
            ]);

        $item = InventoryItem::query()->where('name', 'Epson Projector')->firstOrFail();

        $response->assertRedirect("/procurement/requisitions/create?inventory_item_id={$item->id}&line_index=2");

        // Unsafe return_to must fall back cleanly to the items index.
        $this->actingAs($user)
            ->withHeader('X-Inertia', 'true')
            ->post('/inventory/items', [
                'name' => 'HDMI Cable',
                'category_id' => $category->id,
                'warehouse_id' => $warehouse->id,
                'unit' => 'pcs',
                'quantity' => 5,
                'tracking_mode' => 'quantity',
                'return_to' => '//evil.example/steal',
                'line_index' => 0,
            ])
            ->assertRedirect('/inventory/items');
    }
}
