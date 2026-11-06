<?php

namespace App\Policies;

class CrmSegmentPolicy extends CrmPolicy
{
    protected function module(): string
    {
        return 'crm_segments';
    }
}

