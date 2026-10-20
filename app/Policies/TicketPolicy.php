<?php

namespace App\Policies;

use App\Models\Ticket;
use App\Models\User;
use App\Services\Tickets\TicketAccess;

class TicketPolicy
{
    public function __construct(private readonly TicketAccess $access) {}

    public function viewAny(User $actor): bool
    {
        return $actor->can('tickets.view');
    }

    public function view(User $actor, Ticket $ticket): bool
    {
        return $this->access->allows($actor, 'tickets.view', $ticket);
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
}
