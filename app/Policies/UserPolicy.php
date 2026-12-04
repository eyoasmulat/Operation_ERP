<?php

namespace App\Policies;

use App\Authorization\UnitLeadScope;
use App\Models\User;

class UserPolicy
{
    public function __construct(private readonly UnitLeadScope $leadScope) {}

    public function viewAny(User $actor): bool
    {
        return $actor->can('accounts.view');
    }

    public function create(User $actor): bool
    {
        return $actor->can('accounts.create');
    }

    public function deactivate(User $actor, User $target): bool
    {
        // Nobody deactivates themselves: it is the easiest way to lock yourself out.
        return $actor->can('accounts.deactivate') && ! $actor->is($target);
    }

    public function reactivate(User $actor, User $target): bool
    {
        return $actor->can('accounts.deactivate');
    }

    public function resendInvitation(User $actor, User $target): bool
    {
        return $actor->can('accounts.create');
    }

    /** May open the "user access" screens at all (list of users with their roles). */
    public function viewAccessAny(User $actor): bool
    {
        return ! $this->leadScope->hasLeadScope($actor)
            && ($actor->can('roles.assign') || $actor->can('access_grants.view') || $actor->can('access_grants.manage'));
    }

    public function viewAccess(User $actor, User $target): bool
    {
        return $this->viewAccessAny($actor);
    }

    public function assignRoles(User $actor, User $target): bool
    {
        return ! $this->leadScope->hasLeadScope($actor) && $actor->can('roles.assign');
    }

    public function manageGrants(User $actor, User $target): bool
    {
        return ! $this->leadScope->hasLeadScope($actor) && $actor->can('access_grants.manage');
    }
}
