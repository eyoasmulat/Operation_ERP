<?php

namespace App\Policies;

use App\Models\User;
use App\Models\WeeklyCommitment;
use App\Models\WeeklyPlan;
use App\Services\WeeklyPlans\WeeklyPlanAccess;

class WeeklyPlanPolicy
{
    public function __construct(private readonly WeeklyPlanAccess $access) {}

    public function viewAny(User $actor): bool
    {
        return $actor->can('weekly_plans.view');
    }

    public function view(User $actor, WeeklyPlan $plan): bool
    {
        return $this->access->allows($actor, 'weekly_plans.view', $plan);
    }

    public function create(User $actor): bool
    {
        return $actor->can('weekly_plans.create');
    }

    public function update(User $actor, WeeklyPlan $plan): bool
    {
        if ($plan->isClosed()) {
            return false;
        }

        if ($this->hasAdminOverride($actor)) {
            return true;
        }

        return $plan->isEditable() && $this->access->allows($actor, 'weekly_plans.update', $plan);
    }

    /** Draft edits, or mid-week commitment adds when the plan is active and config allows. */
    public function amendCommitments(User $actor, WeeklyPlan $plan): bool
    {
        if ($plan->isClosed()) {
            return false;
        }

        if ($this->hasAdminOverride($actor)) {
            return true;
        }

        if (! $this->access->allows($actor, 'weekly_plans.update', $plan)) {
            return false;
        }

        if ($plan->isEditable()) {
            return true;
        }

        return $plan->isActive() && (bool) config('weekly_plans.mid_week_amendments', true);
    }

    private function hasAdminOverride(User $actor): bool
    {
        return $actor->can('weekly_plans.manage_settings');
    }

    public function approvePlan(User $actor, WeeklyPlan $plan): bool
    {
        return $this->access->allows($actor, 'weekly_plans.approve_plan', $plan);
    }

    public function submitCommitment(User $actor, WeeklyPlan $plan): bool
    {
        return $plan->isActive() && $this->access->allows($actor, 'weekly_plans.submit_commitment', $plan);
    }

    public function reviewCommitment(User $actor, WeeklyPlan $plan): bool
    {
        return $plan->isActive() && $this->access->allows($actor, 'weekly_plans.review_commitment', $plan);
    }

    public function close(User $actor, WeeklyPlan $plan): bool
    {
        return $plan->isActive() && $this->access->allows($actor, 'weekly_plans.close', $plan);
    }

    public function cancel(User $actor, WeeklyPlan $plan): bool
    {
        if ($plan->isClosed()) {
            return false;
        }

        return $this->access->allows($actor, 'weekly_plans.update', $plan)
            || $this->access->allows($actor, 'weekly_plans.close', $plan);
    }

    public function manageEvidence(User $actor, WeeklyPlan $plan): bool
    {
        return $plan->isActive() && $this->access->allows($actor, 'weekly_plans.manage_evidence', $plan);
    }

    public function manageDependencies(User $actor, WeeklyPlan $plan): bool
    {
        return $plan->isEditable() && $this->access->allows($actor, 'weekly_plans.manage_dependencies', $plan);
    }

    public function submitOwnCommitment(User $actor, WeeklyCommitment $commitment): bool
    {
        $plan = $commitment->plan;

        if ($plan === null || ! $this->submitCommitment($actor, $plan)) {
            return false;
        }

        return (int) $commitment->assignee_user_id === (int) $actor->getKey()
            || (int) $plan->owner_user_id === (int) $actor->getKey()
            || $actor->can('weekly_plans.review_commitment');
    }

    public function planProject(User $actor, ?WeeklyPlan $plan = null): bool
    {
        if ($plan !== null && ($plan->plan_scope === 'project' || $plan->project_id !== null)) {
            return true;
        }

        return $actor->can('projects.manage_scope')
            || $actor->can('projects.update')
            || $actor->can('projects.create')
            || $actor->can('projects.manage_members')
            || $actor->can('weekly_plans.manage_settings')
            || ($actor->can('weekly_plans.approve_plan') && $actor->can('projects.view'));
    }

    public function planDepartment(User $actor, ?WeeklyPlan $plan = null): bool
    {
        if ($plan !== null && ($plan->plan_scope === 'unit' || ($plan->organizational_unit_id !== null && $plan->project_id === null))) {
            return true;
        }

        return $actor->can('organizational_units.update')
            || $actor->can('organizational_units.create')
            || $actor->can('weekly_plans.approve_plan')
            || $actor->can('weekly_plans.manage_settings');
    }
}
