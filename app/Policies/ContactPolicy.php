<?php

namespace App\Policies;

class ContactPolicy extends CrmPolicy
{
    protected function module(): string
    {
        return 'crm_contacts';
    }
}
