<?php

namespace Tests\Feature\Inventory;

use App\Enums\DocumentStatus;
use App\Enums\MovementType;
use App\Models\InventoryCategory;
use App\Models\InventoryItem;
use App\Models\InventoryMaterialRequest;
use App\Models\InventoryStockLevel;
use App\Models\InventoryUnit;
use App\Models\InventoryWarehouse;
use App\Models\Project;
use App\Models\Ticket;
use App\Models\User;
use App\Services\Inventory\StockMovementService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\InteractsWithAccessControl;
use Tests\TestCase;

class MaterialRequestWorkflowTest extends TestCase
{
    use InteractsWithAccessControl;
    use RefreshDatabase;

    protected User $user;
    protected InventoryWarehouse $warehouse;
    protected InventoryItem $item;
    protected Project $project;

    protected function setUp(): void
    {
        parent::setUp();

        $this->user = User::factory()->create();

        $role = $this->makeRole('Inventory Requester & Storekeeper', [
            'inventory.requests_create',
            'inventory.requests_approve',
            'inventory.requests_issue',
            'inventory.stock_view',
            'inventory.items_view',
        ]);
        $this->user->assignRole($role);
        $this->flushAccess();

        $category = InventoryCategory::create([
            'name' => 'Networking Hardware',
            'code' => 'NET-' . uniqid(),
        ]);

        $unit = InventoryUnit::create([
            'name' => 'Piece',
            'symbol' => 'pcs-' . uniqid(),
            'conversion_factor' => 1.0,
        ]);

        $this->warehouse = InventoryWarehouse::create([
            'name' => 'Central Warehouse',
            'code' => 'WH-MAIN-' . uniqid(),
            'allow_negative_stock' => false,
        ]);

        $this->item = InventoryItem::create([
            'name' => 'Cat6 UTP Cable Roll 305m',
            'sku' => 'CAB-CAT6-' . uniqid(),
            'category_id' => $category->id,
            'unit_id' => $unit->id,
            'tracking_type' => 'none',
        ]);

        $this->project = Project::factory()->create([
            'name' => 'Office Network Revamp',
        ]);
    }

    public function test_can_create_material_request_as_draft(): void
    {
        $payload = [
            'warehouse_id' => $this->warehouse->id,
            'project_id' => $this->project->id,
            'notes' => 'Cables required for 3rd floor cabling',
            'lines' => [
                [
                    'item_id' => $this->item->id,
                    'quantity_requested' => 5,
                    'notes' => 'High quality patch runs',
                ],
            ],
        ];

        $response = $this->actingAs($this->user)->postJson('/inventory/material-requests', $payload);

        $response->assertCreated();
        $response->assertJsonPath('material_request.status', 'draft');
        $response->assertJsonPath('material_request.project_id', $this->project->id);

        $this->assertDatabaseHas('inventory_material_requests', [
            'warehouse_id' => $this->warehouse->id,
            'project_id' => $this->project->id,
            'status' => 'draft',
        ]);

        $this->assertDatabaseHas('inventory_material_request_lines', [
            'item_id' => $this->item->id,
            'quantity_requested' => '5.0000',
            'quantity_issued' => '0.0000',
        ]);
    }

    public function test_can_submit_and_approve_material_request(): void
    {
        $req = InventoryMaterialRequest::create([
            'request_no' => 'MRQ-2026-00010',
            'requester_id' => $this->user->id,
            'warehouse_id' => $this->warehouse->id,
            'project_id' => $this->project->id,
            'status' => DocumentStatus::Draft,
        ]);

        $req->lines()->create([
            'item_id' => $this->item->id,
            'quantity_requested' => '4.0000',
            'quantity_issued' => '0.0000',
        ]);

        // 1. Submit
        $submitRes = $this->actingAs($this->user)->postJson("/inventory/material-requests/{$req->id}/submit");
        $submitRes->assertOk();
        $this->assertEquals(DocumentStatus::Submitted, $req->fresh()->status);

        // 2. Approve
        $approveRes = $this->actingAs($this->user)->postJson("/inventory/material-requests/{$req->id}/approve", [
            'action' => 'approve',
        ]);
        $approveRes->assertOk();
        $this->assertEquals(DocumentStatus::Approved, $req->fresh()->status);
        $this->assertEquals($this->user->id, $req->fresh()->approved_by);
    }

    public function test_can_reject_material_request_with_reason(): void
    {
        $req = InventoryMaterialRequest::create([
            'request_no' => 'MRQ-2026-00011',
            'requester_id' => $this->user->id,
            'warehouse_id' => $this->warehouse->id,
            'project_id' => $this->project->id,
            'status' => DocumentStatus::Submitted,
        ]);

        $req->lines()->create([
            'item_id' => $this->item->id,
            'quantity_requested' => '100.0000',
            'quantity_issued' => '0.0000',
        ]);

        $response = $this->actingAs($this->user)->postJson("/inventory/material-requests/{$req->id}/approve", [
            'action' => 'reject',
            'reject_reason' => 'Quantity exceeds project allocated quota.',
        ]);

        $response->assertOk();
        $fresh = $req->fresh();
        $this->assertEquals(DocumentStatus::Rejected, $fresh->status);
        $this->assertEquals('Quantity exceeds project allocated quota.', $fresh->reject_reason);
    }

    public function test_can_issue_materials_against_approved_request_with_project_attribution(): void
    {
        // 1. Setup initial stock in warehouse (10 units at $50 each)
        /** @var StockMovementService $stockService */
        $stockService = app(StockMovementService::class);
        $stockService->recordReceipt(
            item: $this->item,
            warehouse: $this->warehouse,
            quantity: '10.0000',
            unitCost: '50.0000',
            performer: $this->user
        );

        // 2. Create approved request for 4 units
        $req = InventoryMaterialRequest::create([
            'request_no' => 'MRQ-2026-00012',
            'requester_id' => $this->user->id,
            'warehouse_id' => $this->warehouse->id,
            'project_id' => $this->project->id,
            'status' => DocumentStatus::Approved,
            'approved_by' => $this->user->id,
            'approved_at' => now(),
        ]);

        $line = $req->lines()->create([
            'item_id' => $this->item->id,
            'quantity_requested' => '4.0000',
            'quantity_issued' => '0.0000',
        ]);

        // 3. Issue 4 units
        $response = $this->actingAs($this->user)->postJson("/inventory/material-requests/{$req->id}/issue", [
            'lines' => [
                [
                    'line_id' => $line->id,
                    'quantity_to_issue' => 4,
                ],
            ],
        ]);

        $response->assertOk();
        $response->assertJsonPath('material_request.status', 'issued');

        // 4. Verify request status is Issued and line quantity_issued is 4
        $this->assertEquals('4.0000', $line->fresh()->quantity_issued);
        $this->assertEquals(DocumentStatus::Issued, $req->fresh()->status);

        // 5. Verify physical stock decreased from 10 to 6
        $stockLevel = InventoryStockLevel::where('item_id', $this->item->id)
            ->where('warehouse_id', $this->warehouse->id)
            ->first();
        $this->assertEquals('6.0000', $stockLevel->quantity_on_hand);

        // 6. Verify immutable movement with project_id attribution
        $this->assertDatabaseHas('inventory_stock_movements', [
            'item_id' => $this->item->id,
            'warehouse_id' => $this->warehouse->id,
            'type' => MovementType::Issue->value,
            'quantity' => '-4.0000',
            'balance_after' => '6.0000',
            'project_id' => $this->project->id,
            'reference_type' => $req->getMorphClass(),
            'reference_id' => $req->id,
        ]);
    }
}
