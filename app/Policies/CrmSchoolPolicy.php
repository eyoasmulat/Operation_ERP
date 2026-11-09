<?php

namespace App\Policies;

class CrmSchoolPolicy extends CrmPolicy
{
    protected function module(): string
    {
        return 'crm_customers';
    }
}
