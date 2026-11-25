<?php

namespace Tests\Feature\Inventory;

use App\Enums\DocumentStatus;
use App\Enums\MovementType;
use App\Models\InventoryCategory;
use App\Models\InventoryGoodsReceipt;
use App\Models\InventoryItem;
use App\Models\InventoryStockLevel;
use App\Models\InventoryStockMovement;
use App\Models\InventoryUnit;
use App\Models\InventoryWarehouse;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\InteractsWithAccessControl;
use Tests\TestCase;

class GoodsReceiptWorkflowTest extends TestCase
{
    use InteractsWithAccessControl;
    use RefreshDatabase;

    protected User $user;
    protected InventoryCategory $category;
    protected InventoryUnit $unit;
    protected InventoryWarehouse $warehouse;
    protected InventoryItem $item1;
    protected InventoryItem $item2;

    protected function setUp(): void
    {
        parent::setUp();

        $this->user = User::factory()->create();

        $role = $this->makeRole('Store Keeper Test Role', [
            'inventory.grn_create',
            'inventory.grn_post',
            'inventory.items_view',
        ]);
        $this->user->assignRole($role);
        $this->flushAccess();

        $this->category = InventoryCategory::create([
            'name' => 'Computers & Peripherals',
            'code' => 'COMP-' . uniqid(),
        ]);

        $this->unit = InventoryUnit::create([
            'name' => 'Piece',
            'symbol' => 'pcs-' . uniqid(),
            'conversion_factor' => 1.0,
        ]);

        $this->warehouse = InventoryWarehouse::create([
            'name' => 'Addis Main Store',
            'code' => 'WH-ADDIS-' . uniqid(),
            'allow_negative_stock' => false,
        ]);

        $this->item1 = InventoryItem::create([
            'name' => 'HP EliteBook 840 G8',
            'sku' => 'HP-840-' . uniqid(),
            'category_id' => $this->category->id,
            'unit_id' => $this->unit->id,
            'tracking_type' => 'none',
        ]);

        $this->item2 = InventoryItem::create([
            'name' => 'USB-C Docking Station',
            'sku' => 'DOCK-' . uniqid(),
            'category_id' => $this->category->id,
            'unit_id' => $this->unit->id,
            'tracking_type' => 'none',
        ]);
    }

    public function test_can_create_goods_receipt_as_draft(): void
    {
        $payload = [
            'warehouse_id' => $this->warehouse->id,
            'supplier_ref' => 'INV-SUPPLIER-2026-001',
            'received_at' => now()->toIso8601String(),
            'notes' => 'Received from regional tech distributor',
            'lines' => [
                [
                    'item_id' => $this->item1->id,
                    'quantity' => 10,
                    'unit_cost' => 1200.00,
                ],
                [
                    'item_id' => $this->item2->id,
                    'quantity' => 15,
                    'unit_cost' => 250.00,
                ],
            ],
        ];

        $response = $this->actingAs($this->user)->postJson('/inventory/goods-receipts', $payload);

        $response->assertCreated();
        $response->assertJsonPath('receipt.status', 'draft');
        $response->assertJsonPath('receipt.warehouse_id', $this->warehouse->id);

        $this->assertDatabaseHas('inventory_goods_receipts', [
            'supplier_ref' => 'INV-SUPPLIER-2026-001',
            'status' => 'draft',
        ]);

        $this->assertDatabaseHas('inventory_goods_receipt_lines', [
            'item_id' => $this->item1->id,
            'quantity' => '10.0000',
            'unit_cost' => '1200.0000',
        ]);

        // In draft mode, stock levels must NOT be updated yet
        $this->assertDatabaseMissing('inventory_stock_levels', [
            'item_id' => $this->item1->id,
            'warehouse_id' => $this->warehouse->id,
        ]);
    }

    public function test_posting_goods_receipt_atomically_updates_stock_levels_and_ledger(): void
    {
        // 1. Create a draft receipt
        $receipt = InventoryGoodsReceipt::create([
            'receipt_no' => 'GRN-2026-000099',
            'warehouse_id' => $this->warehouse->id,
            'supplier_ref' => 'SUPP-99',
            'received_at' => now(),
            'status' => DocumentStatus::Draft,
            'received_by' => $this->user->id,
        ]);

        $receipt->lines()->create([
            'item_id' => $this->item1->id,
            'quantity' => '10.0000',
            'unit_cost' => '100.0000',
        ]);

        $receipt->lines()->create([
            'item_id' => $this->item2->id,
            'quantity' => '20.0000',
            'unit_cost' => '50.0000',
        ]);

        // 2. Post the receipt
        $response = $this->actingAs($this->user)->postJson("/inventory/goods-receipts/{$receipt->id}/post");

        $response->assertOk();
        $response->assertJsonPath('receipt.status', 'posted');

        // 3. Verify GRN status changed
        $this->assertDatabaseHas('inventory_goods_receipts', [
            'id' => $receipt->id,
            'status' => 'posted',
            'posted_by' => $this->user->id,
        ]);

        // 4. Verify Stock Levels were updated accurately
        $this->assertDatabaseHas('inventory_stock_levels', [
            'item_id' => $this->item1->id,
            'warehouse_id' => $this->warehouse->id,
            'quantity_on_hand' => '10.0000',
            'average_cost' => '100.0000',
        ]);

        $this->assertDatabaseHas('inventory_stock_levels', [
            'item_id' => $this->item2->id,
            'warehouse_id' => $this->warehouse->id,
            'quantity_on_hand' => '20.0000',
            'average_cost' => '50.0000',
        ]);

        // 5. Verify Immutable Movements created with polymorphic link to the GRN
        $this->assertDatabaseHas('inventory_stock_movements', [
            'item_id' => $this->item1->id,
            'warehouse_id' => $this->warehouse->id,
            'type' => MovementType::Receipt->value,
            'quantity' => '10.0000',
            'unit_cost' => '100.0000',
            'balance_after' => '10.0000',
            'reference_type' => $receipt->getMorphClass(),
            'reference_id' => $receipt->id,
        ]);

        $this->assertDatabaseHas('inventory_stock_movements', [
            'item_id' => $this->item2->id,
            'warehouse_id' => $this->warehouse->id,
            'type' => MovementType::Receipt->value,
            'quantity' => '20.0000',
            'unit_cost' => '50.0000',
            'balance_after' => '20.0000',
            'reference_type' => $receipt->getMorphClass(),
            'reference_id' => $receipt->id,
        ]);
    }

    public function test_cannot_post_already_posted_goods_receipt(): void
    {
        $receipt = InventoryGoodsReceipt::create([
            'receipt_no' => 'GRN-2026-000100',
            'warehouse_id' => $this->warehouse->id,
            'received_at' => now(),
            'status' => DocumentStatus::Posted,
            'received_by' => $this->user->id,
            'posted_by' => $this->user->id,
            'posted_at' => now(),
        ]);

        $response = $this->actingAs($this->user)->postJson("/inventory/goods-receipts/{$receipt->id}/post");

        $response->assertStatus(422);
    }
}
