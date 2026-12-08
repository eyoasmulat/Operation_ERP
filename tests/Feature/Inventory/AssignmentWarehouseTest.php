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

    public function test_available_items_endpoint_hides_serial_items_without_stocked_units(): void
    {
        $user = $this->userWithPermissions(['inventory.assignments_view']);
        $category = $this->individuallyTrackedCategory();
        $mainWarehouse = $this->warehouse('WH1', 'Main Warehouse');
        $annexWarehouse = $this->warehouse('WH2', 'Annex Warehouse');
        $this->individualItem($mainWarehouse, $category, 'ITM-1', 'Dell Latitude');
        $this->individualItem($annexWarehouse, $category, 'ITM-2', 'Lenovo ThinkPad');

        $this->actingAs($user)
            ->getJson(route('inventory.assignments.available-items', ['warehouse_id' => $mainWarehouse->id]))
            ->assertOk()
            ->assertJsonCount(0, 'items');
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

    public function test_quantity_tracked_item_can_be_assigned_in_multiple_partial_quantities_and_returned(): void
    {
        $user = $this->userWithPermissions(['inventory.assignments_manage', 'inventory.assignments_view']);
        $employee = EmployeeProfile::factory()->create();
        $secondEmployee = EmployeeProfile::factory()->create();
        $warehouse = $this->warehouse('WH-QTY', 'Quantity Warehouse');
        $category = $this->individuallyTrackedCategory();
        $item = InventoryItem::create([
            'name' => 'Printer Paper',
            'code' => 'PAPER-1',
            'category_id' => $category->id,
            'warehouse_id' => $warehouse->id,
            'unit' => 'ream',
            'tracking_mode' => 'quantity',
            'quantity' => '7',
            'reserved_quantity' => '0',
            'item_status' => ItemStatus::Available,
        ]);

        $this->actingAs($user)
            ->getJson(route('inventory.assignments.available-items', ['warehouse_id' => $warehouse->id]))
            ->assertOk()
            ->assertJsonPath('items.0.available_quantity', '7.0000');

        $firstResponse = $this->actingAs($user)
            ->postJson('/inventory/assignments', [
                'warehouse_id' => $warehouse->id,
                'item_id' => $item->id,
                'employee_id' => $employee->id,
                'quantity_assigned' => 3,
            ])
            ->assertCreated()
            ->assertJsonPath('assignment.quantity_assigned', '3.0000');

        $firstAssignmentId = $firstResponse->json('assignment.id');
        $this->assertSame('4.0000', (string) $item->fresh()->quantity);
        $this->assertDatabaseHas('inventory_stock_movements', [
            'item_id' => $item->id,
            'type' => 'issue',
            'quantity' => '-3.0000',
        ]);

        $this->actingAs($user)
            ->postJson('/inventory/assignments', [
                'warehouse_id' => $warehouse->id,
                'item_id' => $item->id,
                'employee_id' => $secondEmployee->id,
                'quantity_assigned' => 5,
            ])
            ->assertUnprocessable()
            ->assertJsonPath('message', 'Only 4.0000 units of [PAPER-1] are available to assign.');

        $this->actingAs($user)
            ->postJson('/inventory/assignments', [
                'warehouse_id' => $warehouse->id,
                'item_id' => $item->id,
                'employee_id' => $secondEmployee->id,
                'quantity_assigned' => 1,
            ])
            ->assertCreated();

        $this->assertDatabaseCount('inventory_assignments', 2);
        $this->assertSame('3.0000', (string) $item->fresh()->quantity);

        $this->actingAs($user)
            ->postJson("/inventory/assignments/{$firstAssignmentId}/return", [
                'condition_after' => 'good',
            ])
            ->assertOk();

        $this->assertSame('6.0000', (string) $item->fresh()->quantity);
        $this->assertDatabaseCount('inventory_stock_movements', 3);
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
            'tracking_mode' => 'serial_number',
            'quantity' => '1',
            'item_status' => ItemStatus::Available,
        ]);
    }
}
