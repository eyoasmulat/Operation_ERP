<?php

namespace Tests\Feature\Inventory;

use App\Models\InventoryCategory;
use App\Models\InventoryItem;
use App\Models\InventoryWarehouse;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\Concerns\InteractsWithAccessControl;
use Tests\TestCase;

class ItemCatalogManagementTest extends TestCase
{
    use InteractsWithAccessControl;
    use RefreshDatabase;

    private function category(string $code, bool $trackIndividually): InventoryCategory
    {
        return InventoryCategory::create([
            'name' => 'Category '.$code,
            'code' => $code,
            'track_individually' => $trackIndividually,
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

    public function test_individual_category_creates_one_item_per_quantity_with_generated_codes(): void
    {
        Storage::fake('public');
        Storage::fake('local');

        $user = $this->userWithPermissions([
            'inventory.items_view',
            'inventory.items_create',
        ]);
        $category = $this->category('OFFC', true);
        $warehouse = $this->warehouse();

        $response = $this->actingAs($user)->postJson('/inventory/items', [
            'name' => 'Laptop',
            'category_id' => $category->id,
            'warehouse_id' => $warehouse->id,
            'unit' => 'pcs',
            'quantity' => 3,
        ]);

        $response->assertCreated()
            ->assertJsonCount(3, 'items')
            ->assertJsonPath('message', '3 individual items created for [Laptop].');

        $items = InventoryItem::query()->where('category_id', $category->id)->get();

        $this->assertCount(3, $items);
        $this->assertTrue($items->every(
            fn (InventoryItem $item): bool => (string) $item->quantity === '1.0000'
                && preg_match('/^AIT-OFFC-\d{6}$/', $item->code) === 1
        ));
    }

    public function test_quantity_category_creates_one_item_with_full_quantity(): void
    {
        $user = $this->userWithPermissions([
            'inventory.items_view',
            'inventory.items_create',
        ]);
        $category = $this->category('OFFC', false);
        $warehouse = $this->warehouse();

        $response = $this->actingAs($user)->postJson('/inventory/items', [
            'name' => 'Office Paper',
            'category_id' => $category->id,
            'warehouse_id' => $warehouse->id,
            'unit' => 'ream',
            'quantity' => 12,
        ]);

        $response->assertCreated()->assertJsonCount(1, 'items');

        $item = InventoryItem::query()->where('category_id', $category->id)->firstOrFail();

        $this->assertSame('12.0000', (string) $item->quantity);
        $this->assertMatchesRegularExpression('/^AIT-OFFC-\d{6}$/', $item->code);
    }

    public function test_user_without_create_permission_cannot_create_items(): void
    {
        $user = $this->userWithPermissions(['inventory.items_view']);
        $category = $this->category('OFFC', false);
        $warehouse = $this->warehouse();

        $response = $this->actingAs($user)->postJson('/inventory/items', [
            'name' => 'Office Paper',
            'category_id' => $category->id,
            'warehouse_id' => $warehouse->id,
            'unit' => 'ream',
            'quantity' => 1,
        ]);

        $response->assertForbidden();
        $this->assertDatabaseCount('inventory_items', 0);
    }
}
