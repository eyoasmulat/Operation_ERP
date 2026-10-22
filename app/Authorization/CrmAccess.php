<?php

namespace App\Authorization;

use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/** CRM equivalent of TicketAccess / TaskAccess: one place that asks the AccessResolver. */
final class CrmAccess
{
    public function __construct(private readonly AccessResolver $resolver) {}

    /** May the user open the list? Includes the implicit "assigned to me" right. */
    public function canList(User $user, string $permission): bool
    {
        return $this->resolver->capable($user, $permission, includeImplied: true);
    }

    public function allows(User $user, string $permission, Model $record): bool
    {
        $module = strstr($permission, '.', true);

        // Changing something requires being able to see it first.
        if ($permission !== "{$module}.view" && ! $this->allows($user, "{$module}.view", $record)) {
            return false;
        }

        return $this->resolver->reach($user, $permission)->covers($record);
    }

    /**
     * @template TModel of Model
     *
     * @param  Builder<TModel>  $query
     * @return Builder<TModel>
     */
    public function constrain(Builder $query, User $user, string $permission): Builder
    {
        return $this->resolver->constrain($query, $user, $permission);
    }
}
