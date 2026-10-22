<?php

namespace App\Services\Projects;

use App\Authorization\AccessResolver;
use App\Models\Project;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Query\Builder as QueryBuilder;

final class ProjectAccess
{
    public function __construct(private readonly AccessResolver $resolver) {}

    public function allows(User $user, string $permission, Project $project): bool
    {
        $reach = $this->resolver->reach($user, $permission);

        if (! $reach->covers($project)) {
            return false;
        }

        if ($project->visibility !== Project::VISIBILITY_RESTRICTED || $reach->unrestricted) {
            return true;
        }

        return $this->isInvolved($user, $project)
            || in_array((int) $project->getKey(), $reach->sharedKeys[$project->getMorphClass()] ?? [], true);
    }

    /**
     * @param  Builder<Project>  $query
     * @return Builder<Project>
     */
    public function constrain(Builder $query, User $user, string $permission): Builder
    {
        $reach = $this->resolver->reach($user, $permission);

        $reach->constrain($query);

        if ($reach->isDenied() || $reach->unrestricted) {
            return $query;
        }

        $shared = $reach->sharedKeys[(new Project)->getMorphClass()] ?? [];

        return $query->where(function (Builder $q) use ($user, $shared): void {
            $q->where('projects.visibility', '!=', Project::VISIBILITY_RESTRICTED)
                ->orWhere('projects.owner_user_id', $user->getKey())
                ->orWhere('projects.lead_user_id', $user->getKey())
                ->orWhereExists(fn (QueryBuilder $member) => $member->from('project_members')
                    ->whereColumn('project_members.project_id', 'projects.id')
                    ->where('project_members.user_id', $user->getKey()))
                ->orWhereIn('projects.id', $shared);
        });
    }

    /** Owner, lead or member. */
    public function isInvolved(User $user, Project $project): bool
    {
        return (int) $project->owner_user_id === (int) $user->getKey()
            || (int) $project->lead_user_id === (int) $user->getKey()
            || $project->members()->where('user_id', $user->getKey())->exists();
    }
}
