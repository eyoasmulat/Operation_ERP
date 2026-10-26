<?php

namespace App\Policies;

use App\Models\EmployeeProfile;
use App\Models\PerformanceDevelopmentPlan;
use App\Models\PerformanceTrainingRecommendation;
use App\Models\User;

/** Employees see and write their own plan; managers (performance.update in scope) write and agree plans for their people. */
class PerformanceDevelopmentPlanPolicy
{
    public function viewAny(User $actor): bool
    {
        return $actor->can('performance.view') || $actor->employeeProfile()->exists();
    }

    public function view(User $actor, PerformanceDevelopmentPlan $plan): bool
    {
        return $this->owns($actor, $plan) || $actor->can('performance.view', $plan->employee);
    }

    public function update(User $actor, PerformanceDevelopmentPlan $plan): bool
    {
        return ! in_array($plan->status, ['completed', 'cancelled'], true)
            && ($this->owns($actor, $plan) || (! $this->owns($actor, $plan) && $actor->can('performance.update', $plan->employee)));
    }

    public function agree(User $actor, PerformanceDevelopmentPlan $plan): bool
    {
        return $plan->status === 'draft'
            && (int) $plan->created_by !== (int) $actor->getKey()
            && ($this->owns($actor, $plan) || $actor->can('performance.update', $plan->employee));
    }

    /** Recommending training is a manager action. */
    public function recommend(User $actor, EmployeeProfile $employee): bool
    {
        return (int) $employee->user_id !== (int) $actor->getKey() && $actor->can('performance.update', $employee);
    }

    public function respondToRecommendation(User $actor, PerformanceTrainingRecommendation $recommendation): bool
    {
        return (int) $recommendation->employee?->user_id === (int) $actor->getKey();
    }

    private function owns(User $actor, PerformanceDevelopmentPlan $plan): bool
    {
        return $plan->employee !== null && (int) $plan->employee->user_id === (int) $actor->getKey();
    }
}
