<?php

namespace App\Authorization;

use App\Models\User;


interface ScopeResolver
{
    /** Scope type name, e.g. "project". Used in AccessControlled::accessScopes(). */
    public function type(): string;

    /**
     * Ids of the scopes the user belongs to (e.g. projects they are a member of).
     *
     * @return list<int>
     */
    public function userScopeIds(User $user): array;

    /**
     * Permissions every member of a scope implicitly holds for records inside it.
     *
     * @return list<string>
     */
    public function impliedPermissions(): array;
}
