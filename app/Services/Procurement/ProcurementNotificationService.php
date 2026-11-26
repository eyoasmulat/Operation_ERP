<?php

namespace App\Services\Procurement;

use App\Models\ProcurementOrder;
use App\Models\ProcurementRequisition;
use App\Models\User;
use App\Services\Notifications\NotificationDispatcher;
use Illuminate\Support\Collection;

final class ProcurementNotificationService
{
    public function __construct(
        private readonly NotificationDispatcher $dispatcher,
    ) {}

    public function notifyRequisitionSubmitted(ProcurementRequisition $requisition): void
    {
        $requisition->loadMissing('requester:id,name');

        $approvers = $this->activeUsersWithPermission('procurement_requisitions.approve')
            ->reject(fn (User $u): bool => (int) $u->id === (int) $requisition->requested_by_user_id);

        if ($approvers->isEmpty()) {
            return;
        }

        $requester = $requisition->requester?->name ?? 'An employee';
        $amount = number_format((float) $requisition->estimated_total, 2).' '.$requisition->currency;

        $this->dispatcher->send(
            eventKey: 'procurement.requisition_submitted',
            recipients: $approvers,
            title: "Requisition {$requisition->requisition_number} awaiting approval",
            body: "{$requester} submitted \"{$requisition->title}\" (est. {$amount}).",
            url: "/procurement/requisitions/{$requisition->id}",
            meta: [
                'requisition_id' => $requisition->id,
                'requisition_number' => $requisition->requisition_number,
            ],
        );
    }

    public function notifyRequisitionApproved(ProcurementRequisition $requisition): void
    {
        $requisition->loadMissing(['requester:id,name,email', 'approver:id,name']);

        if ($requisition->requester === null) {
            return;
        }

        $amount = number_format((float) $requisition->estimated_total, 2).' '.$requisition->currency;
        $approver = $requisition->approver?->name ?? 'A manager';

        $this->dispatcher->send(
            eventKey: 'procurement.requisition_approved',
            recipients: [$requisition->requester],
            title: "Requisition {$requisition->requisition_number} approved",
            body: "{$approver} approved your requisition \"{$requisition->title}\" (est. {$amount}). It is ready to convert to a Purchase Order.",
            url: "/procurement/requisitions/{$requisition->id}",
            meta: [
                'requisition_id' => $requisition->id,
                'requisition_number' => $requisition->requisition_number,
            ],
        );
    }

    public function notifyRequisitionRejected(ProcurementRequisition $requisition): void
    {
        $requisition->loadMissing(['requester:id,name,email', 'rejecter:id,name']);

        if ($requisition->requester === null) {
            return;
        }

        $reason = $requisition->rejection_reason ?: 'No reason specified.';

        $this->dispatcher->send(
            eventKey: 'procurement.requisition_rejected',
            recipients: [$requisition->requester],
            title: "Requisition {$requisition->requisition_number} rejected",
            body: "Your requisition \"{$requisition->title}\" was rejected. Reason: {$reason}",
            url: "/procurement/requisitions/{$requisition->id}",
            meta: [
                'requisition_id' => $requisition->id,
                'requisition_number' => $requisition->requisition_number,
            ],
        );
    }

    public function notifyOrderIssued(ProcurementOrder $order): void
    {
        if ($order->requisition_id === null) {
            return;
        }

        $order->loadMissing(['requisition.requester:id,name,email', 'vendor:id,name']);
        $requester = $order->requisition?->requester;

        if ($requester === null) {
            return;
        }

        $vendorName = $order->vendor?->name ?? 'the vendor';
        $total = number_format((float) $order->total, 2).' '.$order->currency;

        $this->dispatcher->send(
            eventKey: 'procurement.order_issued',
            recipients: [$requester],
            title: "Purchase Order {$order->po_number} issued",
            body: "PO {$order->po_number} ({$total}) has been issued to {$vendorName} for requisition {$order->requisition?->requisition_number}.",
            url: "/procurement/orders/{$order->id}",
            meta: [
                'order_id' => $order->id,
                'po_number' => $order->po_number,
                'requisition_id' => $order->requisition_id,
            ],
        );
    }

    /**
     * @return Collection<int, User>
     */
    private function activeUsersWithPermission(string $permission): Collection
    {
        return User::query()
            ->whereNull('deactivated_at')
            ->get()
            ->filter(fn (User $u): bool => $u->can($permission))
            ->values();
    }
}
