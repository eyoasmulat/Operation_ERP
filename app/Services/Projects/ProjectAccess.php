<?php

namespace App\Services\Projects;

use App\Authorization\AccessResolver;
use App\Authorization\Reach;
use App\Models\Project;
use App\Models\ProjectOrganization;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Support\Facades\DB;

final class ProjectAccess
{
    public function __construct(private readonly AccessResolver $resolver) {}

    public function allows(User $user, string $permission, Project $project): bool
    {
        if (! $this->canView($user, $project)) {
            return false;
        }

        if ($permission === 'projects.view') {
            return true;
        }

        return $this->resolver->reach($user, $permission)->covers($project);
    }

    public function canView(User $user, Project $project): bool
    {
        $reach = $this->resolver->reach($user, 'projects.view');

        if ($reach->isDenied() || $this->isExcluded($reach, $project)) {
            return false;
        }

        $involved = $reach->capable && $this->isInvolved($user, $project);
        $participates = $reach->capable && $this->participates($user, $project);

        if (! ($reach->covers($project) || $involved || $participates)) {
            return false;
        }

        // Restricted projects stay hidden even with DataScope::All unless the person is
        // involved, participates through their unit, or was given an explicit share.
        if ($project->visibility !== Project::VISIBILITY_RESTRICTED) {
            return true;
        }

        return $involved
            || $participates
            || in_array((int) $project->getKey(), $reach->sharedKeys[$project->getMorphClass()] ?? [], true);
    }

    /**
     * Projects the person may use the permission on: those they can see (the ceiling) AND those the
     * permission itself reaches.
     *
     * @param  Builder<Project>  $query
     * @return Builder<Project>
     */
    public function constrain(Builder $query, User $user, string $permission = 'projects.view'): Builder
    {
        $this->constrainVisible($query, $user, $this->resolver->reach($user, 'projects.view'));

        if ($permission !== 'projects.view') {
            $this->resolver->reach($user, $permission)->constrain($query);
        }

        return $query;
    }

    /** Owner, lead or member. */
    public function isInvolved(User $user, Project $project): bool
    {
        return (int) $project->owner_user_id === (int) $user->getKey()
            || (int) $project->lead_user_id === (int) $user->getKey()
            || $project->members()->where('user_id', $user->getKey())->exists();
    }

    /** The person belongs to an organization that participates in the project (in any role). */
    public function participates(User $user, Project $project): bool
    {
        return $this->participationRoles($user, $project) !== [];
    }

    /**
     * May this person be given work in the project (tasks, reviews, risks)? Owner, lead, members and
     * people of participating organizations, except observers.
     */
    public function canContribute(User $user, Project $project): bool
    {
        if ($this->isInvolved($user, $project)) {
            return true;
        }

        return array_diff($this->participationRoles($user, $project), [ProjectOrganization::OBSERVER]) !== [];
    }

    /**
     * Who may be added to the project as a member by someone without the widest reach: people of the
     * owning organization and of the participating organizations.
     *
     * @return list<int> user ids
     */
    public function eligibleMemberIds(Project $project): array
    {
        $units = $project->participatingOrganizations()->pluck('organizational_unit_id')
            ->push($project->organizational_unit_id)
            ->filter()
            ->map(fn ($id) => (int) $id)
            ->unique()
            ->values()
            ->all();

        return $this->userIdsInUnits($units);
    }

    /**
     * @param  list<int>  $unitIds
     * @return list<int>
     */
    public function userIdsInUnits(array $unitIds): array
    {
        if ($unitIds === []) {
            return [];
        }

        $home = DB::table('employee_profiles')
            ->whereIn('organizational_unit_id', $unitIds)
            ->whereNull('deleted_at')
            ->whereNotNull('user_id')
            ->pluck('user_id');

        $memberships = DB::table('organizational_memberships as m')
            ->join('employee_profiles as e', 'e.id', '=', 'm.employee_profile_id')
            ->whereIn('m.organizational_unit_id', $unitIds)
            ->whereNull('m.ended_at')
            ->whereNull('e.deleted_at')
            ->whereNotNull('e.user_id')
            ->pluck('e.user_id');

        return $home->merge($memberships)->map(fn ($id) => (int) $id)->unique()->values()->all();
    }

