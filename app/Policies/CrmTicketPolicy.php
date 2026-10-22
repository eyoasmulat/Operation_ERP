<?php

namespace App\Policies;

class CrmTicketPolicy extends CrmPolicy
{
    protected function module(): string
    {
        return 'crm_tickets';
    }
}
