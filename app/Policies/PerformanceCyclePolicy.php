<?php

namespace App\Policies;

use App\Models\PerformanceCycle;
use App\Models\User;

class PerformanceCyclePolicy
{
    public function viewAny(User $actor): bool
    {
        return $actor->can('performance.manage_settings') || $actor->can('performance.configure') || $actor->can('performance.view');
    }

    public function view(User $actor, PerformanceCycle $cycle): bool
    {
        return $this->viewAny($actor);
    }

    public function manage(User $actor): bool
    {
        return $actor->can('performance.manage_settings') || $actor->can('performance.configure');
    }
}
