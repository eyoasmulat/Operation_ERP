<?php

namespace App\Policies;

use App\Authorization\CrmAccess;
use App\Models\Ticket;
use App\Models\User;
use App\Services\Tickets\TicketAccess;

class TicketPolicy
{
    public function __construct(
        private readonly TicketAccess $access,
        private readonly CrmAccess $crmAccess,
    ) {}

    public function viewAny(User $actor): bool
    {
        return $actor->can('tickets.view');
    }

    public function view(User $actor, Ticket $ticket): bool
    {
        if ($this->access->allows($actor, 'tickets.view', $ticket)) {
            return true;
        }

        if ($actor->can('crm_customers.view')) {
            if ($ticket->customer_id !== null) {
                $customer = $ticket->relationLoaded('customer') ? $ticket->customer : $ticket->customer()->first();
                if ($customer !== null && $this->crmAccess->allows($actor, 'crm_customers.view', $customer)) {
                    return true;
                }
            }

            if ($ticket->crmMeta !== null || $ticket->crmMeta()->exists()) {
                return true;
            }
        }

        return false;
    }

    public function create(User $actor): bool
    {
        return $actor->can('tickets.create');
    }

    public function update(User $actor, Ticket $ticket): bool
    {
        return $this->access->allows($actor, 'tickets.update', $ticket);
    }

    public function assign(User $actor, Ticket $ticket): bool
    {
        return $this->access->allows($actor, 'tickets.assign', $ticket);
    }

    public function changeStatus(User $actor, Ticket $ticket): bool
    {
        return $this->access->allows($actor, 'tickets.change_status', $ticket);
    }

    public function delete(User $actor, Ticket $ticket): bool
    {
        return $this->access->allows($actor, 'tickets.update', $ticket);
    }
}
