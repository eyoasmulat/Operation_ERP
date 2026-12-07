<?php

namespace Tests\Feature\Inventory;

use App\Enums\TransferStatus;
use App\Models\InventoryCategory;
use App\Models\InventoryItem;
use App\Models\InventoryWarehouse;
use App\Models\User;
use App\Services\Inventory\TransferService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use InvalidArgumentException;
use Tests\TestCase;

class StockTransferWorkflowTest extends TestCase
{
    use RefreshDatabase;

    private function category(bool $trackIndividually): InventoryCategory
    {
        return InventoryCategory::create([
            'name' => $trackIndividually ? 'Equipment' : 'Consumables',
            'code' => $trackIndividually ? 'EQPT' : 'CONS',
            'track_individually' => $trackIndividually,
        ]);
    }

    private function warehouse(string $code, string $name): InventoryWarehouse
    {
        return InventoryWarehouse::create([
            'code' => $code,
            'name' => $name,
            'location' => $name,
        ]);
    }

    private function item(InventoryCategory $category, InventoryWarehouse $warehouse, string $quantity): InventoryItem
    {
        return InventoryItem::create([
            'name' => 'Transfer Stock',
            'category_id' => $category->id,
            'warehouse_id' => $warehouse->id,
            'unit' => 'pcs',
            'quantity' => $quantity,
        ]);
    }

    public function test_dispatch_and_receive_move_quantity_to_a_destination_row(): void
    {
        $user = User::factory()->create();
        $source = $this->warehouse('WH1', 'Main Warehouse');
        $destination = $this->warehouse('WH2', 'Annex Warehouse');
        $item = $this->item($this->category(false), $source, '8');
        $service = app(TransferService::class);

        $transfer = $service->create($user, [
            'item_id' => $item->id,
            'to_warehouse_id' => $destination->id,
            'quantity' => '3',
        ]);
        $service->dispatch($transfer, $user);

        $this->assertSame(TransferStatus::InTransit, $transfer->fresh()->status);
        $this->assertSame('5.0000', (string) $item->fresh()->quantity);

        $service->receive($transfer->fresh(), $user);

        $destinationItem = InventoryItem::query()
            ->where('product_key', $item->product_key)
            ->where('warehouse_id', $destination->id)
            ->firstOrFail();

        $this->assertSame('3.0000', (string) $destinationItem->quantity);
        $this->assertSame(TransferStatus::Received, $transfer->fresh()->status);
        $this->assertSame($destinationItem->id, $transfer->fresh()->destination_item_id);
    }

    public function test_individually_tracked_item_must_be_transferred_one_unit_at_a_time(): void
    {
        $user = User::factory()->create();
        $source = $this->warehouse('WH1', 'Main Warehouse');
        $destination = $this->warehouse('WH2', 'Annex Warehouse');
        $item = $this->item($this->category(true), $source, '1');
        $service = app(TransferService::class);

        try {
            $service->create($user, [
                'item_id' => $item->id,
                'to_warehouse_id' => $destination->id,
                'quantity' => '2',
            ]);
            $this->fail('Expected individually tracked items to be transferred one at a time.');
        } catch (InvalidArgumentException) {
            $this->addToAssertionCount(1);
        }

        $this->assertDatabaseCount('inventory_transfers', 0);
    }
}
