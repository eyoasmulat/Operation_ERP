<?php

namespace Tests\Feature\Inventory;

use App\Enums\RequestStatus;
use App\Models\EmployeeProfile;
use App\Models\InventoryAssignment;
use App\Models\InventoryCategory;
use App\Models\InventoryItem;
use App\Models\InventoryMaintenance;
use App\Models\InventoryWarehouse;
use App\Models\User;
use App\Notifications\MaintenanceTechnicianAlert;
use App\Notifications\OperationalAlert;
use App\Services\Inventory\AssignmentService;
use App\Services\Inventory\MaintenanceService;
use App\Services\Inventory\MaterialRequestService;
use App\Services\Inventory\StockMovementService;
use App\Services\Inventory\TransferService;
use App\Services\Notifications\NotificationDispatcher;
use App\Services\Notifications\ReminderScanner;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use RuntimeException;
use Tests\Concerns\InteractsWithAccessControl;
use Tests\TestCase;

class InventoryNotificationTest extends TestCase
{
    use InteractsWithAccessControl;
    use RefreshDatabase;

    private function category(bool $individual = false): InventoryCategory
    {
        return InventoryCategory::create([
            'name' => $individual ? 'Equipment' : 'Consumables',
            'code' => $individual ? 'EQPT' : 'CONS',
            'track_individually' => $individual,
        ]);
    }

    private function warehouse(string $code, ?User $manager = null): InventoryWarehouse
    {
        return InventoryWarehouse::create([
            'code' => $code,
            'name' => 'Warehouse '.$code,
            'location' => 'Main Building',
            'manager_id' => $manager?->id,
        ]);
    }

    private function item(InventoryCategory $category, InventoryWarehouse $warehouse, string $quantity = '10'): InventoryItem
    {
        return InventoryItem::create([
            'name' => 'Notification Test Item',
            'category_id' => $category->id,
            'warehouse_id' => $warehouse->id,
            'unit' => 'pcs',
            'quantity' => $quantity,
        ]);
    }

    public function test_inventory_notification_events_are_registered(): void
    {
        $keys = app(NotificationDispatcher::class)->configurableEvents()->pluck('key')->all();

        foreach ([
            'inventory.stock.out',
            'inventory.material_request.submitted',
            'inventory.material_request.approved',
            'inventory.material_request.rejected',
            'inventory.material_request.issued',
            'inventory.transfer.dispatched',
            'inventory.transfer.received',
            'inventory.asset.assigned',
            'inventory.asset.returned',
            'inventory.asset.overdue_return',
            'inventory.maintenance.requested',
            'inventory.maintenance.completed',
        ] as $key) {
            $this->assertContains($key, $keys);
        }
    }

    public function test_stock_reaching_zero_notifies_inventory_and_warehouse_managers(): void
    {
        Notification::fake();

        $inventoryManager = $this->userWithPermissions(['inventory.warehouses_manage']);
        $warehouseManager = User::factory()->create();
        $warehouse = $this->warehouse('WH1', $warehouseManager);
        $item = $this->item($this->category(), $warehouse, '2');
        $actor = User::factory()->create();

        app(StockMovementService::class)->issue($item, '2', $actor, 'STOCK-1');

        foreach ([$inventoryManager, $warehouseManager] as $recipient) {
            Notification::assertSentTo($recipient, OperationalAlert::class, function (OperationalAlert $notification) use ($item): bool {
                return $notification->eventKey === 'inventory.stock.out'
                    && ($notification->meta['item_id'] ?? null) === $item->id;
            });
        }
    }

