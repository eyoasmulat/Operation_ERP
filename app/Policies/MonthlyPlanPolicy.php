<?php

namespace App\Policies;

use App\Models\MonthlyCommitment;
use App\Models\MonthlyPlan;
use App\Models\User;
use App\Services\MonthlyPlans\MonthlyPlanAccess;

class MonthlyPlanPolicy
{
    public function __construct(private readonly MonthlyPlanAccess $access) {}

    public function viewAny(User $actor): bool
    {
        return $actor->can('monthly_plans.view');
    }

    public function view(User $actor, MonthlyPlan $plan): bool
    {
        return $this->access->allows($actor, 'monthly_plans.view', $plan);
    }

    public function create(User $actor): bool
    {
        return $actor->can('monthly_plans.create');
    }

    public function update(User $actor, MonthlyPlan $plan): bool
    {
        if ($plan->isClosed()) {
            return false;
        }

        if ($this->hasAdminOverride($actor)) {
            return true;
        }

        return $plan->isEditable() && $this->access->allows($actor, 'monthly_plans.update', $plan);
    }

    /** Draft edits, or mid-week commitment adds when the plan is active and config allows. */
    public function amendCommitments(User $actor, MonthlyPlan $plan): bool
    {
        if ($plan->isClosed()) {
            return false;
        }

        if ($this->hasAdminOverride($actor)) {
            return true;
        }

        if (! $this->access->allows($actor, 'monthly_plans.update', $plan)) {
            return false;
        }

        if ($plan->isEditable()) {
            return true;
        }

        return $plan->isActive() && (bool) config('monthly_plans.mid_week_amendments', true);
    }

    private function hasAdminOverride(User $actor): bool
    {
        return $actor->can('monthly_plans.manage_settings');
    }

    public function approvePlan(User $actor, MonthlyPlan $plan): bool
    {
        return $this->access->allows($actor, 'monthly_plans.approve_plan', $plan);
    }

    public function submitCommitment(User $actor, MonthlyPlan $plan): bool
    {
        return $plan->isActive() && $this->access->allows($actor, 'monthly_plans.submit_commitment', $plan);
    }

    public function reviewCommitment(User $actor, MonthlyPlan $plan): bool
    {
        return $plan->isActive() && $this->access->allows($actor, 'monthly_plans.review_commitment', $plan);
    }

    public function close(User $actor, MonthlyPlan $plan): bool
    {
        return $plan->isActive() && $this->access->allows($actor, 'monthly_plans.close', $plan);
    }

    public function cancel(User $actor, MonthlyPlan $plan): bool
    {
        if ($plan->isClosed()) {
            return false;
        }

        return $this->access->allows($actor, 'monthly_plans.update', $plan)
            || $this->access->allows($actor, 'monthly_plans.close', $plan);
    }

    public function manageEvidence(User $actor, MonthlyPlan $plan): bool
    {
        return $plan->isActive() && $this->access->allows($actor, 'monthly_plans.manage_evidence', $plan);
    }

    public function manageDependencies(User $actor, MonthlyPlan $plan): bool
    {
        return $plan->isEditable() && $this->access->allows($actor, 'monthly_plans.manage_dependencies', $plan);
    }

    public function submitOwnCommitment(User $actor, MonthlyCommitment $commitment): bool
    {
        $plan = $commitment->plan;

        if ($plan === null || ! $this->submitCommitment($actor, $plan)) {
            return false;
        }

        return (int) $commitment->assignee_user_id === (int) $actor->getKey()
            || (int) $plan->owner_user_id === (int) $actor->getKey()
            || $actor->can('monthly_plans.review_commitment');
    }

    public function planProject(User $actor, ?MonthlyPlan $plan = null): bool
    {
        if ($plan !== null && ($plan->plan_scope === 'project' || $plan->project_id !== null)) {
            return true;
        }

        return $actor->can('projects.manage_scope')
            || $actor->can('projects.update')
            || $actor->can('projects.create')
            || $actor->can('projects.manage_members')
            || $actor->can('monthly_plans.manage_settings')
            || ($actor->can('monthly_plans.approve_plan') && $actor->can('projects.view'));
    }

    public function planDepartment(User $actor, ?MonthlyPlan $plan = null): bool
    {
        if ($plan !== null && ($plan->plan_scope === 'unit' || ($plan->organizational_unit_id !== null && $plan->project_id === null))) {
            return true;
        }

        return $actor->can('organizational_units.update')
            || $actor->can('organizational_units.create')
            || $actor->can('monthly_plans.approve_plan')
            || $actor->can('monthly_plans.manage_settings');
    }
}
