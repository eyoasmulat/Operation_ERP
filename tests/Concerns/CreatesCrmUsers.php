<?php

namespace Tests\Concerns;

use App\Authorization\DataScope;
use App\Models\Permission;
use App\Models\User;

trait CreatesCrmUsers
{
    use InteractsWithAccessControl;

    /** A user whose role holds every registered crm_* permission. */
    protected function crmUser(DataScope $scope = DataScope::All): User
    {
        $this->syncPermissions();

        $names = Permission::query()->pluck('name')
            ->filter(fn (string $name) => str_starts_with($name, 'crm_'))
            ->values()
            ->all();

        return $this->userWithPermissions($names, $scope);
    }
}
