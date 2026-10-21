<?php

namespace App\Policies;

use App\Models\CrmActivity;
use App\Models\User;

/** An activity can be completed or removed by whoever created it or is assigned to it. */
class CrmActivityPolicy
{
    public function update(User $user, CrmActivity $activity): bool
    {
        return (int) $activity->created_by_id === (int) $user->id
            || (int) $activity->assigned_to_id === (int) $user->id;
    }

    public function delete(User $user, CrmActivity $activity): bool
    {
        return $this->update($user, $activity);
    }
}
