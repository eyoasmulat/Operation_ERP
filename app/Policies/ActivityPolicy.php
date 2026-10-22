<?php

namespace App\Policies;

class ActivityPolicy extends CrmPolicy
{
    protected function module(): string
    {
        return 'crm_activities';
    }
}
