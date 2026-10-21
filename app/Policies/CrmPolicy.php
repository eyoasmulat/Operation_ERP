<?php

namespace App\Policies;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;

/**
 * Host authorization is authentication-only until a role catalog exists.
 * Policies still gate every CRM write so guests never succeed.
 */
abstract class CrmPolicy
{
    public function viewAny(User $user): bool
    {
        return true;
    }

    public function view(User $user, Model $model): bool
    {
        return true;
    }

    public function create(User $user): bool
    {
        return true;
    }

    public function update(User $user, Model $model): bool
    {
        return true;
    }

    public function delete(User $user, Model $model): bool
    {
        return true;
    }

    public function assign(User $user, Model $model): bool
    {
        return true;
    }

    public function convert(User $user, Model $model): bool
    {
        return true;
    }

    public function changeStage(User $user, Model $model): bool
    {
        return true;
    }
}
