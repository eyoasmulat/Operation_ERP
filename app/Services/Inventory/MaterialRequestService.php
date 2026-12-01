<?php

namespace App\Services\Inventory;

use App\Enums\RequestStatus;
use App\Models\InventoryItem;
use App\Models\InventoryMaterialRequest;
use App\Models\InventoryMaterialRequestLine;
use App\Models\User;
use App\Services\IdSequenceService;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * Material request lifecycle: draft -> submitted -> approved/rejected ->
 * partially fulfilled / fulfilled -> closed.
 *
 * Approval reserves stock; stock is only reduced when an authorised officer
 * issues the requested quantity.
 */
class MaterialRequestService
{
    public function __construct(
        protected readonly StockMovementService $stockMovementService,
        protected readonly IdSequenceService $idSequenceService,
        protected readonly InventoryNotifier $notifier,
    ) {}

    /**
     * @param  array{warehouse_id: int, department_id?: int|null, required_date?: string|null, purpose?: string|null, notes?: string|null}  $attributes
     * @param  list<array{item_id: int, quantity: string|float, notes?: string|null}>  $lines
     */
    public function create(User $requester, array $attributes, array $lines): InventoryMaterialRequest
    {
        if ($lines === []) {
            throw new InvalidArgumentException('A material request needs at least one line.');
        }

        return DB::transaction(function () use ($requester, $attributes, $lines): InventoryMaterialRequest {
            $request = InventoryMaterialRequest::create([
                'request_no' => $this->idSequenceService->next('inventory_request'),
                'requester_id' => $requester->id,
                'department_id' => $attributes['department_id'] ?? null,
                'warehouse_id' => $attributes['warehouse_id'],
                'required_date' => $attributes['required_date'] ?? null,
                'purpose' => $attributes['purpose'] ?? null,
                'status' => RequestStatus::Draft,
                'notes' => $attributes['notes'] ?? null,
            ]);

            foreach ($lines as $line) {
                $request->lines()->create([
                    'item_id' => $line['item_id'],
                    'quantity_requested' => $line['quantity'],
                    'notes' => $line['notes'] ?? null,
                ]);
            }

            return $request->load('lines');
        });
    }

    public function submit(InventoryMaterialRequest $request, User $actor): InventoryMaterialRequest
    {
        return DB::transaction(function () use ($request): InventoryMaterialRequest {
            $locked = $this->lock($request);

            if ($locked->status !== RequestStatus::Draft) {
                throw new InvalidArgumentException('Only draft requests can be submitted.');
            }

            if ($locked->lines()->count() === 0) {
                throw new InvalidArgumentException('A material request needs at least one line.');
            }

            $locked->status = RequestStatus::Submitted;
            $locked->save();

            $this->notifier->materialRequestSubmitted($locked);

            return $locked;
        });
    }

    public function approve(InventoryMaterialRequest $request, User $approver): InventoryMaterialRequest
    {
        return DB::transaction(function () use ($request, $approver): InventoryMaterialRequest {
            $locked = $this->lock($request);

            if ($locked->status !== RequestStatus::Submitted) {
                throw new InvalidArgumentException('Only submitted requests can be approved.');
            }

            foreach ($locked->lines as $line) {
                $item = InventoryItem::query()->findOrFail($line->item_id);

                $this->stockMovementService->reserve($item, $line->quantity_requested);

                $line->quantity_reserved = $line->quantity_requested;
                $line->save();
            }

            $locked->status = RequestStatus::Approved;
            $locked->approved_by = $approver->id;
            $locked->approved_at = now();
            $locked->save();

            $this->notifier->materialRequestApproved($locked);

            return $locked;
        });
    }

    public function reject(InventoryMaterialRequest $request, User $approver, string $reason): InventoryMaterialRequest
    {
        if (trim($reason) === '') {
            throw new InvalidArgumentException('A rejection reason is required.');
        }

        return DB::transaction(function () use ($request, $approver, $reason): InventoryMaterialRequest {
            $locked = $this->lock($request);

            if (! in_array($locked->status, [RequestStatus::Draft, RequestStatus::Submitted], true)) {
                throw new InvalidArgumentException('Only draft or submitted requests can be rejected.');
            }

            $locked->status = RequestStatus::Rejected;
            $locked->approved_by = $approver->id;
            $locked->approved_at = now();
            $locked->reject_reason = $reason;
            $locked->save();

            $this->notifier->materialRequestRejected($locked);

            return $locked;
        });
    }

