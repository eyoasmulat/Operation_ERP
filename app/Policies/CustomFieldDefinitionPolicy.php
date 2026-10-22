<?php

namespace App\Policies;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;

class CustomFieldDefinitionPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->can('crm_settings.view');
    }

    public function view(User $user, Model $model): bool
    {
        return $user->can('crm_settings.view');
    }

    public function create(User $user): bool
    {
        return $user->can('crm_settings.manage');
    }

    public function update(User $user, Model $model): bool
    {
        return $user->can('crm_settings.manage');
    }

    public function delete(User $user, Model $model): bool
    {
        return $user->can('crm_settings.manage');
    }
}
