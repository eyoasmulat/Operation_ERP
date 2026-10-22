<?php

namespace App\Policies;

class CustomerPolicy extends CrmPolicy
{
    protected function module(): string
    {
        return 'crm_customers';
    }
}