    /**
     * Issue stock for one or more lines.
     *
     * @param  array<int, string|float>  $quantities  Line id => quantity to issue.
     */
    public function issue(InventoryMaterialRequest $request, User $issuer, array $quantities): InventoryMaterialRequest
    {
        return DB::transaction(function () use ($request, $issuer, $quantities): InventoryMaterialRequest {
            $locked = $this->lock($request);

            if (! $locked->status->canIssue()) {
                throw new InvalidArgumentException('Only approved or partially fulfilled requests can be issued.');
            }

            $issuedAny = false;
            $issuedTotal = '0.0000';

            foreach ($locked->lines as $line) {
                $quantity = (string) ($quantities[$line->id] ?? '0');

                if (bccomp($quantity, '0', 4) <= 0) {
                    continue;
                }

                $remaining = bcsub((string) $line->quantity_requested, (string) $line->quantity_issued, 4);

                if (bccomp($quantity, $remaining, 4) > 0) {
                    throw new InvalidArgumentException("Cannot issue {$quantity} of [{$line->item_id}]; only {$remaining} remains.");
                }

                $item = InventoryItem::query()->findOrFail($line->item_id);

                $this->stockMovementService->issueReserved(
                    $item,
                    $quantity,
                    $issuer,
                    $locked->request_no,
                    'Material request issue'
                );

                $line->quantity_issued = bcadd((string) $line->quantity_issued, $quantity, 4);
                $line->quantity_reserved = bcsub((string) $line->quantity_reserved, $quantity, 4);

                if (bccomp((string) $line->quantity_reserved, '0', 4) < 0) {
                    $line->quantity_reserved = '0.0000';
                }

                $line->save();
                $issuedAny = true;
                $issuedTotal = bcadd($issuedTotal, $quantity, 4);
            }

            $locked->refresh()->load('lines');

            $allIssued = $locked->lines->every(
                fn (InventoryMaterialRequestLine $line): bool => $line->isFullyIssued()
            );

            if ($allIssued) {
                $locked->status = RequestStatus::Fulfilled;
            } elseif ($issuedAny) {
                $locked->status = RequestStatus::PartiallyFulfilled;
            }

            $locked->save();

            if ($issuedAny) {
                $this->notifier->materialRequestIssued($locked, bcadd($issuedTotal, '0', 4));
            }

            return $locked;
        });
    }

    public function close(InventoryMaterialRequest $request, User $actor): InventoryMaterialRequest
    {
        return DB::transaction(function () use ($request): InventoryMaterialRequest {
            $locked = $this->lock($request);

            if (! in_array($locked->status, [RequestStatus::Approved, RequestStatus::PartiallyFulfilled, RequestStatus::Fulfilled], true)) {
                throw new InvalidArgumentException('Only approved, partially fulfilled or fulfilled requests can be closed.');
            }

            $this->releaseRemainingReservations($locked);

            $locked->status = RequestStatus::Closed;
            $locked->closed_at = now();
            $locked->save();

            return $locked;
        });
    }

    public function cancel(InventoryMaterialRequest $request, User $actor): InventoryMaterialRequest
    {
        return DB::transaction(function () use ($request): InventoryMaterialRequest {
            $locked = $this->lock($request);

            if (! $locked->status->isOpen()) {
                throw new InvalidArgumentException('Only open requests can be cancelled.');
            }

            $this->releaseRemainingReservations($locked);

            $locked->status = RequestStatus::Cancelled;
            $locked->closed_at = now();
            $locked->save();

            return $locked;
        });
    }

    private function releaseRemainingReservations(InventoryMaterialRequest $request): void
    {
        foreach ($request->lines as $line) {
            if (bccomp((string) $line->quantity_reserved, '0', 4) <= 0) {
                continue;
            }

            $item = InventoryItem::query()->findOrFail($line->item_id);
            $this->stockMovementService->release($item, $line->quantity_reserved);

            $line->quantity_reserved = '0.0000';
            $line->save();
        }
    }

    private function lock(InventoryMaterialRequest $request): InventoryMaterialRequest
    {
        return InventoryMaterialRequest::query()
            ->with('lines')
            ->whereKey($request->getKey())
            ->lockForUpdate()
            ->firstOrFail();
    }
}
