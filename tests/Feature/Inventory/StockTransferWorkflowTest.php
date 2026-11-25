<?php

namespace Tests\Feature\Inventory;

use App\Enums\DocumentStatus;
use App\Enums\MovementType;
use App\Models\InventoryCategory;
use App\Models\InventoryItem;
use App\Models\InventoryStockLevel;
use App\Models\InventoryTransfer;
use App\Models\InventoryUnit;
use App\Models\InventoryWarehouse;
use App\Models\User;
use App\Services\Inventory\StockMovementService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\InteractsWithAccessControl;
use Tests\TestCase;

class StockTransferWorkflowTest extends TestCase
{
    use InteractsWithAccessControl;
    use RefreshDatabase;

    protected User $user;
    protected InventoryWarehouse $sourceWarehouse;
    protected InventoryWarehouse $destWarehouse;
    protected InventoryItem $item;

    protected function setUp(): void
    {
        parent::setUp();

        $this->user = User::factory()->create();

        $role = $this->makeRole('Transfer Coordinator', [
            'inventory.transfers_create',
            'inventory.transfers_dispatch',
            'inventory.transfers_receive',
            'inventory.stock_view',
            'inventory.items_view',
        ]);
        $this->user->assignRole($role);
        $this->flushAccess();

        $category = InventoryCategory::create([
            'name' => 'Networking Hardware',
            'code' => 'NET-' . uniqid(),
        ]);

        $unit = InventoryUnit::create([
            'name' => 'Piece',
            'symbol' => 'pcs-' . uniqid(),
            'conversion_factor' => 1.0,
        ]);

        $this->sourceWarehouse = InventoryWarehouse::create([
            'name' => 'Addis Main Store',
            'code' => 'WH-ADDIS-' . uniqid(),
            'allow_negative_stock' => false,
        ]);

        $this->destWarehouse = InventoryWarehouse::create([
            'name' => 'Hawassa Regional Store',
            'code' => 'WH-HAW-' . uniqid(),
            'allow_negative_stock' => false,
        ]);

        $this->item = InventoryItem::create([
            'name' => 'Cisco 2960-X Switch 24-Port',
            'sku' => 'SW-2960X-' . uniqid(),
            'category_id' => $category->id,
            'unit_id' => $unit->id,
            'tracking_type' => 'none',
        ]);
    }

    public function test_can_create_transfer_as_draft(): void
    {
        $payload = [
            'from_warehouse_id' => $this->sourceWarehouse->id,
            'to_warehouse_id' => $this->destWarehouse->id,
            'notes' => 'Monthly inter-branch restocking',
            'lines' => [
                [
                    'item_id' => $this->item->id,
                    'quantity_sent' => 3,
                ],
            ],
        ];

        $response = $this->actingAs($this->user)->postJson('/inventory/transfers', $payload);

        $response->assertCreated();
        $response->assertJsonPath('transfer.status', 'draft');
        $response->assertJsonPath('transfer.from_warehouse_id', $this->sourceWarehouse->id);
        $response->assertJsonPath('transfer.to_warehouse_id', $this->destWarehouse->id);

        $this->assertDatabaseHas('inventory_transfers', [
            'from_warehouse_id' => $this->sourceWarehouse->id,
            'to_warehouse_id' => $this->destWarehouse->id,
            'status' => 'draft',
        ]);
    }

    public function test_full_inter_warehouse_transfer_lifecycle(): void
    {
        // 1. Stock source warehouse with 10 units @ $200 each
        /** @var StockMovementService $stockService */
        $stockService = app(StockMovementService::class);
        $stockService->recordReceipt(
            item: $this->item,
            warehouse: $this->sourceWarehouse,
            quantity: '10.0000',
            unitCost: '200.0000',
            performer: $this->user
        );

        // 2. Create draft transfer of 4 units
        $transfer = InventoryTransfer::create([
            'transfer_no' => 'TRF-2026-00001',
            'from_warehouse_id' => $this->sourceWarehouse->id,
            'to_warehouse_id' => $this->destWarehouse->id,
            'status' => DocumentStatus::Draft,
        ]);

        $line = $transfer->lines()->create([
            'item_id' => $this->item->id,
            'quantity_sent' => '4.0000',
            'quantity_received' => '0.0000',
        ]);

        // 3. Dispatch the transfer
        $dispatchRes = $this->actingAs($this->user)->postJson("/inventory/transfers/{$transfer->id}/dispatch");
        $dispatchRes->assertOk();

        // 4. Verify status is in_transit, source stock reduced from 10 to 6
        $this->assertEquals(DocumentStatus::InTransit, $transfer->fresh()->status);

        $sourceStock = InventoryStockLevel::where('item_id', $this->item->id)
            ->where('warehouse_id', $this->sourceWarehouse->id)
            ->first();
        $this->assertEquals('6.0000', $sourceStock->quantity_on_hand);

        // Verify TransferOut movement recorded
        $this->assertDatabaseHas('inventory_stock_movements', [
            'item_id' => $this->item->id,
            'warehouse_id' => $this->sourceWarehouse->id,
            'type' => MovementType::TransferOut->value,
            'quantity' => '-4.0000',
            'balance_after' => '6.0000',
        ]);

        // Line captured the moving unit cost ($200)
        $this->assertEquals('200.0000', $line->fresh()->unit_cost);

        // 5. Receive the transfer at destination warehouse
        $receiveRes = $this->actingAs($this->user)->postJson("/inventory/transfers/{$transfer->id}/receive");
        $receiveRes->assertOk();

        // 6. Verify status is received, destination stock is now 4 @ $200
        $this->assertEquals(DocumentStatus::Received, $transfer->fresh()->status);

        $destStock = InventoryStockLevel::where('item_id', $this->item->id)
            ->where('warehouse_id', $this->destWarehouse->id)
            ->first();
        $this->assertEquals('4.0000', $destStock->quantity_on_hand);
        $this->assertEquals('200.0000', $destStock->average_cost);

        // Verify TransferIn movement recorded
        $this->assertDatabaseHas('inventory_stock_movements', [
            'item_id' => $this->item->id,
            'warehouse_id' => $this->destWarehouse->id,
            'type' => MovementType::TransferIn->value,
            'quantity' => '4.0000',
            'unit_cost' => '200.0000',
            'balance_after' => '4.0000',
        ]);
    }
}
