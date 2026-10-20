<?php

namespace App\Policies;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;

/**
 * Default-deny rule for CRM records: a record can be seen and changed only by
 * its owner. Any signed-in user can list their own records and create new ones.
 *
 * TODO(Dev A): when role/permission checks land, widen view() and update() in
 * this one place, e.g. `|| $user->can('crm.manage-all')`, instead of touching
 * every controller.
 */
abstract class OwnedRecordPolicy
{
    public function viewAny(User $user): bool
    {
        return true;
    }

    public function create(User $user): bool
    {
        return true;
    }

    public function view(User $user, Model $record): bool
    {
        return $this->owns($user, $record);
    }

    public function update(User $user, Model $record): bool
    {
        return $this->owns($user, $record);
    }

    protected function owns(User $user, Model $record): bool
    {
        return (int) $record->getAttribute('owner_id') === (int) $user->getKey();
    }
}