    /** @return list<string> the roles of the person's organizations in the project */
    private function participationRoles(User $user, Project $project): array
    {
        $units = $this->resolver->unitIdsOf($user);

        if ($units === [] || ! $project->exists) {
            return [];
        }

        return $project->participatingOrganizations()
            ->whereIn('organizational_unit_id', $units)
            ->pluck('role')
            ->all();
    }

    /** An explicit denial of the person's role beats every relationship. */
    private function isExcluded(Reach $reach, Project $project): bool
    {
        $unit = $project->accessOrganizationalUnitId();

        if ($unit !== null && in_array($unit, $reach->excludedUnitIds, true)) {
            return true;
        }

        $scopes = $project->accessScopes();

        foreach ($reach->excludedScopeIds as $type => $ids) {
            $value = $scopes[$type] ?? null;

            if ($value !== null && in_array((int) $value, $ids, true)) {
                return true;
            }
        }

        return false;
    }

    /**
     * (the role's scope reaches the project OR the person is involved / participates)
     * AND (the project is not restricted OR the person is involved / participates / was given a share).
     *
     * @param  Builder<Project>  $query
     */
    private function constrainVisible(Builder $query, User $user, Reach $view): void
    {
        if ($view->isDenied()) {
            $query->whereRaw('1 = 0');

            return;
        }

        $userId = $user->getKey();
        $units = $this->resolver->unitIdsOf($user);
        $shared = $view->sharedKeys[(new Project)->getMorphClass()] ?? [];

        $involved = fn (Builder $q) => $q
            ->orWhere('projects.owner_user_id', $userId)
            ->orWhere('projects.lead_user_id', $userId)
            ->orWhereExists(fn (QueryBuilder $member) => $member->from('project_members')
                ->whereColumn('project_members.project_id', 'projects.id')
                ->where('project_members.user_id', $userId));

        $participates = fn (QueryBuilder $p) => $p->from('project_organizations')
            ->whereColumn('project_organizations.project_id', 'projects.id')
            ->whereIn('project_organizations.organizational_unit_id', $units === [] ? [0] : $units);

        if ($view->unrestricted) {
            // Explicit denials still apply; unrestricted does not unlock restricted projects.
            $view->constrain($query);
        } else {
            $query->where(function (Builder $outer) use ($view, $involved, $participates): void {
                // Path 1: the permission's own scope (its constrain() also applies the explicit denials).
                $outer->where(fn (Builder $q) => $view->constrain($q));

                // Path 2: a relationship with the project, for people who can view projects at all.
                if ($view->capable) {
                    $outer->orWhere(function (Builder $q) use ($view, $involved, $participates): void {
                        $q->where(function (Builder $related) use ($involved, $participates): void {
                            $involved($related);
                            $related->orWhereExists($participates);
                        });

                        $this->applyExclusions($q, $view);
                    });
                }
            });
        }

        // Restricted projects are only for the people involved, participating, or given a share.
        $query->where(function (Builder $q) use ($involved, $participates, $shared): void {
            $q->where('projects.visibility', '!=', Project::VISIBILITY_RESTRICTED);
            $involved($q);
            $q->orWhereExists($participates);

            if ($shared !== []) {
                $q->orWhereIn('projects.id', $shared);
            }
        });
    }

    /** @param  Builder<Project>  $query */
    private function applyExclusions(Builder $query, Reach $view): void
    {
        if ($view->excludedUnitIds !== []) {
            $query->where(fn (Builder $q) => $q->whereNull('projects.organizational_unit_id')->orWhereNotIn('projects.organizational_unit_id', $view->excludedUnitIds));
        }

        foreach ($view->excludedScopeIds as $type => $ids) {
            if (in_array($type, ['project', 'project_manager'], true) && $ids !== []) {
                $query->whereNotIn('projects.id', $ids);
            }
        }
    }
}
