<?php

namespace App\Policies\Procurement;

use App\Enums\Procurement\RequisitionStatus;
use App\Models\ProcurementRequisition;
use App\Models\User;

class ProcurementRequisitionPolicy
{
    public function viewAny(User $actor): bool
    {
        return $actor->can('procurement_requisitions.view');
    }

    public function view(User $actor, ProcurementRequisition $requisition): bool
    {
        return $actor->can('procurement_requisitions.view')
            || (int) $requisition->requested_by_user_id === (int) $actor->getKey();
    }

    public function create(User $actor): bool
    {
        return $actor->can('procurement_requisitions.create');
    }

    public function update(User $actor, ProcurementRequisition $requisition): bool
    {
        return $requisition->isDraft()
            && ($actor->can('procurement_requisitions.update')
                || (int) $requisition->requested_by_user_id === (int) $actor->getKey());
    }

    public function submit(User $actor, ProcurementRequisition $requisition): bool
    {
        return $requisition->isDraft()
            && ($actor->can('procurement_requisitions.create')
                || (int) $requisition->requested_by_user_id === (int) $actor->getKey());
    }

    public function approve(User $actor, ProcurementRequisition $requisition): bool
    {
        return $requisition->status === RequisitionStatus::Submitted
            && (int) $requisition->requested_by_user_id !== (int) $actor->getKey()
            && $actor->can('procurement_requisitions.approve');
    }

    public function reject(User $actor, ProcurementRequisition $requisition): bool
    {
        return $requisition->status === RequisitionStatus::Submitted
            && (int) $requisition->requested_by_user_id !== (int) $actor->getKey()
            && $actor->can('procurement_requisitions.reject');
    }

    public function cancel(User $actor, ProcurementRequisition $requisition): bool
    {
        return in_array($requisition->status, [RequisitionStatus::Draft, RequisitionStatus::Submitted], true)
            && ($actor->can('procurement_requisitions.update')
                || (int) $requisition->requested_by_user_id === (int) $actor->getKey());
    }
}
