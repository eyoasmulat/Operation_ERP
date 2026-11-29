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
            'track_individually' => true,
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
}
