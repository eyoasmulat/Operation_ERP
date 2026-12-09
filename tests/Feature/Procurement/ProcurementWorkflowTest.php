<?php

namespace Tests\Feature\Procurement;

use App\Enums\Finance\BillStatus;
use App\Enums\ItemStatus;
use App\Enums\Procurement\PurchaseOrderStatus;
use App\Enums\Procurement\RequisitionPriority;
use App\Enums\Procurement\RequisitionStatus;
use App\Models\BusinessDocument;
use App\Models\EmployeeProfile;
use App\Models\FinanceAccount;
use App\Models\FinanceBill;
use App\Models\FinanceCostCenter;
use App\Models\FinanceTaxRate;
use App\Models\FinanceVendor;
use App\Models\InventoryCategory;
use App\Models\InventoryItem;
use App\Models\InventorySerial;
use App\Models\InventoryWarehouse;
use App\Models\ProcurementOrder;
use App\Models\ProcurementRequisition;
use App\Services\Inventory\AssignmentService;
use App\Services\Procurement\ProcurementRequisitionService;
use Database\Seeders\FinanceFoundationSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Concerns\InteractsWithAccessControl;
use Tests\TestCase;

class ProcurementWorkflowTest extends TestCase
{
    use InteractsWithAccessControl, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->syncPermissions();
        $this->seed(FinanceFoundationSeeder::class);
    }

    public function test_full_procure_to_pay_workflow_with_segregation_of_duties_and_3_way_match(): void
    {
        $requester = $this->userWithPermissions([
            'procurement_requisitions.view',
            'procurement_requisitions.create',
            'procurement_requisitions.update',
            'procurement_requisitions.approve',
            'procurement_requisitions.reject',
        ]);

        $manager = $this->userWithPermissions([
            'procurement_requisitions.view',
            'procurement_requisitions.approve',
            'procurement_requisitions.reject',
            'procurement_orders.view',
            'procurement_orders.create',
            'procurement_orders.update',
            'procurement_orders.issue',
            'procurement_orders.receive',
            'procurement_orders.cancel',
            'procurement_orders.convert_to_bill',
            'inventory.items_edit',
            'inventory.assignments_view',
            'finance_payables.view',
            'finance_payables.create',
        ]);

        $expenseAccount = FinanceAccount::query()->where('code', '5000')->firstOrFail();
        $vatRate = FinanceTaxRate::query()->where('code', 'VAT15')->first();

        $costCenter = FinanceCostCenter::query()->create([
            'code' => 'CC-OPS',
            'name' => 'Operations',
            'currency' => 'ETB',
            'annual_budget' => 1000000,
            'is_active' => true,
        ]);

        $vendor = FinanceVendor::query()->create([
            'vendor_number' => 'VND-TEST-001',
            'name' => 'Addis Office Supplies PLC',
            'currency' => 'ETB',
            'payment_terms_days' => 15,
            'default_expense_account_id' => $expenseAccount->id,
            'is_active' => true,
        ]);

        $category = InventoryCategory::query()->create(['name' => 'Computers', 'code' => 'COMP']);
        $warehouse = InventoryWarehouse::query()->create(['code' => 'WH-COMP', 'name' => 'Computer Store', 'location' => 'Main']);
        $computer = InventoryItem::query()->create([
            'name' => 'Dell Computer',
            'category_id' => $category->id,
            'warehouse_id' => $warehouse->id,
            'unit' => 'pcs',
            'tracking_mode' => 'serial_number',
            'expected_quantity' => 10,
            'quantity' => 0,
        ]);

        // 1. Requester creates a Draft PR
        $this->actingAs($requester)->get('/procurement/requisitions')->assertOk();
        $this->actingAs($requester)->get('/procurement/requisitions/create')->assertOk();

        $this->actingAs($requester)
            ->post('/procurement/requisitions', [
                'title' => 'IT Monitors & Keyboards',
                'cost_center_id' => $costCenter->id,
                'preferred_vendor_id' => $vendor->id,
                'needed_by_date' => now()->addDays(10)->toDateString(),
                'priority' => RequisitionPriority::High->value,
                'currency' => 'ETB',
                'justification' => 'New hires joining next month.',
                'items' => [
                    [
                        'description' => '27-inch IPS Monitor',
                        'inventory_item_id' => $computer->id,
                        'quantity' => 10,
                        'unit_of_measure' => 'pcs',
                        'estimated_unit_price' => 15000,
                        'expense_account_id' => $expenseAccount->id,
                    ],
                ],
            ])
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $pr = ProcurementRequisition::query()->with('items')->firstOrFail();
        $this->assertSame(RequisitionStatus::Draft, $pr->status);
        $this->assertEquals(150000.00, (float) $pr->estimated_total);

        // 2. Submit PR
        $this->actingAs($requester)
            ->post("/procurement/requisitions/{$pr->id}/submit")
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $pr->refresh();
        $this->assertSame(RequisitionStatus::Submitted, $pr->status);

        // 3. Segregation of Duties: requester cannot approve or reject their own PR even with approve permission
        $this->actingAs($requester)->post("/procurement/requisitions/{$pr->id}/approve")->assertForbidden();
        $this->actingAs($requester)->post("/procurement/requisitions/{$pr->id}/reject", [
            'rejection_reason' => 'Self reject attempt',
        ])->assertForbidden();

        // 4. Manager approves PR
        $this->actingAs($manager)
            ->post("/procurement/requisitions/{$pr->id}/approve")
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $pr->refresh();
        $this->assertSame(RequisitionStatus::Approved, $pr->status);
        $this->assertSame($manager->id, $pr->approved_by);

        // 5. Convert Approved PR to Draft PO
        $this->actingAs($manager)
            ->post("/procurement/requisitions/{$pr->id}/convert-to-order", [
                'vendor_id' => $vendor->id,
                'tax_rate_id' => $vatRate?->id,
                'order_date' => now()->toDateString(),
            ])
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $pr->refresh();
        $this->assertSame(RequisitionStatus::Converted, $pr->status);

        $po = ProcurementOrder::query()->with('items')->firstOrFail();
        $this->assertSame(PurchaseOrderStatus::Draft, $po->status);
        $this->assertSame($pr->id, $po->requisition_id);
        $this->assertSame($costCenter->id, $po->cost_center_id);
        $this->assertCount(1, $po->items);

        $poItem = $po->items->firstOrFail();
        $serialUnits = static fn (int $first, int $last): array => array_map(
            fn (int $number): array => [
                'serial_number' => $number % 2 === 1 ? 'DELL-'.(1000 + $number) : null,
                'condition' => 'good',
            ],
            range($first, $last),
        );

        // 6. Issue PO to Vendor
        $this->actingAs($manager)
            ->post("/procurement/orders/{$po->id}/issue")
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $po->refresh();
        $this->assertSame(PurchaseOrderStatus::Issued, $po->status);

        // 7. Record Partial Goods Receipt (5 of 10 units)
        $this->actingAs($manager)
            ->post("/procurement/orders/{$po->id}/receive", [
                'received_date' => now()->toDateString(),
                'items' => [[
                    'purchase_order_item_id' => $poItem->id,
                    'quantity_received' => 5,
                    'quantity_delivered' => 5,
                    'quantity_rejected' => 0,
                ]],
            ])
            ->assertSessionHasErrors('items.0.serial_units');
        $this->assertDatabaseCount('procurement_receipts', 0);
        $this->assertDatabaseCount('inventory_stock_movements', 0);

        $this->actingAs($manager)
            ->post("/procurement/orders/{$po->id}/receive", [
                'received_date' => now()->toDateString(),
                'delivery_note_reference' => 'DN-001',
                'items' => [
                    [
                        'purchase_order_item_id' => $poItem->id,
                        'quantity_received' => 5,
                        'quantity_delivered' => 5,
                        'quantity_rejected' => 0,
                        'serial_units' => $serialUnits(1, 5),
                        'condition_notes' => 'Good condition',
                    ],
                ],
            ])
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $po->refresh();
        $poItem->refresh();
        $this->assertSame(PurchaseOrderStatus::PartiallyReceived, $po->status);
        $this->assertEquals(5.00, (float) $poItem->quantity_received);
        $this->assertSame('0.0000', (string) $computer->fresh()->quantity);
        $this->assertCount(5, InventorySerial::query()->where('item_id', $computer->id)->get());
        $this->assertDatabaseCount('inventory_stock_movements', 0);

        $firstReceipt = $po->receipts()->firstOrFail();
        $this->actingAs($manager)
            ->post('/inventory/stock-in', ['grn_id' => $firstReceipt->id])
            ->assertRedirect()
            ->assertSessionHasNoErrors();
        $this->assertSame('5.0000', (string) $computer->fresh()->quantity);
        $this->assertDatabaseCount('inventory_stock_movements', 1);
        $this->assertNotNull($firstReceipt->fresh()->stocked_in_at);

        $existingSerial = InventorySerial::query()
            ->where('item_id', $computer->id)
            ->whereNotNull('serial_number')
            ->firstOrFail();
        $otherItem = InventoryItem::query()->create([
            'name' => 'Dell Computer Model B',
            'category_id' => $category->id,
            'warehouse_id' => $warehouse->id,
            'unit' => 'pcs',
            'tracking_mode' => 'serial_number',
            'expected_quantity' => 1,
            'quantity' => 0,
        ]);
        $serialForOtherItem = InventorySerial::query()->create([
            'item_id' => $otherItem->id,
            'warehouse_id' => $warehouse->id,
            'receipt_id' => $firstReceipt->id,
            'receipt_item_id' => $firstReceipt->items()->firstOrFail()->id,
            'asset_tag' => 'AIT-MOD-000001',
            'serial_number' => $existingSerial->serial_number,
            'condition' => 'good',
            'status' => ItemStatus::Received,
        ]);
        $this->assertDatabaseHas('inventory_serials', [
            'id' => $serialForOtherItem->id,
            'item_id' => $otherItem->id,
            'serial_number' => $existingSerial->serial_number,
        ]);
        $serialForOtherItem->delete();

        $this->actingAs($manager)
            ->post("/procurement/orders/{$po->id}/receive", [
                'received_date' => now()->toDateString(),
                'items' => [[
                    'purchase_order_item_id' => $poItem->id,
                    'quantity_received' => 5,
                    'quantity_delivered' => 5,
                    'quantity_rejected' => 0,
                    'serial_units' => $serialUnits(1, 5),
                ]],
            ])
            ->assertSessionHasErrors('items.0.serial_units.0.serial_number');
        $this->assertSame(1, $po->receipts()->count());

        $this->actingAs($manager)
            ->post('/inventory/stock-in', ['grn_id' => $firstReceipt->id])
            ->assertSessionHasErrors('grn_id');
        $this->assertSame('5.0000', (string) $computer->fresh()->quantity);
        $this->assertDatabaseCount('inventory_stock_movements', 1);

        // 8. Over-receipt attempt (trying to receive 6 when only 5 remain) must fail validation
        $this->actingAs($manager)
            ->post("/procurement/orders/{$po->id}/receive", [
                'received_date' => now()->toDateString(),
                'items' => [
                    [
                        'purchase_order_item_id' => $poItem->id,
                        'quantity_received' => 6,
                        'serial_units' => $serialUnits(11, 16),
                    ],
                ],
            ])
            ->assertSessionHasErrors('items.0.quantity_received');

        // 9. Receive remaining 5 units -> PO transitions to Received
        $this->actingAs($manager)
            ->post("/procurement/orders/{$po->id}/receive", [
                'received_date' => now()->toDateString(),
                'delivery_note_reference' => 'DN-002',
                'items' => [
                    [
                        'purchase_order_item_id' => $poItem->id,
                        'quantity_received' => 5,
                        'quantity_delivered' => 5,
                        'quantity_rejected' => 0,
                        'serial_units' => $serialUnits(6, 10),
                    ],
                ],
            ])
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $po->refresh();
        $this->assertSame(PurchaseOrderStatus::Received, $po->status);
        $this->assertCount(2, $po->receipts);

        $secondReceipt = $po->receipts()->latest('id')->firstOrFail();
        $this->actingAs($manager)
            ->post('/inventory/stock-in', ['grn_id' => $secondReceipt->id])
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $this->assertSame('10.0000', (string) $computer->fresh()->quantity);
        $this->assertDatabaseCount('inventory_serials', 10);
        $this->assertDatabaseCount('inventory_stock_movements', 2);
        $this->assertSame(5, InventorySerial::query()->where('item_id', $computer->id)->whereNotNull('serial_number')->count());
        $this->assertSame(5, InventorySerial::query()->where('item_id', $computer->id)->whereNull('serial_number')->count());
        $this->assertSame(10, InventorySerial::query()->where('item_id', $computer->id)->distinct('asset_tag')->count('asset_tag'));
        $this->assertSame(10, InventorySerial::query()->where('item_id', $computer->id)->where('asset_tag', 'like', 'AIT-DEL-%')->count(), InventorySerial::query()->where('item_id', $computer->id)->pluck('asset_tag')->implode(', '));
        $this->assertSame(
            ['available' => 10],
            InventorySerial::query()->where('item_id', $computer->id)->selectRaw('status, count(*) as aggregate')->groupBy('status')->pluck('aggregate', 'status')->all(),
        );
        $firstReceiptLine = $po->receipts()->firstOrFail()->items()->firstOrFail();
        $this->assertDatabaseHas('inventory_serials', [
            'receipt_id' => $firstReceiptLine->receipt_id,
            'receipt_item_id' => $firstReceiptLine->id,
            'item_id' => $computer->id,
        ]);

        $availableUnit = InventorySerial::query()->where('item_id', $computer->id)->whereNull('serial_number')->firstOrFail();
        $employee = EmployeeProfile::factory()->create();
        $assignment = app(AssignmentService::class)->assign($computer, [
            'warehouse_id' => $warehouse->id,
            'employee_id' => $employee->id,
            'inventory_serial_id' => $availableUnit->id,
        ], $manager);
        $this->assertSame($availableUnit->id, $assignment->fresh()->inventory_serial_id);
        $this->assertSame(ItemStatus::Assigned, $availableUnit->fresh()->status);
        $this->assertSame(9, InventorySerial::query()->where('item_id', $computer->id)->where('status', ItemStatus::Available)->count());
        $returnedAssignment = app(AssignmentService::class)->returnItem($assignment, ['condition_after' => 'good'], $manager);
        $this->assertNotNull($returnedAssignment->fresh()->returned_at);
        $this->assertSame(ItemStatus::Available, $availableUnit->fresh()->status);
        $this->assertSame(10, InventorySerial::query()->where('item_id', $computer->id)->where('status', ItemStatus::Available)->count());
        $this->actingAs($manager)
            ->getJson(route('inventory.assignments.available-items', ['warehouse_id' => $warehouse->id]))
            ->assertOk()
            ->assertJsonPath('items.0.name', 'Dell Computer')
            ->assertJsonCount(10, 'items.0.serial_units');

        $stockOutData = [
            'item_id' => $computer->id,
            'warehouse_id' => $warehouse->id,
            'reason' => 'Issue to Department',
            'reference' => 'IT Department',
            'moved_at' => now()->toDateString(),
        ];
        $this->actingAs($manager)
            ->postJson('/inventory/stock-out', $stockOutData)
            ->assertUnprocessable()
            ->assertJsonValidationErrors('serial_id');

        $this->actingAs($manager)
            ->postJson('/inventory/stock-out', $stockOutData + ['serial_id' => $availableUnit->id])
            ->assertCreated()
            ->assertJsonPath('movement.serial_id', $availableUnit->id);
        $this->assertSame(ItemStatus::Assigned, $availableUnit->fresh()->status);
        $this->assertSame('9.0000', (string) $computer->fresh()->quantity);
        $this->assertDatabaseHas('inventory_stock_movements', [
            'serial_id' => $availableUnit->id,
            'quantity' => '-1.0000',
        ]);

        // 10. 3-Way Match conversion to Finance Draft Vendor Bill
        $this->actingAs($manager)
            ->post("/procurement/orders/{$po->id}/convert-to-bill")
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $po->refresh();
        $this->assertSame(PurchaseOrderStatus::Billed, $po->status);
        $this->assertNotNull($po->finance_bill_id);

        $bill = FinanceBill::query()->with('items')->findOrFail($po->finance_bill_id);
        $this->assertSame(BillStatus::Draft, $bill->status);
        $this->assertSame($po->po_number, $bill->vendor_reference);
        $this->assertSame($costCenter->id, $bill->cost_center_id);
        $this->assertEquals((float) $po->total, (float) $bill->total);
        $this->assertEquals(10.00, (float) $bill->items->firstOrFail()->quantity);

        // 11. Double conversion is forbidden
        $this->actingAs($manager)
            ->post("/procurement/orders/{$po->id}/convert-to-bill")
            ->assertForbidden();
    }

    public function test_partial_receipt_3_way_match_bills_only_received_quantity(): void
    {
        $buyer = $this->userWithPermissions([
            'procurement_orders.view',
            'procurement_orders.create',
            'procurement_orders.issue',
            'procurement_orders.receive',
            'procurement_orders.convert_to_bill',
            'finance_payables.create',
        ]);

        $vendor = FinanceVendor::query()->create([
            'vendor_number' => 'VND-PART-001',
            'name' => 'Partial Delivery Vendor',
            'currency' => 'ETB',
            'payment_terms_days' => 30,
            'is_active' => true,
        ]);

        $this->actingAs($buyer)
            ->post('/procurement/orders', [
                'vendor_id' => $vendor->id,
                'order_date' => now()->toDateString(),
                'currency' => 'ETB',
                'items' => [
                    [
                        'description' => 'Printer Toner Cartridge',
                        'quantity_ordered' => 10,
                        'unit_of_measure' => 'pcs',
                        'unit_price' => 2500,
                    ],
                ],
            ])
            ->assertRedirect();

        $po = ProcurementOrder::query()->with('items')->firstOrFail();
        $poItem = $po->items->firstOrFail();

        $this->actingAs($buyer)->post("/procurement/orders/{$po->id}/issue")->assertRedirect();

        // Receive only 6 of 10 units
        $this->actingAs($buyer)->post("/procurement/orders/{$po->id}/receive", [
            'received_date' => now()->toDateString(),
            'items' => [
                [
                    'purchase_order_item_id' => $poItem->id,
                    'quantity_received' => 6,
                ],
            ],
        ])->assertRedirect();

        // Convert partially received PO to bill -> must bill strictly 6 * 2500 = 15,000 (not 25,000)
        $this->actingAs($buyer)->post("/procurement/orders/{$po->id}/convert-to-bill")->assertRedirect();

        $po->refresh();
        $bill = FinanceBill::query()->with('items')->findOrFail($po->finance_bill_id);
        $this->assertEquals(6.00, (float) $bill->items->firstOrFail()->quantity);
        $this->assertEquals(15000.00, (float) $bill->total);
    }

    public function test_budget_impact_detects_over_budget_requisition_and_exports_work(): void
    {
        $user = $this->userWithPermissions([
            'procurement_requisitions.view',
            'procurement_requisitions.create',
            'procurement_orders.view',
        ]);

        $costCenter = FinanceCostCenter::query()->create([
            'code' => 'CC-SMALL',
            'name' => 'Small Budget Dept',
            'currency' => 'ETB',
            'annual_budget' => 10000,
            'is_active' => true,
        ]);

        $this->actingAs($user)
            ->post('/procurement/requisitions', [
                'title' => 'Over-budget Equipment',
                'cost_center_id' => $costCenter->id,
                'priority' => RequisitionPriority::Normal->value,
                'currency' => 'ETB',
                'items' => [
                    [
                        'description' => 'Server Rack',
                        'quantity' => 1,
                        'estimated_unit_price' => 15000,
                    ],
                ],
            ])
            ->assertRedirect();

        $pr = ProcurementRequisition::query()->firstOrFail();
        $impact = app(ProcurementRequisitionService::class)->budgetImpact($pr);

        $this->assertNotNull($impact);
        $this->assertTrue($impact['will_exceed']);
        $this->assertEquals(-5000.00, $impact['remaining_after_pr']);

        // Yajra DataTables & Export endpoints
        $this->actingAs($user)->get('/procurement/requisitions/data')->assertOk();
        $this->actingAs($user)->get('/procurement/requisitions/export?format=csv')->assertOk();
        $this->actingAs($user)->get('/procurement/requisitions/export?format=xlsx')->assertOk();
        $this->actingAs($user)->get('/procurement/orders/data')->assertOk();
        $this->actingAs($user)->get('/procurement/orders/export?format=csv')->assertOk();
        $this->actingAs($user)->get('/procurement/orders/export?format=xlsx')->assertOk();
        $this->actingAs($user)->get('/inventory/receipts')->assertOk();
        $this->actingAs($user)->get('/inventory/receipts/data')->assertOk();
        $this->actingAs($user)->get('/inventory/receipts/export?format=csv')->assertOk();
        $this->actingAs($user)->get('/inventory/receipts/export?format=xlsx')->assertOk();
        $this->actingAs($user)->get('/procurement/receipts')->assertRedirect('/inventory/receipts');

        $inventoryViewer = $this->userWithPermissions(['inventory.items_view']);
        $this->actingAs($inventoryViewer)->get('/inventory/receipts')->assertOk();

        $unauthorized = $this->userWithPermissions([]);
        $this->actingAs($unauthorized)->get('/inventory/receipts')->assertForbidden();
    }

    public function test_requisition_lifecycle_dispatches_database_notifications(): void
    {
        $requester = $this->userWithPermissions([
            'procurement_requisitions.view',
            'procurement_requisitions.create',
            'procurement_requisitions.approve',
        ]);

        $approver = $this->userWithPermissions([
            'procurement_requisitions.view',
            'procurement_requisitions.approve',
            'procurement_requisitions.reject',
        ]);

        $this->actingAs($requester)->post('/procurement/requisitions', [
            'title' => 'Office Chairs',
            'priority' => RequisitionPriority::Normal->value,
            'currency' => 'ETB',
            'items' => [
                [
                    'description' => 'Ergonomic Chair',
                    'quantity' => 2,
                    'estimated_unit_price' => 8000,
                ],
            ],
        ])->assertRedirect();

        $pr = ProcurementRequisition::query()->firstOrFail();

        // Submit -> approver gets notified, requester does NOT
        $this->actingAs($requester)->post("/procurement/requisitions/{$pr->id}/submit")->assertRedirect();

        $this->assertTrue(
            $approver->notifications()->where('data->event_key', 'procurement.requisition_submitted')->exists(),
        );
        $this->assertFalse(
            $requester->notifications()->where('data->event_key', 'procurement.requisition_submitted')->exists(),
        );

        // Reject -> requester gets notified with reason
        $this->actingAs($approver)->post("/procurement/requisitions/{$pr->id}/reject", [
            'rejection_reason' => 'Wait for Q2 budget',
        ])->assertRedirect();

        $rejectedNotification = $requester->notifications()
            ->where('data->event_key', 'procurement.requisition_rejected')
            ->first();

        $this->assertNotNull($rejectedNotification);
        $this->assertStringContainsString('Wait for Q2 budget', (string) ($rejectedNotification->data['body'] ?? ''));
    }

    public function test_dynamic_controlled_documents_link_to_procurement_and_finance_records(): void
    {
        $user = $this->userWithPermissions([
            'documents.view',
            'documents.upload',
            'documents.update',
            'procurement_orders.view',
            'procurement_orders.create',
            'finance_payables.view',
        ]);

        $vendor = FinanceVendor::query()->create([
            'vendor_number' => 'VND-DOC-001',
            'name' => 'Document Link Vendor',
            'currency' => 'ETB',
            'payment_terms_days' => 30,
            'is_active' => true,
        ]);

        $po = ProcurementOrder::query()->create([
            'po_number' => 'PO-DOC-001',
            'vendor_id' => $vendor->id,
            'order_date' => now()->toDateString(),
            'currency' => 'ETB',
            'subtotal' => 5000,
            'tax_total' => 0,
            'total' => 5000,
            'status' => PurchaseOrderStatus::Draft->value,
            'created_by' => $user->id,
        ]);

        $bill = FinanceBill::query()->create([
            'bill_number' => 'BILL-DOC-001',
            'vendor_id' => $vendor->id,
            'bill_date' => now()->toDateString(),
            'due_date' => now()->addDays(30)->toDateString(),
            'currency' => 'ETB',
            'subtotal' => 5000,
            'tax_total' => 0,
            'total' => 5000,
            'amount_paid' => 0,
            'balance_due' => 5000,
            'status' => BillStatus::Draft->value,
        ]);

        $doc = BusinessDocument::query()->create([
            'document_number' => 'AIT-CNT-202611-0001',
            'title' => 'Signed Supplier Contract',
            'document_type' => 'contract',
            'category' => 'General',
            'status' => 'approved',
            'confidentiality' => 'internal',
            'owner_id' => $user->id,
            'uploaded_by' => $user->id,
            'current_version' => 1,
            'url' => 'https://example.com/contract.pdf',
        ]);

        // Link to Procurement Order and Finance Bill dynamically
        $this->actingAs($user)
            ->post("/documents/{$doc->id}/links", [
                'linkable_type' => 'procurement_order',
                'linkable_id' => $po->id,
            ])
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $this->actingAs($user)
            ->post("/documents/{$doc->id}/links", [
                'linkable_type' => 'finance_bill',
                'linkable_id' => $bill->id,
            ])
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        // Verify dynamic linked endpoints
        $this->actingAs($user)
            ->getJson("/documents/linked/procurement_order/{$po->id}")
            ->assertOk()
            ->assertJsonPath('type_label', 'Purchase Order')
            ->assertJsonCount(1, 'documents')
            ->assertJsonPath('documents.0.title', 'Signed Supplier Contract');

        $this->actingAs($user)
            ->getJson("/documents/linked/finance_bill/{$bill->id}")
            ->assertOk()
            ->assertJsonPath('type_label', 'Vendor Bill')
            ->assertJsonCount(1, 'documents');

        // Verify dynamic search endpoints
        $this->actingAs($user)
            ->getJson('/documents/linkable-search?type=procurement_order&q=PO-DOC')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $po->id);

        $this->actingAs($user)
            ->getJson('/documents/quick-search?q=Supplier')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $doc->id);
    }

    public function test_requisition_pages_expose_add_item_permission_and_prefill_returned_catalog_item(): void
    {
        $requesterOnly = $this->userWithPermissions([
            'procurement_requisitions.view',
            'procurement_requisitions.create',
            'procurement_requisitions.update',
        ]);
        $requesterWithItemCreate = $this->userWithPermissions([
            'procurement_requisitions.view',
            'procurement_requisitions.create',
            'procurement_requisitions.update',
            'inventory.items_create',
        ]);

        $category = InventoryCategory::query()->create(['name' => 'Hardware', 'code' => 'HRDW']);
        $warehouse = InventoryWarehouse::query()->create(['code' => 'WH-MAIN', 'name' => 'Main', 'location' => 'HQ']);
        $item = InventoryItem::query()->create([
            'name' => 'Laser Printer',
            'category_id' => $category->id,
            'warehouse_id' => $warehouse->id,
            'unit' => 'pcs',
            'tracking_mode' => 'serial_number',
            'expected_quantity' => 2,
            'quantity' => 0,
        ]);

        $this->actingAs($requesterOnly)
            ->get('/procurement/requisitions')
            ->assertOk()
            ->assertInertia(fn (Assert $page): Assert => $page
                ->component('procurement/requisitions/index')
                ->where('can.create', true)
                ->where('can.create_inventory_item', false));

        $this->actingAs($requesterWithItemCreate)
            ->get('/procurement/requisitions')
            ->assertOk()
            ->assertInertia(fn (Assert $page): Assert => $page
                ->component('procurement/requisitions/index')
                ->where('can.create_inventory_item', true));

        $this->actingAs($requesterWithItemCreate)
            ->get("/procurement/requisitions/create?inventory_item_id={$item->id}&line_index=1")
            ->assertOk()
            ->assertInertia(fn (Assert $page): Assert => $page
                ->component('procurement/requisitions/form')
                ->where('can_create_inventory_item', true)
                ->where('prefill_line_index', 1)
                ->where('prefill_item.inventory_item_id', $item->id)
                ->where('prefill_item.description', 'Laser Printer')
                ->where('inventory_items.0.id', $item->id));

        $draft = ProcurementRequisition::query()->create([
            'requisition_number' => 'PR-TEST-ITEM-01',
            'title' => 'Office Printer Need',
            'requested_by_user_id' => $requesterWithItemCreate->id,
            'priority' => RequisitionPriority::Normal->value,
            'currency' => 'ETB',
            'status' => RequisitionStatus::Draft->value,
            'estimated_total' => 0,
        ]);

        $this->actingAs($requesterWithItemCreate)
            ->get("/procurement/requisitions/{$draft->id}/edit?inventory_item_id={$item->id}&line_index=0")
            ->assertOk()
            ->assertInertia(fn (Assert $page): Assert => $page
                ->component('procurement/requisitions/form')
                ->where('can_create_inventory_item', true)
                ->where('prefill_line_index', 0)
                ->where('prefill_item.inventory_item_id', $item->id));
    }
}
