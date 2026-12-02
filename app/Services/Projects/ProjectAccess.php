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

        if (! $this->resolver->reach($user, $permission)->covers($project)) {
            return false;
        }

        if (in_array($permission, ['projects.update', 'projects.manage_members', 'projects.change_status', 'projects.archive', 'projects.escalate_tasks'], true)) {
            if ($this->hasOwnershipOverride($user, $permission, $project)) {
                return true;
            }

            return (int) $project->owner_user_id === (int) $user->getKey()
                || (int) $project->lead_user_id === (int) $user->getKey();
        }

        return true;
    }

    /**
     * Users with overarching permissions that ride over ownership (e.g. Administrators,
     * operations executives, or users with unrestricted data scope).
     */
    public function hasOwnershipOverride(User $user, string $permission, Project $project): bool
    {
        if ($this->resolver->reach($user, $permission)->unrestricted) {
            return true;
        }

        if ($user->can('projects.manage_settings')) {
            return true;
        }

        return false;
    }

    public function canView(User $user, Project $project): bool
    {
        if ($user->can('projects.view_all')) {
            $reach = $this->resolver->reach($user, 'projects.view_all');

            return ! ($reach->isDenied() || $this->isExcluded($reach, $project));
        }

        $reach = $this->resolver->reach($user, 'projects.view');

        if ($reach->isDenied() || $this->isExcluded($reach, $project)) {
            return false;
        }

        $involved = $reach->capable && $this->isInvolved($user, $project);
        $shared = in_array((int) $project->getKey(), $reach->sharedKeys[$project->getMorphClass()] ?? [], true);

        if ($project->visibility === Project::VISIBILITY_RESTRICTED) {
            return $involved || $shared;
        }

        if ($reach->unrestricted) {
            return true;
        }

        return $involved || $shared;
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
        $reach = $user->can('projects.view_all')
            ? $this->resolver->reach($user, 'projects.view_all')
            : $this->resolver->reach($user, 'projects.view');

        $this->constrainVisible($query, $user, $reach);

        if ($permission !== 'projects.view' && $permission !== 'projects.view_all') {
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
     * Users with projects.view_all can view any project (subject to exclusions).
     * All other users must be an assigned participant (owner, lead, or member) or have an explicit share.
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
        $shared = $view->sharedKeys[(new Project)->getMorphClass()] ?? [];

        $involved = fn (Builder $q) => $q
            ->orWhere('projects.owner_user_id', $userId)
            ->orWhere('projects.lead_user_id', $userId)
            ->orWhereExists(fn (QueryBuilder $member) => $member->from('project_members')
                ->whereColumn('project_members.project_id', 'projects.id')
                ->where('project_members.user_id', $userId));

        if ($user->can('projects.view_all')) {
            $view->constrain($query);
            $this->applyExclusions($query, $view);

            return;
        }

        if (! $view->capable) {
            $query->whereRaw('1 = 0');

            return;
        }

        if ($view->unrestricted) {
            $query->where(function (Builder $q) use ($involved, $shared): void {
                $q->where('projects.visibility', '!=', Project::VISIBILITY_RESTRICTED);
                $involved($q);
                if ($shared !== []) {
                    $q->orWhereIn('projects.id', $shared);
                }
            });
            $this->applyExclusions($query, $view);

            return;
        }

        $query->where(function (Builder $q) use ($involved, $shared): void {
            $involved($q);

            if ($shared !== []) {
                $q->orWhereIn('projects.id', $shared);
            }
        });

        $this->applyExclusions($query, $view);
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
