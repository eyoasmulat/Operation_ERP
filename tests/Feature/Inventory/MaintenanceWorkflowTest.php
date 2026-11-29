<?php

namespace Tests\Feature\Inventory;

use App\Enums\ItemStatus;
use App\Enums\MaintenanceStatus;
use App\Models\InventoryCategory;
use App\Models\InventoryItem;
use App\Models\InventoryWarehouse;
use App\Models\User;
use App\Services\Inventory\MaintenanceService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use InvalidArgumentException;
use Tests\TestCase;

class MaintenanceWorkflowTest extends TestCase
{
    use RefreshDatabase;

    private function item(bool $individual): InventoryItem
    {
        $category = InventoryCategory::create([
            'name' => $individual ? 'Equipment' : 'Consumables',
            'code' => $individual ? 'EQPT' : 'CONS',
            'track_individually' => $individual,
        ]);
        $warehouse = InventoryWarehouse::create([
            'code' => 'WH1',
            'name' => 'Main Warehouse',
            'location' => 'Main Building',
        ]);

        return InventoryItem::create([
            'name' => $individual ? 'Projector' : 'Paper',
            'category_id' => $category->id,
            'warehouse_id' => $warehouse->id,
            'unit' => 'pcs',
            'quantity' => $individual ? '1' : '10',
        ]);
    }

    public function test_start_and_complete_maintenance_update_the_item_status(): void
    {
        $user = User::factory()->create();
        $item = $this->item(true);
        $service = app(MaintenanceService::class);

        $maintenance = $service->create($item, ['issue' => 'No power'], $user);
        $started = $service->start($maintenance, $user);

        $this->assertSame(MaintenanceStatus::InProgress, $started->status);
        $this->assertSame(ItemStatus::UnderMaintenance, $item->fresh()->item_status);

        $completed = $service->complete($started, $user, ['work_performed' => 'Replaced power supply']);

        $this->assertSame(MaintenanceStatus::Completed, $completed->status);
        $this->assertSame(ItemStatus::Available, $item->fresh()->item_status);
    }

    public function test_maintenance_can_retire_an_item_when_completed(): void
    {
        $user = User::factory()->create();
        $item = $this->item(true);
        $service = app(MaintenanceService::class);

        $maintenance = $service->create($item, ['issue' => 'Physical damage'], $user);
        $service->complete($maintenance, $user, ['retire' => true]);

        $this->assertSame(ItemStatus::Retired, $item->fresh()->item_status);
    }

    public function test_quantity_based_item_cannot_have_maintenance(): void
    {
        $user = User::factory()->create();
        $item = $this->item(false);
        $service = app(MaintenanceService::class);

        try {
            $service->create($item, ['issue' => 'Damaged pack'], $user);
            $this->fail('Expected maintenance to be limited to individually managed items.');
        } catch (InvalidArgumentException) {
            $this->addToAssertionCount(1);
        }

        $this->assertDatabaseCount('inventory_maintenance', 0);
    }
}
