<?php

namespace App\Policies;

class CampaignPolicy extends CrmPolicy
{
    protected function module(): string
    {
        return 'crm_campaigns';
    }
}

