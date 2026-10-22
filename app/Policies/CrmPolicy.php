<?php

namespace App\Policies;

use App\Authorization\CrmAccess;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;

/** Permission-based. Subclasses only name their permission module. */
abstract class CrmPolicy
{
    public function __construct(protected readonly CrmAccess $access) {}

    /** e.g. 'crm_leads' */
    abstract protected function module(): string;

    public function viewAny(User $user): bool
    {
        return $this->access->canList($user, $this->module().'.view');
    }

    public function view(User $user, Model $model): bool
    {
        return $this->access->allows($user, $this->module().'.view', $model);
    }

    public function create(User $user): bool
    {
        return $user->can($this->module().'.create');
    }

    public function update(User $user, Model $model): bool
    {
        return $this->access->allows($user, $this->module().'.update', $model);
    }

    public function delete(User $user, Model $model): bool
    {
        return $this->access->allows($user, $this->module().'.delete', $model);
    }

    public function assign(User $user, Model $model): bool
    {
        return $this->access->allows($user, $this->module().'.assign', $model);
    }
}
