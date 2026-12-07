<?php

namespace Tests\Feature\Inventory;

use App\Enums\MovementType;
use App\Models\InventoryCategory;
use App\Models\InventoryItem;
use App\Models\InventoryWarehouse;
use App\Services\Inventory\Exceptions\InsufficientStockException;
use App\Services\Inventory\StockMovementService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class StockEngineTest extends TestCase
{
    use RefreshDatabase;

    private function item(string $quantity): InventoryItem
    {
        $category = InventoryCategory::create([
            'name' => 'Consumables',
            'code' => 'CONS',
        ]);
        $warehouse = InventoryWarehouse::create([
            'code' => 'WH1',
            'name' => 'Main Warehouse',
            'location' => 'Main Building',
        ]);

        return InventoryItem::create([
            'name' => 'A4 Paper',
            'category_id' => $category->id,
            'warehouse_id' => $warehouse->id,
            'unit' => 'ream',
            'quantity' => $quantity,
        ]);
    }

    public function test_receipt_and_issue_update_item_balance_and_append_ledger_rows(): void
    {
        $item = $this->item('5');
        $service = app(StockMovementService::class);

        $receipt = $service->stockIn($item, '2.5');

        $this->assertSame(MovementType::Receipt, $receipt->type);
        $this->assertSame('7.5000', (string) $item->fresh()->quantity);

        $issue = $service->issue($item, '3');

        $this->assertSame(MovementType::Issue, $issue->type);
        $this->assertSame('4.5000', (string) $item->fresh()->quantity);
        $this->assertDatabaseCount('inventory_stock_movements', 2);
    }

    public function test_issue_beyond_on_hand_stock_is_rejected_without_writing_movement(): void
    {
        $item = $this->item('2');
        $service = app(StockMovementService::class);

        try {
            $service->issue($item, '3');
            $this->fail('Expected an InsufficientStockException.');
        } catch (InsufficientStockException) {
            $this->addToAssertionCount(1);
        }

        $this->assertSame('2.0000', (string) $item->fresh()->quantity);
        $this->assertDatabaseCount('inventory_stock_movements', 0);
    }

    public function test_reserved_quantity_is_not_available_to_issue(): void
    {
        $item = $this->item('10');
        $service = app(StockMovementService::class);

        $service->reserve($item, '8');

        $this->assertSame('10.0000', (string) $item->fresh()->quantity);
        $this->assertSame('8.0000', (string) $item->fresh()->reserved_quantity);

        try {
            $service->issue($item, '3');
            $this->fail('Expected an InsufficientStockException for reserved stock.');
        } catch (InsufficientStockException) {
            $this->addToAssertionCount(1);
        }

        $service->issueReserved($item, '3');

        $this->assertSame('7.0000', (string) $item->fresh()->quantity);
        $this->assertSame('5.0000', (string) $item->fresh()->reserved_quantity);
    }
}
