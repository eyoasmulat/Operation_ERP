<?php

namespace App\Authorization;

use App\Models\User;
use Illuminate\Database\Eloquent\Builder;


trait ScopedByAccess
{
    public function scopeAccessibleBy(Builder $query, User $user, string $permission): Builder
    {
        return app(AccessResolver::class)->constrain($query, $user, $permission);
    }
}
