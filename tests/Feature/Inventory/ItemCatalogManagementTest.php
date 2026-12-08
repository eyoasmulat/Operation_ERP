<?php

namespace Tests\Feature\Inventory;

use App\Models\InventoryCategory;
use App\Models\InventoryItem;
use App\Models\InventoryWarehouse;
use App\Services\Inventory\StockMovementService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use InvalidArgumentException;
use Tests\Concerns\InteractsWithAccessControl;
use Tests\TestCase;

class ItemCatalogManagementTest extends TestCase
{
    use InteractsWithAccessControl;
    use RefreshDatabase;

    private function category(string $code): InventoryCategory
    {
        return InventoryCategory::create([
            'name' => 'Category '.$code,
            'code' => $code,
        ]);
    }

    private function warehouse(): InventoryWarehouse
    {
        return InventoryWarehouse::create([
            'code' => 'WH1',
            'name' => 'Main Warehouse',
            'location' => 'Main Building',
        ]);
    }

    public function test_category_crud_works_without_category_level_tracking_fields(): void
    {
        $user = $this->userWithPermissions(['inventory.categories_view', 'inventory.categories_manage']);

        $response = $this->actingAs($user)->postJson('/inventory/categories', [
            'name' => 'Computer Equipment',
            'code' => 'COMP',
            'description' => 'Computers and related equipment',
            'is_active' => true,
        ]);

        $response->assertCreated()
            ->assertJsonMissingPath('category.track_individually')
            ->assertJsonMissingPath('category.item_handling');

        $category = InventoryCategory::query()->where('code', 'COMP')->firstOrFail();
        $this->actingAs($user)->putJson("/inventory/categories/{$category->id}", [
            'name' => 'Computer Equipment',
            'code' => 'COMP',
            'is_active' => false,
        ])->assertOk();

        $this->assertFalse($category->fresh()->is_active);
        $this->assertFalse(Schema::hasColumn('inventory_categories', 'track_individually'));
    }

    public function test_serial_tracked_catalog_item_is_created_once_without_physical_stock(): void
    {
        Storage::fake('public');
        Storage::fake('local');

        $user = $this->userWithPermissions([
            'inventory.items_view',
            'inventory.items_create',
        ]);
        $category = $this->category('OFFC');
        $warehouse = $this->warehouse();

        $response = $this->actingAs($user)->postJson('/inventory/items', [
            'name' => 'Laptop',
            'category_id' => $category->id,
            'warehouse_id' => $warehouse->id,
            'unit' => 'pcs',
            'quantity' => 3,
            'tracking_mode' => 'serial_number',
        ]);

        $response->assertCreated()
            ->assertJsonCount(1, 'items');

        $items = InventoryItem::query()->where('category_id', $category->id)->get();

        $this->assertCount(1, $items);
        $this->assertSame('0.0000', (string) $items->first()->quantity);
        $this->assertSame(3.0, (float) $items->first()->expected_quantity);
        $this->assertSame('serial_number', $items->first()->tracking_mode);
        $this->assertMatchesRegularExpression('/^AIT-OFFC-\d{6}$/', $items->first()->code);
        $this->assertDatabaseCount('inventory_stock_movements', 0);
    }

    public function test_quantity_category_creates_one_item_with_full_quantity(): void
    {
        $user = $this->userWithPermissions([
            'inventory.items_view',
            'inventory.items_create',
        ]);
        $category = $this->category('OFFC');
        $warehouse = $this->warehouse();

        $response = $this->actingAs($user)->postJson('/inventory/items', [
            'name' => 'Office Paper',
            'category_id' => $category->id,
            'warehouse_id' => $warehouse->id,
            'unit' => 'ream',
            'quantity' => 12,
            'tracking_mode' => 'quantity',
        ]);

        $response->assertCreated()->assertJsonCount(1, 'items');

        $item = InventoryItem::query()->where('category_id', $category->id)->firstOrFail();

        $this->assertSame('0.0000', (string) $item->quantity);
        $this->assertSame(12.0, (float) $item->expected_quantity);
        $this->assertMatchesRegularExpression('/^AIT-OFFC-\d{6}$/', $item->code);
    }

    public function test_user_without_create_permission_cannot_create_items(): void
    {
        $user = $this->userWithPermissions(['inventory.items_view']);
        $category = $this->category('OFFC');
        $warehouse = $this->warehouse();

        $response = $this->actingAs($user)->postJson('/inventory/items', [
            'name' => 'Office Paper',
            'category_id' => $category->id,
            'warehouse_id' => $warehouse->id,
            'unit' => 'ream',
            'quantity' => 1,
            'tracking_mode' => 'quantity',
        ]);

        $response->assertForbidden();
        $this->assertDatabaseCount('inventory_items', 0);
    }

    public function test_serial_tracked_stock_cannot_be_added_outside_a_goods_receipt(): void
    {
        $user = $this->userWithPermissions(['inventory.items_view', 'inventory.items_create']);
        $category = $this->category('COMP');
        $warehouse = $this->warehouse();
        $this->actingAs($user)->postJson('/inventory/items', [
            'name' => 'Dell Computer',
            'category_id' => $category->id,
            'warehouse_id' => $warehouse->id,
            'unit' => 'pcs',
            'quantity' => 1,
            'tracking_mode' => 'serial_number',
        ])->assertCreated();

        $item = InventoryItem::query()->firstOrFail();

        try {
            app(StockMovementService::class)->stockIn($item, 1, $user);
            $this->fail('Expected serial tracked stock to require a Goods Receipt Note.');
        } catch (InvalidArgumentException $exception) {
            $this->assertSame('Serial tracked stock must be added through a posted Goods Receipt Note.', $exception->getMessage());
        }

        $this->assertSame('0.0000', (string) $item->fresh()->quantity);
        $this->assertDatabaseCount('inventory_stock_movements', 0);
    }
}
