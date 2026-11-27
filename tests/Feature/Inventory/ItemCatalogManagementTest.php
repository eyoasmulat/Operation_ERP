<?php

namespace Tests\Feature\Inventory;

use App\Models\InventoryCategory;
use App\Models\InventoryItem;
use App\Models\InventoryItemType;
use App\Models\InventoryUnit;
use App\Models\InventoryWarehouse;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\Concerns\InteractsWithAccessControl;
use Tests\TestCase;

class ItemCatalogManagementTest extends TestCase
{
    use InteractsWithAccessControl;
    use RefreshDatabase;

    protected User $user;

    protected InventoryCategory $category;

    protected InventoryItemType $itemType;

    protected InventoryUnit $unit;

    protected InventoryWarehouse $warehouse;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('public');

        $this->user = User::factory()->create();

        $role = $this->makeRole('Inventory Admin Test Role', [
            'inventory.items_view',
            'inventory.items_create',
            'inventory.items_edit',
            'inventory.categories_manage',
        ]);
        $this->user->assignRole($role);
        $this->flushAccess();

        $this->category = InventoryCategory::create([
            'name' => 'Computer Hardware',
            'code' => 'CHW',
            'is_active' => true,
        ]);

        $this->itemType = InventoryItemType::create([
            'name' => 'Physical Goods',
            'code' => 'PGD',
            'is_active' => true,
        ]);

        $this->unit = InventoryUnit::create([
            'name' => 'Pieces',
            'symbol' => 'pcs',
        ]);

