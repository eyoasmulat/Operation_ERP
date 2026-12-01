<?php

namespace Tests\Feature\Inventory;

use App\Enums\ItemStatus;
use App\Models\EmployeeProfile;
use App\Models\InventoryCategory;
use App\Models\InventoryItem;
use App\Models\InventoryWarehouse;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\InteractsWithAccessControl;
use Tests\TestCase;

class AssignmentWarehouseTest extends TestCase
{
    use InteractsWithAccessControl;
    use RefreshDatabase;

    public function test_available_items_endpoint_filters_by_warehouse_and_exposes_warehouse_id(): void
    {
        $user = $this->userWithPermissions(['inventory.assignments_view']);
        $category = $this->individuallyTrackedCategory();
        $mainWarehouse = $this->warehouse('WH1', 'Main Warehouse');
        $annexWarehouse = $this->warehouse('WH2', 'Annex Warehouse');
        $mainItem = $this->individualItem($mainWarehouse, $category, 'ITM-1', 'Dell Latitude');
        $this->individualItem($annexWarehouse, $category, 'ITM-2', 'Lenovo ThinkPad');

        $this->actingAs($user)
            ->getJson(route('inventory.assignments.available-items', ['warehouse_id' => $mainWarehouse->id]))
            ->assertOk()
            ->assertJsonCount(1, 'items')
            ->assertJsonPath('items.0.id', $mainItem->id)
            ->assertJsonPath('items.0.warehouse_id', $mainWarehouse->id);
    }

    public function test_assign_endpoint_requires_warehouse_id(): void
    {
        $user = $this->userWithPermissions(['inventory.assignments_manage']);
        $employee = EmployeeProfile::factory()->create();
        $item = $this->individualItem(
            $this->warehouse('WH1', 'Main Warehouse'),
            $this->individuallyTrackedCategory(),
            'ITM-1',
            'Dell Latitude'
        );

        $this->actingAs($user)
            ->postJson('/inventory/assignments', [
                'item_id' => $item->id,
                'employee_id' => $employee->id,
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('warehouse_id');

        $this->assertDatabaseCount('inventory_assignments', 0);
    }

    public function test_assign_endpoint_accepts_an_item_from_the_selected_warehouse(): void
    {
        $user = $this->userWithPermissions(['inventory.assignments_manage']);
        $employee = EmployeeProfile::factory()->create();
        $warehouse = $this->warehouse('WH1', 'Main Warehouse');
        $item = $this->individualItem($warehouse, $this->individuallyTrackedCategory(), 'ITM-1', 'Dell Latitude');

        $this->actingAs($user)
            ->postJson('/inventory/assignments', [
                'warehouse_id' => $warehouse->id,
                'item_id' => $item->id,
                'employee_id' => $employee->id,
            ])
            ->assertCreated()
            ->assertJsonPath('assignment.item_id', $item->id);

        $this->assertDatabaseHas('inventory_assignments', [
            'item_id' => $item->id,
            'employee_id' => $employee->id,
        ]);
        $this->assertSame(ItemStatus::Assigned, $item->fresh()->item_status);
    }

    public function test_assign_endpoint_rejects_an_item_from_another_warehouse(): void
    {
        $user = $this->userWithPermissions(['inventory.assignments_manage']);
        $employee = EmployeeProfile::factory()->create();
        $mainWarehouse = $this->warehouse('WH1', 'Main Warehouse');
        $annexWarehouse = $this->warehouse('WH2', 'Annex Warehouse');
        $item = $this->individualItem($mainWarehouse, $this->individuallyTrackedCategory(), 'ITM-1', 'Dell Latitude');

        $this->actingAs($user)
            ->postJson('/inventory/assignments', [
                'warehouse_id' => $annexWarehouse->id,
                'item_id' => $item->id,
                'employee_id' => $employee->id,
            ])
            ->assertUnprocessable()
            ->assertJson(['message' => 'The selected item does not belong to the selected warehouse.']);

        $this->assertDatabaseCount('inventory_assignments', 0);
        $this->assertSame(ItemStatus::Available, $item->fresh()->item_status);
    }

    private function warehouse(string $code, string $name): InventoryWarehouse
    {
        return InventoryWarehouse::create([
            'code' => $code,
            'name' => $name,
            'location' => 'Test Location',
        ]);
    }

    private function individuallyTrackedCategory(): InventoryCategory
    {
        return InventoryCategory::create([
            'name' => 'Laptops',
            'code' => 'LAPT',
            'track_individually' => true,
        ]);
    }

    private function individualItem(
        InventoryWarehouse $warehouse,
        InventoryCategory $category,
        string $code,
        string $name
    ): InventoryItem {
        return InventoryItem::create([
            'name' => $name,
            'code' => $code,
            'category_id' => $category->id,
            'warehouse_id' => $warehouse->id,
            'unit' => 'pcs',
            'quantity' => '1',
            'item_status' => ItemStatus::Available,
        ]);
    }
}
