<?php

namespace Tests\Feature\Inventory;

use App\Enums\SerialStatus;
use App\Models\InventoryBatch;
use App\Models\InventoryCategory;
use App\Models\InventoryItem;
use App\Models\InventorySerial;
use App\Models\InventoryStockLevel;
use App\Models\InventoryUnit;
use App\Models\InventoryWarehouse;
use App\Models\User;
use App\Services\Inventory\BatchExpiryService;
use App\Services\Inventory\SerialNumberService;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\InteractsWithAccessControl;
use Tests\TestCase;

class SerialAndBatchWorkflowTest extends TestCase
{
    use InteractsWithAccessControl;
    use RefreshDatabase;

    protected User $user;
    protected InventoryWarehouse $warehouse;
    protected InventoryItem $serializedItem;
    protected InventoryItem $batchedItem;

    protected function setUp(): void
    {
        parent::setUp();

        $this->user = User::factory()->create();

        $role = $this->makeRole('Serial and Batch Custodian', [
            'inventory.serials_manage',
            'inventory.batches_manage',
            'inventory.stock_view',
            'inventory.items_view',
        ]);
        $this->user->assignRole($role);
        $this->flushAccess();

        $category = InventoryCategory::create([
            'name' => 'High Value Electronics',
            'code' => 'ELEC-' . uniqid(),
        ]);

        $unit = InventoryUnit::create([
            'name' => 'Piece',
            'symbol' => 'pcs-' . uniqid(),
            'conversion_factor' => 1.0,
        ]);

        $this->warehouse = InventoryWarehouse::create([
            'name' => 'Secure Vault Warehouse',
            'code' => 'WH-VAULT-' . uniqid(),
            'allow_negative_stock' => false,
        ]);

        $this->serializedItem = InventoryItem::create([
            'name' => 'Apple MacBook Pro 16 M3',
            'sku' => 'MBP-16-M3-' . uniqid(),
            'category_id' => $category->id,
            'unit_id' => $unit->id,
            'tracking_type' => 'serial',
        ]);

        $this->batchedItem = InventoryItem::create([
            'name' => 'Thermal Paste 10g Syringe',
            'sku' => 'TH-PASTE-' . uniqid(),
            'category_id' => $category->id,
            'unit_id' => $unit->id,
            'tracking_type' => 'batch',
        ]);
    }

    public function test_serial_unit_lifecycle_assignment_return_and_disposal(): void
    {
        // 1. Create a serial in stock
        $serial = InventorySerial::create([
            'item_id' => $this->serializedItem->id,
            'serial_no' => 'SN-MBP-2026-99981',
            'warehouse_id' => $this->warehouse->id,
            'status' => SerialStatus::InStock,
        ]);

        // 2. Assign to user/employee
        $assignRes = $this->actingAs($this->user)->postJson("/inventory/serials/{$serial->id}/assign", [
            'holder_type' => $this->user->getMorphClass(),
            'holder_id' => $this->user->id,
        ]);

        $assignRes->assertOk();
        $freshSerial = $serial->fresh();
        $this->assertEquals(SerialStatus::Assigned, $freshSerial->status);
        $this->assertEquals($this->user->id, $freshSerial->current_holder_id);

        // 3. Return back to warehouse
        $returnRes = $this->actingAs($this->user)->postJson("/inventory/serials/{$serial->id}/return", [
            'warehouse_id' => $this->warehouse->id,
        ]);

        $returnRes->assertOk();
        $freshSerial = $serial->fresh();
        $this->assertEquals(SerialStatus::InStock, $freshSerial->status);
        $this->assertNull($freshSerial->current_holder_id);

        // 4. Dispose unit
        $disposeRes = $this->actingAs($this->user)->postJson("/inventory/serials/{$serial->id}/dispose", [
            'reason' => 'Total motherboard liquid damage write-off',
        ]);

        $disposeRes->assertOk();
        $this->assertEquals(SerialStatus::Disposed, $serial->fresh()->status);
    }

    public function test_batch_expiry_and_fefo_order(): void
    {
        // Create 3 batches with different expiry dates
        $batchExpiringSoon = InventoryBatch::create([
            'item_id' => $this->batchedItem->id,
            'batch_no' => 'B-EXP-15DAYS',
            'expires_at' => Carbon::now()->addDays(15),
        ]);

        $batchExpiringLate = InventoryBatch::create([
            'item_id' => $this->batchedItem->id,
            'batch_no' => 'B-EXP-90DAYS',
            'expires_at' => Carbon::now()->addDays(90),
        ]);

        $batchAlreadyExpired = InventoryBatch::create([
            'item_id' => $this->batchedItem->id,
            'batch_no' => 'B-EXPIRED',
            'expires_at' => Carbon::now()->subDays(5),
        ]);

        // Put stock in warehouse for all 3 batches
        InventoryStockLevel::create([
            'item_id' => $this->batchedItem->id,
            'warehouse_id' => $this->warehouse->id,
            'batch_id' => $batchExpiringSoon->id,
            'quantity_on_hand' => '10.0000',
        ]);

        InventoryStockLevel::create([
            'item_id' => $this->batchedItem->id,
            'warehouse_id' => $this->warehouse->id,
            'batch_id' => $batchExpiringLate->id,
            'quantity_on_hand' => '50.0000',
        ]);

        InventoryStockLevel::create([
            'item_id' => $this->batchedItem->id,
            'warehouse_id' => $this->warehouse->id,
            'batch_id' => $batchAlreadyExpired->id,
            'quantity_on_hand' => '5.0000',
        ]);

        // Query expiring batches within 30 days
        $expiringRes = $this->actingAs($this->user)->getJson('/inventory/batches/expiring?days=30');
        $expiringRes->assertOk();
        $expiringBatchNumbers = collect($expiringRes->json('batches'))->pluck('batch_no');
        $this->assertTrue($expiringBatchNumbers->contains('B-EXP-15DAYS'));
        $this->assertFalse($expiringBatchNumbers->contains('B-EXP-90DAYS'));
        $this->assertFalse($expiringBatchNumbers->contains('B-EXPIRED'));

        // Query expired batches
        $expiredRes = $this->actingAs($this->user)->getJson('/inventory/batches/expired');
        $expiredRes->assertOk();
        $expiredBatchNumbers = collect($expiredRes->json('batches'))->pluck('batch_no');
        $this->assertTrue($expiredBatchNumbers->contains('B-EXPIRED'));

        // Query FEFO ordering: earliest expiring should be first
        $fefoRes = $this->actingAs($this->user)->getJson("/inventory/batches/fefo/{$this->batchedItem->id}/{$this->warehouse->id}");
        $fefoRes->assertOk();
        $fefoList = collect($fefoRes->json('batches'))->pluck('batch_no')->all();

        // Earliest expiry is B-EXPIRED (-5 days), then B-EXP-15DAYS (+15 days), then B-EXP-90DAYS (+90 days)
        $this->assertEquals(['B-EXPIRED', 'B-EXP-15DAYS', 'B-EXP-90DAYS'], $fefoList);
    }
}
