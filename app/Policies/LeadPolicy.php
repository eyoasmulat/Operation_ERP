<?php

namespace App\Policies;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;

class LeadPolicy extends CrmPolicy
{
    protected function module(): string
    {
        return 'crm_leads';
    }

    public function convert(User $user, Model $model): bool
    {
        return $this->access->allows($user, 'crm_leads.convert', $model);
    }
}