    public function test_material_request_events_notify_the_approver_and_requester(): void
    {
        Notification::fake();

        $requester = User::factory()->create();
        $approver = $this->userWithPermissions(['inventory.requests_approve']);
        $item = $this->item($this->category(), $this->warehouse('WH1'));
        $service = app(MaterialRequestService::class);

        $request = $service->create($requester, ['warehouse_id' => $item->warehouse_id], [
            ['item_id' => $item->id, 'quantity' => '5'],
        ]);
        $service->submit($request, $requester);

        Notification::assertSentTo($approver, OperationalAlert::class, fn (OperationalAlert $n): bool => $n->eventKey === 'inventory.material_request.submitted');

        $service->approve($request, $approver);

        Notification::assertSentTo($requester, OperationalAlert::class, fn (OperationalAlert $n): bool => $n->eventKey === 'inventory.material_request.approved');

        $line = $request->lines()->firstOrFail();
        $service->issue($request, $approver, [$line->id => '3']);

        Notification::assertSentTo($requester, OperationalAlert::class, function (OperationalAlert $n): bool {
            return $n->eventKey === 'inventory.material_request.issued'
                && ($n->meta['quantity_issued'] ?? null) === '3.0000';
        });

        $rejected = $service->create($requester, ['warehouse_id' => $item->warehouse_id], [
            ['item_id' => $item->id, 'quantity' => '1'],
        ]);
        $service->submit($rejected, $requester);
        $service->reject($rejected, $approver, 'No budget available');

        $this->assertSame(RequestStatus::Rejected, $rejected->fresh()->status);
        Notification::assertSentTo($requester, OperationalAlert::class, function (OperationalAlert $n): bool {
            return $n->eventKey === 'inventory.material_request.rejected'
                && ($n->meta['reject_reason'] ?? null) === 'No budget available'
                && str_contains($n->body, 'No budget available');
        });
    }

    public function test_transfer_dispatch_receipt_and_shortage_notify_the_right_managers(): void
    {
        Notification::fake();

        $inventoryManager = $this->userWithPermissions(['inventory.warehouses_manage']);
        $sourceManager = User::factory()->create();
        $destinationManager = User::factory()->create();
        $source = $this->warehouse('WH1', $sourceManager);
        $destination = $this->warehouse('WH2', $destinationManager);
        $item = $this->item($this->category(), $source, '10');
        $actor = User::factory()->create();
        $service = app(TransferService::class);

        $transfer = $service->create($actor, [
            'item_id' => $item->id,
            'to_warehouse_id' => $destination->id,
            'quantity' => '5',
        ]);
        $service->dispatch($transfer, $actor);
        $service->receive($transfer->fresh(), $actor, '4');

        Notification::assertSentTo($destinationManager, OperationalAlert::class, fn (OperationalAlert $n): bool => $n->eventKey === 'inventory.transfer.dispatched');
        Notification::assertSentTo($sourceManager, OperationalAlert::class, fn (OperationalAlert $n): bool => $n->eventKey === 'inventory.transfer.received');
        Notification::assertSentTo($inventoryManager, OperationalAlert::class, function (OperationalAlert $n): bool {
            return $n->eventKey === 'inventory.transfer.discrepancy'
                && ($n->meta['short_quantity'] ?? null) === '1.0000';
        });
    }

    public function test_asset_assignment_and_return_notify_the_employee_and_inventory_manager(): void
    {
        Notification::fake();

        $inventoryManager = $this->userWithPermissions(['inventory.warehouses_manage']);
        $employeeUser = User::factory()->create();
        $employee = EmployeeProfile::factory()->create(['user_id' => $employeeUser->id]);
        $item = $this->item($this->category(true), $this->warehouse('WH1'), '1');
        $actor = User::factory()->create();
        $service = app(AssignmentService::class);

        $assignment = $service->assign($item, ['employee_id' => $employee->id], $actor);

        Notification::assertSentTo($employeeUser, OperationalAlert::class, fn (OperationalAlert $n): bool => $n->eventKey === 'inventory.asset.assigned');

        $service->returnItem($assignment, [], $actor);

        Notification::assertSentTo($inventoryManager, OperationalAlert::class, fn (OperationalAlert $n): bool => $n->eventKey === 'inventory.asset.returned');
    }

