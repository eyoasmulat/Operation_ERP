<?php

namespace App\Services\Inventory;

use App\Models\EmployeeProfile;
use App\Models\InventoryAssignment;
use App\Models\InventoryItem;
use App\Models\InventoryMaintenance;
use App\Models\InventoryMaterialRequest;
use App\Models\InventoryStockMovement;
use App\Models\InventoryTransfer;
use App\Models\InventoryWarehouse;
use App\Models\User;
use App\Notifications\MaintenanceTechnicianAlert;
use App\Services\Notifications\NotificationDispatcher;
use App\Services\Notifications\NotificationEventPolicy;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Route;
use Throwable;

/** Fire-and-forget notification hooks for completed inventory mutations. */
class InventoryNotifier
{
    private const INVENTORY_MANAGER_PERMISSION = 'inventory.warehouses_manage';

    private const APPROVER_PERMISSION = 'inventory.requests_approve';

    public function __construct(
        private readonly NotificationDispatcher $dispatcher,
        private readonly NotificationEventPolicy $policy,
    ) {}

    public function stockOut(InventoryItem $item, InventoryStockMovement $movement): void
    {
        $warehouse = $item->warehouse;
        $reference = $movement->reference !== null && $movement->reference !== ''
            ? " Reference: {$movement->reference}."
            : '';

        $this->dispatch(
            'inventory.stock.out',
            [
                'inventory_manager' => $this->inventoryManagers(),
                'warehouse_manager' => $this->warehouseManager($warehouse),
            ],
            'Out of stock: '.$item->name,
            "[{$item->code}] in {$warehouse?->name} has reached zero available stock.{$reference}",
            route('inventory.items.index', ['item' => $item->getKey()], false),
            [
                'item_id' => $item->getKey(),
                'item_code' => $item->code,
                'warehouse_id' => $item->warehouse_id,
                'movement_id' => $movement->getKey(),
            ],
            InventoryItem::class,
            $item->getKey()
        );
    }

    public function materialRequestSubmitted(InventoryMaterialRequest $request): void
    {
        $this->dispatch(
            'inventory.material_request.submitted',
            [
                'approver' => $this->usersWithPermission(self::APPROVER_PERMISSION),
                'inventory_manager' => $this->inventoryManagers(),
            ],
            'Material request submitted: '.$request->request_no,
            "Material request {$request->request_no} is awaiting approval.",
            route('inventory.material-requests.show', $request, false),
            [
                'material_request_id' => $request->getKey(),
                'request_no' => $request->request_no,
            ],
            InventoryMaterialRequest::class,
            $request->getKey()
        );
    }

    public function materialRequestApproved(InventoryMaterialRequest $request): void
    {
        $this->dispatch(
            'inventory.material_request.approved',
            [
                'requester' => $this->user($request->requester_id),
                'inventory_manager' => $this->inventoryManagers(),
            ],
            'Material request approved: '.$request->request_no,
            "Your material request {$request->request_no} was approved and stock has been reserved.",
            route('inventory.material-requests.show', $request, false),
            [
                'material_request_id' => $request->getKey(),
                'request_no' => $request->request_no,
            ],
            InventoryMaterialRequest::class,
            $request->getKey()
        );
    }

    public function materialRequestRejected(InventoryMaterialRequest $request): void
    {
        $reason = trim((string) $request->reject_reason);

        $this->dispatch(
            'inventory.material_request.rejected',
            [
                'requester' => $this->user($request->requester_id),
                'approver' => $this->user($request->approved_by),
                'inventory_manager' => $this->inventoryManagers(),
            ],
            'Material request rejected: '.$request->request_no,
            "Your material request {$request->request_no} was rejected. Reason: {$reason}",
            route('inventory.material-requests.show', $request, false),
            [
                'material_request_id' => $request->getKey(),
                'request_no' => $request->request_no,
                'reject_reason' => $reason,
            ],
            InventoryMaterialRequest::class,
            $request->getKey()
        );
    }

    public function materialRequestIssued(InventoryMaterialRequest $request, string $quantityIssued): void
    {
        $this->dispatch(
            'inventory.material_request.issued',
            [
                'requester' => $this->user($request->requester_id),
                'inventory_manager' => $this->inventoryManagers(),
            ],
            'Material issued: '.$request->request_no,
            rtrim(rtrim($quantityIssued, '0'), '.')." unit(s) were issued for material request {$request->request_no}.",
            route('inventory.material-requests.show', $request, false),
            [
                'material_request_id' => $request->getKey(),
                'request_no' => $request->request_no,
                'quantity_issued' => $quantityIssued,
            ],
            InventoryMaterialRequest::class,
            $request->getKey()
        );
    }

