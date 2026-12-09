<?php

namespace App\Services\MonthlyPlans;

use App\Authorization\AccessResolver;
use App\Models\MonthlyPlan;
use App\Models\Project;
use App\Models\User;
use App\Services\Projects\ProjectAccess;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Query\Builder as QueryBuilder;

final class MonthlyPlanAccess
{
    public function __construct(
        private readonly AccessResolver $resolver,
        private readonly ProjectAccess $projects,
    ) {}

    public function allows(User $user, string $permission, MonthlyPlan $plan): bool
    {
        $reach = $this->resolver->reach($user, $permission);

        if (! $reach->covers($plan)) {
            return false;
        }

        if ($plan->project_id === null || $reach->unrestricted) {
            return true;
        }

        if ((int) $plan->owner_user_id === (int) $user->getKey()
            || (int) $plan->reviewer_user_id === (int) $user->getKey()) {
            return true;
        }

        $project = $plan->project;

        if ($project === null || $project->visibility !== Project::VISIBILITY_RESTRICTED) {
            return true;
        }

        return $this->projects->isInvolved($user, $project)
            || in_array((int) $plan->getKey(), $reach->sharedKeys[$plan->getMorphClass()] ?? [], true);
    }

    /**
     * @param  Builder<MonthlyPlan>  $query
     * @return Builder<MonthlyPlan>
     */
    public function constrain(Builder $query, User $user, string $permission): Builder
    {
        $reach = $this->resolver->reach($user, $permission);

        $reach->constrain($query);

        if ($reach->isDenied() || $reach->unrestricted) {
            return $query;
        }

        $shared = $reach->sharedKeys[(new MonthlyPlan)->getMorphClass()] ?? [];
        $id = $user->getKey();

        return $query->where(function (Builder $q) use ($id, $shared): void {
            $q->whereNull('monthly_plans.project_id')
                ->orWhere('monthly_plans.owner_user_id', $id)
                ->orWhere('monthly_plans.reviewer_user_id', $id)
                ->orWhereIn('monthly_plans.id', $shared)
                ->orWhereExists(fn (QueryBuilder $c) => $c->from('monthly_commitments')
                    ->whereColumn('monthly_commitments.monthly_plan_id', 'monthly_plans.id')
                    ->where('monthly_commitments.assignee_user_id', $id))
                ->orWhereExists(fn (QueryBuilder $p) => $p->from('projects')
                    ->whereColumn('projects.id', 'monthly_plans.project_id')
                    ->where(fn (QueryBuilder $v) => $v
                        ->where('projects.visibility', '!=', Project::VISIBILITY_RESTRICTED)
                        ->orWhere('projects.owner_user_id', $id)
                        ->orWhere('projects.lead_user_id', $id)
                        ->orWhereExists(fn (QueryBuilder $m) => $m->from('project_members')
                            ->whereColumn('project_members.project_id', 'projects.id')
                            ->where('project_members.user_id', $id))));
        });
    }
}
