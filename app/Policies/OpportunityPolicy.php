<?php

namespace App\Policies;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;

class OpportunityPolicy extends CrmPolicy
{
    protected function module(): string
    {
        return 'crm_opportunities';
    }

    public function changeStage(User $user, Model $model): bool
    {
        return $this->access->allows($user, 'crm_opportunities.change_stage', $model);
    }
}