    public function transferDispatched(InventoryTransfer $transfer): void
    {
        $this->dispatch(
            'inventory.transfer.dispatched',
            [
                'warehouse_manager' => $this->warehouseManager($transfer->toWarehouse),
                'inventory_manager' => $this->inventoryManagers(),
            ],
            'Transfer dispatched: '.$transfer->transfer_no,
            "Transfer {$transfer->transfer_no} is in transit to {$transfer->toWarehouse?->name}.",
            route('inventory.transfers.show', $transfer, false),
            [
                'transfer_id' => $transfer->getKey(),
                'transfer_no' => $transfer->transfer_no,
                'to_warehouse_id' => $transfer->to_warehouse_id,
            ],
            InventoryTransfer::class,
            $transfer->getKey()
        );
    }

    public function transferReceived(InventoryTransfer $transfer): void
    {
        $this->dispatch(
            'inventory.transfer.received',
            [
                'warehouse_manager' => $this->warehouseManager($transfer->fromWarehouse),
                'inventory_manager' => $this->inventoryManagers(),
            ],
            'Transfer received: '.$transfer->transfer_no,
            "Transfer {$transfer->transfer_no} was received by {$transfer->toWarehouse?->name}.",
            route('inventory.transfers.show', $transfer, false),
            [
                'transfer_id' => $transfer->getKey(),
                'transfer_no' => $transfer->transfer_no,
                'quantity_received' => (string) $transfer->quantity_received,
            ],
            InventoryTransfer::class,
            $transfer->getKey()
        );
    }

    public function transferDiscrepancy(InventoryTransfer $transfer, string $shortQuantity): void
    {
        $this->dispatch(
            'inventory.transfer.discrepancy',
            [
                'inventory_manager' => $this->inventoryManagers(),
                'warehouse_manager' => $this->warehouseManager($transfer->fromWarehouse),
            ],
            'Transfer discrepancy: '.$transfer->transfer_no,
            "Transfer {$transfer->transfer_no} was received short by {$shortQuantity} unit(s).",
            route('inventory.transfers.show', $transfer, false),
            [
                'transfer_id' => $transfer->getKey(),
                'transfer_no' => $transfer->transfer_no,
                'short_quantity' => $shortQuantity,
            ],
            InventoryTransfer::class,
            $transfer->getKey()
        );
    }

    public function assetAssigned(InventoryAssignment $assignment): void
    {
        $item = $assignment->item;

        $this->dispatch(
            'inventory.asset.assigned',
            [
                'employee' => $this->employeeUser($assignment->employee),
                'inventory_manager' => $this->inventoryManagers(),
            ],
            'Asset assigned to you: '.$item?->name,
            "Asset [{$item?->code}] {$item?->name} was assigned to you.".
            ($assignment->expected_return_at !== null
                ? ' Expected return: '.$assignment->expected_return_at->toDateString().'.'
                : ''),
            route('inventory.assignments.show', $assignment, false),
            [
                'assignment_id' => $assignment->getKey(),
                'item_id' => $assignment->item_id,
                'employee_id' => $assignment->employee_id,
            ],
            InventoryAssignment::class,
            $assignment->getKey()
        );
    }

    public function assetReturned(InventoryAssignment $assignment): void
    {
        $item = $assignment->item;

        $this->dispatch(
            'inventory.asset.returned',
            [
                'inventory_manager' => $this->inventoryManagers(),
                'warehouse_manager' => $this->warehouseManager($item?->warehouse),
            ],
            'Asset returned for inspection: '.$item?->name,
            "Asset [{$item?->code}] {$item?->name} was returned and is awaiting inspection.",
            route('inventory.assignments.show', $assignment, false),
            [
                'assignment_id' => $assignment->getKey(),
                'item_id' => $assignment->item_id,
                'condition_after' => $assignment->condition_after?->value,
            ],
            InventoryAssignment::class,
            $assignment->getKey()
        );
    }

    public function assetOverdue(InventoryAssignment $assignment, ?string $scanDate = null): void
    {
        $date = $scanDate ?? now()->toDateString();
        $item = $assignment->item;

        $this->dispatch(
            'inventory.asset.overdue_return',
            [
                'employee' => $this->employeeUser($assignment->employee),
                'inventory_manager' => $this->inventoryManagers(),
            ],
            'Overdue asset return: '.$item?->name,
            "Asset [{$item?->code}] {$item?->name} was due back on ".
            $assignment->expected_return_at?->toDateString().' and has not been returned.',
            route('inventory.assignments.show', $assignment, false),
            [
                'assignment_id' => $assignment->getKey(),
                'item_id' => $assignment->item_id,
                'expected_return_at' => $assignment->expected_return_at?->toDateString(),
            ],
            InventoryAssignment::class,
            $assignment->getKey(),
            'inventory.asset.overdue_return:'.$assignment->getKey().':'.$date
        );
    }