    public function test_overdue_asset_reminder_is_sent_once_per_day(): void
    {
        Notification::fake();

        $inventoryManager = $this->userWithPermissions(['inventory.warehouses_manage']);
        $employeeUser = User::factory()->create();
        $employee = EmployeeProfile::factory()->create(['user_id' => $employeeUser->id]);
        $item = $this->item($this->category(true), $this->warehouse('WH1'), '1');
        $actor = User::factory()->create();

        InventoryAssignment::create([
            'item_id' => $item->id,
            'employee_id' => $employee->id,
            'issued_by' => $actor->id,
            'assigned_at' => now()->subDays(5),
            'expected_return_at' => now()->subDay()->toDateString(),
        ]);

        $scanner = app(ReminderScanner::class);
        $scanner->run();
        $scanner->run();

        Notification::assertSentToTimes($employeeUser, OperationalAlert::class, 1);
        Notification::assertSentToTimes($inventoryManager, OperationalAlert::class, 1);
    }

    public function test_maintenance_notifies_the_manager_external_technician_and_reporter(): void
    {
        Notification::fake();

        $warehouseManager = User::factory()->create();
        $reporter = User::factory()->create();
        $warehouse = $this->warehouse('WH1', $warehouseManager);
        $item = $this->item($this->category(true), $warehouse, '1');
        $service = app(MaintenanceService::class);

        $maintenance = $service->create($item, [
            'issue' => 'Projector will not power on',
            'technician' => 'Alex Reed',
            'technician_email' => 'alex@example.test',
        ], $reporter);

        Notification::assertSentTo($warehouseManager, OperationalAlert::class, fn (OperationalAlert $n): bool => $n->eventKey === 'inventory.maintenance.requested');
        Notification::assertSentOnDemand(MaintenanceTechnicianAlert::class, function (MaintenanceTechnicianAlert $notification, array $channels, object $notifiable): bool {
            return $notification->maintenance->maintenance_no !== ''
                && $channels === ['mail']
                && ($notifiable->routes['mail'] ?? null) === 'alex@example.test';
        });

        $service->complete($maintenance, $reporter);

        Notification::assertSentTo($reporter, OperationalAlert::class, fn (OperationalAlert $n): bool => $n->eventKey === 'inventory.maintenance.completed');
    }

    public function test_rolled_back_inventory_transaction_does_not_dispatch_notifications(): void
    {
        Notification::fake();

        $warehouseManager = User::factory()->create();
        $warehouse = $this->warehouse('WH1', $warehouseManager);
        $item = $this->item($this->category(true), $warehouse, '1');
        $reporter = User::factory()->create();

        try {
            DB::transaction(function () use ($item, $reporter): void {
                app(MaintenanceService::class)->create($item, [
                    'issue' => 'Rolled back issue',
                    'technician_email' => 'alex@example.test',
                ], $reporter);

                throw new RuntimeException('force rollback');
            });
        } catch (RuntimeException $exception) {
            $this->assertSame('force rollback', $exception->getMessage());
        }

        $this->assertDatabaseMissing('inventory_maintenance', ['item_id' => $item->id]);
        Notification::assertNothingSent();
        Notification::assertSentOnDemandTimes(MaintenanceTechnicianAlert::class, 0);
    }

    public function test_technician_email_is_stored_from_the_create_endpoint(): void
    {
        $user = $this->userWithPermissions(['inventory.maintenance_manage']);
        $item = $this->item($this->category(true), $this->warehouse('WH1'), '1');

        $response = $this->actingAs($user)->postJson('/inventory/maintenance', [
            'item_id' => $item->id,
            'issue' => 'No power',
            'technician' => 'Alex Reed',
            'technician_email' => 'alex@example.test',
        ]);

        $response->assertCreated();
        $this->assertDatabaseHas('inventory_maintenance', [
            'item_id' => $item->id,
            'technician_email' => 'alex@example.test',
        ]);
        $this->assertInstanceOf(InventoryMaintenance::class, InventoryMaintenance::query()->firstOrFail());
    }
}
