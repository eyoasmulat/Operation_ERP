<?php

namespace Tests\Feature\Inventory;

use App\Enums\ItemCondition;
use App\Enums\ItemStatus;
use App\Models\EmployeeProfile;
use App\Models\InventoryCategory;
use App\Models\InventoryItem;
use App\Models\InventoryWarehouse;
use App\Models\User;
use App\Services\Inventory\AssignmentService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use InvalidArgumentException;
use Tests\TestCase;

class AssignmentWorkflowTest extends TestCase
{
    use RefreshDatabase;

    private function individualItem(): InventoryItem
    {
        $category = InventoryCategory::create([
            'name' => 'Laptops',
            'code' => 'LAPT',
        ]);
        $warehouse = InventoryWarehouse::create([
            'code' => 'WH1',
            'name' => 'Main Warehouse',
            'location' => 'Main Building',
        ]);

        return InventoryItem::create([
            'name' => 'Dell Latitude',
            'category_id' => $category->id,
            'warehouse_id' => $warehouse->id,
            'unit' => 'pcs',
            'tracking_mode' => 'serial_number',
            'tracking_mode' => 'serial_number',
            'quantity' => '1',
        ]);
    }

    public function test_assignment_blocks_duplicates_and_return_restores_the_item(): void
    {
        $user = User::factory()->create();
        $employee = EmployeeProfile::factory()->create();
        $item = $this->individualItem();
        $service = app(AssignmentService::class);

        $assignment = $service->assign($item, ['employee_id' => $employee->id], $user);

        $this->assertSame(ItemStatus::Assigned, $item->fresh()->item_status);
        $this->assertSame($item->id, $assignment->active_item_id);

        try {
            $service->assign($item, ['employee_id' => $employee->id], $user);
            $this->fail('Expected a second active assignment to be rejected.');
        } catch (InvalidArgumentException) {
            $this->addToAssertionCount(1);
        }

        $returned = $service->returnItem(
            $assignment,
            ['condition_after' => ItemCondition::Damaged->value],
            $user
        );

        $this->assertNotNull($returned->returned_at);
        $this->assertSame(ItemStatus::Damaged, $item->fresh()->item_status);
        $this->assertSame(ItemCondition::Damaged, $item->fresh()->condition);
    }

    public function test_service_assigns_item_when_selected_warehouse_matches(): void
    {
        $user = User::factory()->create();
        $employee = EmployeeProfile::factory()->create();
        $item = $this->individualItem();
        $service = app(AssignmentService::class);

        $assignment = $service->assign($item, [
            'employee_id' => $employee->id,
            'warehouse_id' => $item->warehouse_id,
        ], $user);

        $this->assertModelExists($assignment);
        $this->assertSame(ItemStatus::Assigned, $item->fresh()->item_status);
    }

    public function test_service_rejects_item_from_another_warehouse(): void
    {
        $user = User::factory()->create();
        $employee = EmployeeProfile::factory()->create();
        $item = $this->individualItem();
        $otherWarehouse = InventoryWarehouse::create([
            'code' => 'WH2',
            'name' => 'Secondary Warehouse',
            'location' => 'Annex Building',
        ]);
        $service = app(AssignmentService::class);

        try {
            $service->assign($item, [
                'employee_id' => $employee->id,
                'warehouse_id' => $otherWarehouse->id,
            ], $user);
            $this->fail('Expected an item from another warehouse to be rejected.');
        } catch (InvalidArgumentException $exception) {
            $this->assertSame('The selected item does not belong to the selected warehouse.', $exception->getMessage());
        }

        $this->assertDatabaseCount('inventory_assignments', 0);
        $this->assertSame(ItemStatus::Available, $item->fresh()->item_status);
    }
}
