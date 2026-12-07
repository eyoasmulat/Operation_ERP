<?php

namespace Tests\Feature\Inventory;

use App\Enums\RequestStatus;
use App\Models\InventoryCategory;
use App\Models\InventoryItem;
use App\Models\InventoryStockMovement;
use App\Models\InventoryWarehouse;
use App\Models\User;
use App\Services\Inventory\MaterialRequestService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use InvalidArgumentException;
use Tests\TestCase;

class MaterialRequestWorkflowTest extends TestCase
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
            'name' => 'Printer Ink',
            'category_id' => $category->id,
            'warehouse_id' => $warehouse->id,
            'unit' => 'pcs',
            'quantity' => $quantity,
        ]);
    }

    public function test_approval_reserves_stock_and_issue_reduces_on_hand_once(): void
    {
        $user = User::factory()->create();
        $item = $this->item('10');
        $service = app(MaterialRequestService::class);

        $request = $service->create($user, ['warehouse_id' => $item->warehouse_id], [
            ['item_id' => $item->id, 'quantity' => '4'],
        ]);
        $service->submit($request, $user);
        $approved = $service->approve($request, $user);

        $this->assertSame(RequestStatus::Approved, $approved->status);
        $this->assertSame('4.0000', (string) $item->fresh()->reserved_quantity);
        $this->assertSame('10.0000', (string) $item->fresh()->quantity);

        $line = $approved->lines()->firstOrFail();
        $fulfilled = $service->issue($approved, $user, [$line->id => '4']);

        $this->assertSame(RequestStatus::Fulfilled, $fulfilled->status);
        $this->assertSame('6.0000', (string) $item->fresh()->quantity);
        $this->assertSame('0.0000', (string) $item->fresh()->reserved_quantity);
        $this->assertSame(1, InventoryStockMovement::query()->where('item_id', $item->id)->where('type', 'issue')->count());
    }

    public function test_rejection_requires_a_reason(): void
    {
        $user = User::factory()->create();
        $item = $this->item('5');
        $service = app(MaterialRequestService::class);

        $request = $service->create($user, ['warehouse_id' => $item->warehouse_id], [
            ['item_id' => $item->id, 'quantity' => '1'],
        ]);
        $service->submit($request, $user);

        try {
            $service->reject($request, $user, '   ');
            $this->fail('Expected a rejection reason to be required.');
        } catch (InvalidArgumentException) {
            $this->addToAssertionCount(1);
        }

        $this->assertSame(RequestStatus::Submitted, $request->fresh()->status);
    }
}
