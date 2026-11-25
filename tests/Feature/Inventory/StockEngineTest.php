<?php

namespace Tests\Feature\Inventory;

use App\Enums\MovementType;
use App\Models\InventoryCategory;
use App\Models\InventoryItem;
use App\Models\InventoryStockLevel;
use App\Models\InventoryStockMovement;
use App\Models\InventoryUnit;
use App\Models\InventoryWarehouse;
use App\Models\User;
use App\Services\Inventory\Exceptions\InsufficientStockException;
use App\Services\Inventory\StockMovementService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class StockEngineTest extends TestCase
{
    use RefreshDatabase;

    protected InventoryCategory $category;
    protected InventoryUnit $unit;
    protected InventoryWarehouse $warehouse;
    protected InventoryItem $item;
    protected User $user;
    protected StockMovementService $stockEngine;

    protected function setUp(): void
    {
        parent::setUp();

        $this->user = User::factory()->create();

        $this->category = InventoryCategory::create([
            'name' => 'General Hardware',
            'code' => 'HW-' . uniqid(),
        ]);

        $this->unit = InventoryUnit::create([
            'name' => 'Piece',
            'symbol' => 'pcs-' . uniqid(),
            'conversion_factor' => 1.0,
        ]);

        $this->warehouse = InventoryWarehouse::create([
            'name' => 'Central Store',
            'code' => 'WH-' . uniqid(),
            'allow_negative_stock' => false,
        ]);

        $this->item = InventoryItem::create([
            'name' => 'Ethernet Cable 5m',
            'sku' => 'ETH-' . uniqid(),
            'category_id' => $this->category->id,
            'unit_id' => $this->unit->id,
            'tracking_type' => 'none',
            'reorder_level' => 10,
        ]);

        $this->stockEngine = app(StockMovementService::class);
    }

    public function test_receiving_stock_initializes_stock_level_and_average_cost(): void
    {
        $movement = $this->stockEngine->recordReceipt(
            item: $this->item,
            warehouse: $this->warehouse,
            quantity: '10.0000',
            unitCost: '100.0000',
            performer: $this->user,
            reason: 'Initial supplier delivery'
        );

        $this->assertDatabaseHas('inventory_stock_levels', [
            'item_id' => $this->item->id,
            'warehouse_id' => $this->warehouse->id,
            'quantity_on_hand' => '10.0000',
            'average_cost' => '100.0000',
        ]);

        $this->assertEquals(MovementType::Receipt, $movement->type);
        $this->assertEquals('10.0000', (string) $movement->quantity);
        $this->assertEquals('100.0000', (string) $movement->unit_cost);
        $this->assertEquals('10.0000', (string) $movement->balance_after);
        $this->assertEquals('100.0000', (string) $movement->average_cost_after);
    }

    public function test_weighted_average_cost_recalculated_correctly_on_subsequent_receipt(): void
    {
        // 1. Receive 10 units at 100
        $this->stockEngine->recordReceipt(
            item: $this->item,
            warehouse: $this->warehouse,
            quantity: '10.0000',
            unitCost: '100.0000',
            performer: $this->user
        );

        // 2. Receive 10 units at 120 -> New Average = (1000 + 1200) / 20 = 110.0000
        $movement2 = $this->stockEngine->recordReceipt(
            item: $this->item,
            warehouse: $this->warehouse,
            quantity: '10.0000',
            unitCost: '120.0000',
            performer: $this->user
        );

        $stockLevel = InventoryStockLevel::where('item_id', $this->item->id)
            ->where('warehouse_id', $this->warehouse->id)
            ->first();

        $this->assertEquals('20.0000', (string) $stockLevel->quantity_on_hand);
        $this->assertEquals('110.0000', (string) $stockLevel->average_cost);
        $this->assertEquals('110.0000', (string) $movement2->average_cost_after);
    }

    public function test_issuing_stock_decreases_quantity_and_preserves_average_cost(): void
    {
        $this->stockEngine->recordReceipt($this->item, $this->warehouse, '10.0000', '100.0000', $this->user);
        $this->stockEngine->recordReceipt($this->item, $this->warehouse, '10.0000', '120.0000', $this->user);

        $issueMovement = $this->stockEngine->recordIssue(
            item: $this->item,
            warehouse: $this->warehouse,
            quantity: '5.0000',
            performer: $this->user,
            reason: 'Office networking deployment'
        );

        $stockLevel = InventoryStockLevel::where('item_id', $this->item->id)
            ->where('warehouse_id', $this->warehouse->id)
            ->first();

        $this->assertEquals('15.0000', (string) $stockLevel->quantity_on_hand);
        $this->assertEquals('110.0000', (string) $stockLevel->average_cost);
        $this->assertEquals('-5.0000', (string) $issueMovement->quantity);
        $this->assertEquals('110.0000', (string) $issueMovement->unit_cost);
        $this->assertEquals('15.0000', (string) $issueMovement->balance_after);
    }

    public function test_insufficient_stock_exception_thrown_when_attempting_to_overdraw(): void
    {
        $this->stockEngine->recordReceipt($this->item, $this->warehouse, '5.0000', '50.0000', $this->user);

        $this->expectException(InsufficientStockException::class);

        $this->stockEngine->recordIssue($this->item, $this->warehouse, '10.0000', $this->user);
    }

    public function test_warehouse_allowing_negative_stock_permits_overdraw(): void
    {
        $this->warehouse->update(['allow_negative_stock' => true]);

        $movement = $this->stockEngine->recordIssue($this->item, $this->warehouse, '5.0000', $this->user);

        $stockLevel = InventoryStockLevel::where('item_id', $this->item->id)
            ->where('warehouse_id', $this->warehouse->id)
            ->first();

        $this->assertEquals('-5.0000', (string) $stockLevel->quantity_on_hand);
        $this->assertEquals('-5.0000', (string) $movement->balance_after);
    }
}
