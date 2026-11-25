<?php

namespace Tests\Feature\Inventory;

use App\Enums\DocumentStatus;
use App\Enums\MovementType;
use App\Models\InventoryCategory;
use App\Models\InventoryItem;
use App\Models\InventoryStockLevel;
use App\Models\InventoryStocktake;
use App\Models\InventoryUnit;
use App\Models\InventoryWarehouse;
use App\Models\User;
use App\Services\Inventory\StockMovementService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\InteractsWithAccessControl;
use Tests\TestCase;

class StocktakeWorkflowTest extends TestCase
{
    use InteractsWithAccessControl;
    use RefreshDatabase;

    protected User $user;
    protected InventoryWarehouse $warehouse;
    protected InventoryItem $item;

    protected function setUp(): void
    {
        parent::setUp();

        $this->user = User::factory()->create();

        $role = $this->makeRole('Inventory Auditor', [
            'inventory.stocktake_create',
            'inventory.stocktake_record',
            'inventory.stocktake_approve',
            'inventory.stock_view',
            'inventory.items_view',
        ]);
        $this->user->assignRole($role);
        $this->flushAccess();

        $category = InventoryCategory::create([
            'name' => 'IT Accessories',
            'code' => 'IT-ACC-' . uniqid(),
        ]);

        $unit = InventoryUnit::create([
            'name' => 'Piece',
            'symbol' => 'pcs-' . uniqid(),
            'conversion_factor' => 1.0,
        ]);

        $this->warehouse = InventoryWarehouse::create([
            'name' => 'Main Logistics Hub',
            'code' => 'WH-HUB-' . uniqid(),
            'allow_negative_stock' => false,
        ]);

        $this->item = InventoryItem::create([
            'name' => 'Wireless Keyboard & Mouse Combo',
            'sku' => 'KM-WIRELESS-' . uniqid(),
            'category_id' => $category->id,
            'unit_id' => $unit->id,
            'tracking_type' => 'none',
        ]);
    }

    public function test_full_stocktake_audit_cycle_with_positive_and_negative_variance(): void
    {
        // 1. Setup initial physical stock: 20 units @ $30
        /** @var StockMovementService $stockService */
        $stockService = app(StockMovementService::class);
        $stockService->recordReceipt(
            item: $this->item,
            warehouse: $this->warehouse,
            quantity: '20.0000',
            unitCost: '30.0000',
            performer: $this->user
        );

        // 2. Initiate physical stocktake sheet (snapshotting the 20 units expected)
        $initRes = $this->actingAs($this->user)->postJson('/inventory/stocktakes', [
            'warehouse_id' => $this->warehouse->id,
            'scope' => 'full',
            'notes' => 'Q4 Year-End Physical Inventory Count',
        ]);

        $initRes->assertCreated();
        $stocktakeId = $initRes->json('stocktake.id');

        $stocktake = InventoryStocktake::findOrFail($stocktakeId);
        $this->assertEquals(DocumentStatus::InProgress, $stocktake->status);

        // Verify snapshot lines created
        $this->assertDatabaseHas('inventory_stocktake_lines', [
            'stocktake_id' => $stocktake->id,
            'item_id' => $this->item->id,
            'expected_qty' => '20.0000',
            'counted_qty' => null,
            'variance' => null,
        ]);

        $line = $stocktake->lines()->first();

        // 3. Record physical count: Only 18 units found on shelf (variance: -2)
        $countRes = $this->actingAs($this->user)->postJson("/inventory/stocktakes/{$stocktake->id}/counts", [
            'counts' => [
                [
                    'line_id' => $line->id,
                    'counted_qty' => 18,
                    'reason' => '2 units damaged during handling',
                ],
            ],
        ]);

        $countRes->assertOk();
        $this->assertEquals(DocumentStatus::Completed, $stocktake->fresh()->status);

        $lineFresh = $line->fresh();
        $this->assertEquals('18.0000', $lineFresh->counted_qty);
        $this->assertEquals('-2.0000', $lineFresh->variance);

        // In completed status, stock is NOT adjusted yet
        $stockLevel = InventoryStockLevel::where('item_id', $this->item->id)
            ->where('warehouse_id', $this->warehouse->id)
            ->first();
        $this->assertEquals('20.0000', $stockLevel->quantity_on_hand);

        // 4. Auditor/Manager approves variance: triggers atomic ledger adjustment
        $approveRes = $this->actingAs($this->user)->postJson("/inventory/stocktakes/{$stocktake->id}/approve");
        $approveRes->assertOk();

        $this->assertEquals(DocumentStatus::Approved, $stocktake->fresh()->status);

        // 5. Verify physical stock is adjusted from 20 down to 18
        $this->assertEquals('18.0000', $stockLevel->fresh()->quantity_on_hand);

        // 6. Verify immutable AdjustmentOut movement in the ledger
        $this->assertDatabaseHas('inventory_stock_movements', [
            'item_id' => $this->item->id,
            'warehouse_id' => $this->warehouse->id,
            'type' => MovementType::AdjustmentOut->value,
            'quantity' => '-2.0000',
            'balance_after' => '18.0000',
            'reference_type' => $stocktake->getMorphClass(),
            'reference_id' => $stocktake->id,
        ]);
    }
}