        $this->warehouse = InventoryWarehouse::create([
            'name' => 'Central Hub',
            'code' => 'WH-MAIN',
            'is_active' => true,
        ]);
    }

    public function test_item_types_crud_workflow(): void
    {
        // 1. Index page
        $res = $this->actingAs($this->user)->get(route('inventory.item-types.index'));
        $res->assertOk();

        // 2. Data endpoint
        $dataRes = $this->actingAs($this->user)->get(route('inventory.item-types.data'), ['HTTP_X-Requested-With' => 'XMLHttpRequest']);
        $dataRes->assertOk();
        $this->assertNotEmpty($dataRes->json('data'));
        $firstRowActions = $dataRes->json('data.0.actions');
        $this->assertStringContainsString('data-action="edit"', $firstRowActions);
        $this->assertStringContainsString('data-action="delete"', $firstRowActions);

        // 3. Store
        $storeRes = $this->actingAs($this->user)->postJson(route('inventory.item-types.store'), [
            'name' => 'Spare Parts',
            'code' => 'SPR',
            'description' => 'Replacement parts and assemblies',
            'is_active' => true,
        ]);
        $storeRes->assertCreated();
        $this->assertDatabaseHas('inventory_item_types', ['code' => 'SPR']);

        $typeId = $storeRes->json('type.id');

        // 4. Update
        $updateRes = $this->actingAs($this->user)->putJson(route('inventory.item-types.update', $typeId), [
            'name' => 'Critical Spare Parts',
            'code' => 'SPR',
            'description' => 'Updated description',
            'is_active' => true,
        ]);
        $updateRes->assertOk();
        $this->assertDatabaseHas('inventory_item_types', ['id' => $typeId, 'name' => 'Critical Spare Parts']);

        // 5. Destroy
        $destroyRes = $this->actingAs($this->user)->deleteJson(route('inventory.item-types.destroy', $typeId));
        $destroyRes->assertOk();
        $this->assertDatabaseMissing('inventory_item_types', ['id' => $typeId]);
    }

    public function test_categories_crud_workflow(): void
    {
        // 1. Index
        $res = $this->actingAs($this->user)->get(route('inventory.categories.index'));
        $res->assertOk();

        // 2. Data
        $dataRes = $this->actingAs($this->user)->get(route('inventory.categories.data'), ['HTTP_X-Requested-With' => 'XMLHttpRequest']);
        $dataRes->assertOk();
        $this->assertNotEmpty($dataRes->json('data'));
        $firstRowActions = $dataRes->json('data.0.actions');
        $this->assertStringContainsString('data-action="edit"', $firstRowActions);
        $this->assertStringContainsString('data-action="delete"', $firstRowActions);

        // 3. Store
        $storeRes = $this->actingAs($this->user)->postJson(route('inventory.categories.store'), [
            'name' => 'Office Supplies',
            'code' => 'OFS',
            'parent_id' => $this->category->id,
            'item_type_id' => $this->itemType->id,
            'description' => 'Office stationary and consumables',
            'is_active' => true,
        ]);
        $storeRes->assertCreated();
        $this->assertDatabaseHas('inventory_categories', [
            'code' => 'OFS',
            'item_type_id' => $this->itemType->id,
        ]);

        $catId = $storeRes->json('category.id');

        // 4. Update
        $updateRes = $this->actingAs($this->user)->putJson(route('inventory.categories.update', $catId), [
            'name' => 'Premium Office Supplies',
            'code' => 'OFS',
            'parent_id' => null,
            'item_type_id' => $this->itemType->id,
            'description' => 'Updated notes',
            'is_active' => true,
        ]);
        $updateRes->assertOk();
        $this->assertDatabaseHas('inventory_categories', ['id' => $catId, 'name' => 'Premium Office Supplies']);

        // 5. Destroy
        $destroyRes = $this->actingAs($this->user)->deleteJson(route('inventory.categories.destroy', $catId));
        $destroyRes->assertOk();
        $this->assertSoftDeleted('inventory_categories', ['id' => $catId]);
    }

    public function test_items_crud_with_image_upload_and_actions(): void
    {
        // 1. Index page
        $res = $this->actingAs($this->user)->get(route('inventory.items.index'));
        $res->assertOk();

        // 2. Store with real 1x1 PNG bytes
        $pngContent = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNk+M9QDwADhgGAWjR9awAAAABJRU5ErkJggg==');
        $image = UploadedFile::fake()->createWithContent('laptop.png', $pngContent);

        $storeRes = $this->actingAs($this->user)->post(route('inventory.items.store'), [
            'sku' => 'LAP-DELL-5420',
            'name' => 'Dell Latitude 5420',
            'category_id' => $this->category->id,
            'item_type_id' => $this->itemType->id,
            'unit_id' => $this->unit->id,
            'tracking_type' => 'serial',
            'reorder_level' => 5,
            'standard_cost' => 1200.00,
            'description' => '14-inch Business Laptop',
            'image' => $image,
        ], ['Accept' => 'application/json', 'X-Requested-With' => 'XMLHttpRequest']);

        $storeRes->assertCreated();
        $this->assertDatabaseHas('inventory_items', [
            'sku' => 'LAP-DELL-5420',
            'name' => 'Dell Latitude 5420',
        ]);

        $item = InventoryItem::where('sku', 'LAP-DELL-5420')->firstOrFail();
        $this->assertNotNull($item->image_path);
        Storage::disk('public')->assertExists($item->image_path);

        // 3. Show endpoint
        $showRes = $this->actingAs($this->user)->getJson(route('inventory.items.show', $item->id));
        $showRes->assertOk();
        $showRes->assertJsonPath('item.sku', 'LAP-DELL-5420');
        $showRes->assertJsonPath('item.category.name', 'Computer Hardware');

        // 4. Data endpoint renders actions: view, edit, delete
        $dataRes = $this->actingAs($this->user)->get(route('inventory.items.data'), ['HTTP_X-Requested-With' => 'XMLHttpRequest']);
        $dataRes->assertOk();
        $this->assertNotEmpty($dataRes->json('data'));
        $firstItemActions = $dataRes->json('data.0.actions');
        $this->assertStringContainsString('data-action="view"', $firstItemActions);
        $this->assertStringContainsString('data-action="edit"', $firstItemActions);
        $this->assertStringContainsString('data-action="delete"', $firstItemActions);

        // 5. Update endpoint with new image
        $newPngContent = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNkWPifDwAE/gH9mF2F6AAAAABJRU5ErkJggg==');
        $newImage = UploadedFile::fake()->createWithContent('laptop_new.png', $newPngContent);
        $oldImagePath = $item->image_path;

        $updateRes = $this->actingAs($this->user)->post(route('inventory.items.update', $item->id), [
            '_method' => 'PUT',
            'name' => 'Dell Latitude 5420 (Updated)',
            'category_id' => $this->category->id,
            'item_type_id' => $this->itemType->id,
            'unit_id' => $this->unit->id,
            'tracking_type' => 'serial',
            'reorder_level' => 8,
            'standard_cost' => 1250.00,
            'description' => 'Updated specifications',
            'image' => $newImage,
        ], ['Accept' => 'application/json', 'X-Requested-With' => 'XMLHttpRequest']);

        $updateRes->assertOk();
        $item->refresh();
        $this->assertEquals('Dell Latitude 5420 (Updated)', $item->name);
        $this->assertNotEquals($oldImagePath, $item->image_path);
        Storage::disk('public')->assertExists($item->image_path);

        // 6. Delete
        $destroyRes = $this->actingAs($this->user)->deleteJson(route('inventory.items.destroy', $item->id));
        $destroyRes->assertOk();
        $this->assertSoftDeleted('inventory_items', ['id' => $item->id]);
    }

    public function test_cannot_delete_category_or_type_with_linked_items(): void
    {
        $item = InventoryItem::create([
            'sku' => 'TEST-SKU-001',
            'name' => 'Test Item',
            'category_id' => $this->category->id,
            'item_type_id' => $this->itemType->id,
            'unit_id' => $this->unit->id,
            'tracking_type' => 'none',
        ]);

        // Attempt deleting category
        $catRes = $this->actingAs($this->user)->deleteJson(route('inventory.categories.destroy', $this->category->id));
        $catRes->assertStatus(422);
        $this->assertDatabaseHas('inventory_categories', ['id' => $this->category->id]);

        // Attempt deleting item type
        $typeRes = $this->actingAs($this->user)->deleteJson(route('inventory.item-types.destroy', $this->itemType->id));
        $typeRes->assertStatus(422);
        $this->assertDatabaseHas('inventory_item_types', ['id' => $this->itemType->id]);
    }
}
