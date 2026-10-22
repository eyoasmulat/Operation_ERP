<?php

namespace App\Policies;

class OrganizationPolicy extends CrmPolicy
{
    protected function module(): string
    {
        return 'crm_organizations';
    }
}
