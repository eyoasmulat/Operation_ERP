<?php

namespace App\Services\Projects;

use App\Authorization\AccessResolver;
use App\Models\OrganizationalMembership;
use App\Models\Project;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Query\Builder as QueryBuilder;

final class ProjectAccess
{
    public function __construct(private readonly AccessResolver $resolver) {}

    public function allows(User $user, string $permission, Project $project): bool
    {
        if ($permission !== 'projects.view' && ! $this->canView($user, $project)) {
            return false;
        }

        $reach = $this->resolver->reach($user, $permission);

        if (! $reach->covers($project) && ! ($reach->capable && $this->participatesThroughOrganization($user, $project) && $permission !== 'projects.manage_access')) {
            return false;
        }

        if ($project->visibility !== Project::VISIBILITY_RESTRICTED || $reach->unrestricted) {
            return true;
        }

        return $this->isInvolved($user, $project)
            || $this->participatesThroughOrganization($user, $project)
            || in_array((int) $project->getKey(), $reach->sharedKeys[$project->getMorphClass()] ?? [], true);
    }

    /**
     * @param  Builder<Project>  $query
     * @return Builder<Project>
     */
    public function constrain(Builder $query, User $user, string $permission): Builder
    {
        $reach = $this->resolver->reach($user, $permission);

        if ($reach->isDenied() || $reach->unrestricted) {
            $reach->constrain($query);

            return $query;
        }

        $shared = $reach->sharedKeys[(new Project)->getMorphClass()] ?? [];

        return $query->where(function (Builder $q) use ($reach, $user, $shared): void {
            $reach->constrain($q);
            $q->orWhereExists(fn (QueryBuilder $participant) => $participant->from('project_organizations')
                ->join('organizational_memberships', 'organizational_memberships.organizational_unit_id', '=', 'project_organizations.organizational_unit_id')
                ->join('employee_profiles', 'employee_profiles.id', '=', 'organizational_memberships.employee_profile_id')
                ->whereColumn('project_organizations.project_id', 'projects.id')
                ->where('employee_profiles.user_id', $user->getKey())
                ->whereNull('employee_profiles.deleted_at')
                ->where(function (QueryBuilder $active): void {
                    $active->whereNull('organizational_memberships.ended_at')->orWhere('organizational_memberships.ended_at', '>', now());
                }));
            $q->where('projects.visibility', '!=', Project::VISIBILITY_RESTRICTED)
                ->orWhere('projects.owner_user_id', $user->getKey())
                ->orWhere('projects.lead_user_id', $user->getKey())
                ->orWhereExists(fn (QueryBuilder $member) => $member->from('project_members')
                    ->whereColumn('project_members.project_id', 'projects.id')
                    ->where('project_members.user_id', $user->getKey()))
                ->orWhereExists(fn (QueryBuilder $participant) => $participant->from('project_organizations')
                    ->join('organizational_memberships', 'organizational_memberships.organizational_unit_id', '=', 'project_organizations.organizational_unit_id')
                    ->join('employee_profiles', 'employee_profiles.id', '=', 'organizational_memberships.employee_profile_id')
                    ->whereColumn('project_organizations.project_id', 'projects.id')
                    ->where('employee_profiles.user_id', $user->getKey())
                    ->whereNull('employee_profiles.deleted_at')
                    ->where(function (QueryBuilder $active): void {
                        $active->whereNull('organizational_memberships.ended_at')->orWhere('organizational_memberships.ended_at', '>', now());
                    }))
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

    private function participatesThroughOrganization(User $user, Project $project): bool
    {
        return OrganizationalMembership::query()
            ->whereHas('employeeProfile', fn ($query) => $query->where('user_id', $user->getKey()))
            ->whereIn('organizational_unit_id', $project->participatingOrganizations()->pluck('organizational_unit_id'))
            ->exists();
    }

    private function canView(User $user, Project $project): bool
    {
        $viewReach = $this->resolver->reach($user, 'projects.view');

        return $viewReach->covers($project)
            || ($viewReach->capable && $this->isInvolved($user, $project))
            || ($viewReach->capable && $this->participatesThroughOrganization($user, $project));
    }
}