    public function maintenanceRequested(InventoryMaintenance $maintenance): void
    {
        $item = $maintenance->item;
        $url = Route::has('inventory.maintenance.show')
            ? route('inventory.maintenance.show', $maintenance, false)
            : '/inventory/items';
        $title = 'Maintenance requested: '.$item?->name;
        $body = "Maintenance {$maintenance->maintenance_no} was reported for [{$item?->code}] {$item?->name}: {$maintenance->issue}";

        $this->dispatch(
            'inventory.maintenance.requested',
            [
                'warehouse_manager' => $this->warehouseManager($item?->warehouse),
                'inventory_manager' => $this->inventoryManagers(),
                'technician' => $this->userByEmail($maintenance->technician_email),
            ],
            $title,
            $body,
            $url,
            [
                'maintenance_id' => $maintenance->getKey(),
                'maintenance_no' => $maintenance->maintenance_no,
                'item_id' => $maintenance->item_id,
                'technician' => $maintenance->technician,
            ],
            InventoryMaintenance::class,
            $maintenance->getKey()
        );

        $email = $maintenance->technician_email;

        if ($email === null || $email === '' || filter_var($email, FILTER_VALIDATE_EMAIL) === false) {
            return;
        }

        DB::afterCommit(function () use ($email, $maintenance, $title, $body, $url): void {
            try {
                Notification::route('mail', $email)->notify(
                    new MaintenanceTechnicianAlert($maintenance, $title, $body, $url)
                );
            } catch (Throwable $exception) {
                report($exception);
            }
        });
    }

    public function maintenanceCompleted(InventoryMaintenance $maintenance): void
    {
        $item = $maintenance->item;

        $this->dispatch(
            'inventory.maintenance.completed',
            [
                'requester' => $this->user($maintenance->reported_by),
                'warehouse_manager' => $this->warehouseManager($item?->warehouse),
                'inventory_manager' => $this->inventoryManagers(),
            ],
            'Maintenance completed: '.$item?->name,
            "Maintenance {$maintenance->maintenance_no} for [{$item?->code}] {$item?->name} is complete.",
            Route::has('inventory.maintenance.show')
            ? route('inventory.maintenance.show', $maintenance, false)
            : '/inventory/items',
            [
                'maintenance_id' => $maintenance->getKey(),
                'maintenance_no' => $maintenance->maintenance_no,
                'item_id' => $maintenance->item_id,
            ],
            InventoryMaintenance::class,
            $maintenance->getKey()
        );
    }

    /**
     * @param  array<string, User|list<User>|null>  $candidates
     * @param  array<string, mixed>  $meta
     */
    private function dispatch(
        string $eventKey,
        array $candidates,
        string $title,
        string $body,
        ?string $url,
        array $meta,
        ?string $subjectType = null,
        int|string|null $subjectId = null,
        ?string $dedupeKey = null,
    ): void {
        // The alert classes are synchronous; defer the dispatch itself so a
        // rolled-back inventory transaction cannot emit a notification.
        DB::afterCommit(fn (): mixed => $this->dispatcher->send(
            $eventKey,
            $this->policy->resolveUsers($eventKey, $candidates),
            $title,
            $body,
            $url,
            $meta,
            $subjectType,
            $subjectId,
            $dedupeKey,
        ));
    }

    /** @return list<User> */
    private function inventoryManagers(): array
    {
        return $this->usersWithPermission(self::INVENTORY_MANAGER_PERMISSION);
    }

    /** @return list<User> */
    private function usersWithPermission(string $permission): array
    {
        return User::query()
            ->activeWithAnyPermission([$permission])
            ->orderBy('id')
            ->get()
            ->all();
    }

    private function user(int|string|null $id): ?User
    {
        if ($id === null || $id === '') {
            return null;
        }

        return User::query()->whereNull('deactivated_at')->find($id);
    }

    private function userByEmail(?string $email): ?User
    {
        if ($email === null || $email === '' || filter_var($email, FILTER_VALIDATE_EMAIL) === false) {
            return null;
        }

        return User::query()->whereNull('deactivated_at')->where('email', $email)->first();
    }

    private function warehouseManager(?InventoryWarehouse $warehouse): ?User
    {
        if ($warehouse === null || $warehouse->manager_id === null) {
            return null;
        }

        return User::query()->whereNull('deactivated_at')->find($warehouse->manager_id);
    }

    private function employeeUser(?EmployeeProfile $employee): ?User
    {
        if ($employee === null || $employee->user_id === null) {
            return null;
        }

        return $this->user($employee->user_id);
    }
}
