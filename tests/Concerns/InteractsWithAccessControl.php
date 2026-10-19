<?php

namespace Tests\Concerns;

use App\Authorization\AccessResolver;
use App\Authorization\DataScope;
use App\Authorization\PermissionRegistry;
use App\Authorization\PermissionSynchronizer;
use App\Exceptions\LastAdministratorException;
use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use Closure;

trait InteractsWithAccessControl
{
    protected function syncPermissions(): void
    {
        app(PermissionSynchronizer::class)->sync();
    }

    protected function flushAccess(): void
    {
        app(AccessResolver::class)->flush();
    }

    /**
     * @param  list<string>  $permissions
     */
    protected function makeRole(string $name, array $permissions = [], DataScope $scope = DataScope::All, bool $active = true): Role
    {
        $this->syncPermissions();

        $role = Role::create([
            'name' => $name,
            'guard_name' => 'web',
            'data_scope' => $scope,
            'is_active' => $active,
        ]);

        $role->syncPermissions(...Permission::query()->whereIn('name', $permissions)->get()->all());
        $this->flushAccess();

        return $role;
    }

    /**
     * A user holding ONE role that has exactly these permissions.
     *
     * @param  list<string>  $permissions
     */
    protected function userWithPermissions(array $permissions, DataScope $scope = DataScope::All): User
    {
        $user = User::factory()->create();
        $user->assignRole($this->makeRole('Role '.uniqid(), $permissions, $scope));
        $this->flushAccess();

        return $user;
    }

    /**
     * An active user holding every critical (access-management) permission.
     */
    protected function administrator(): User
    {
        $critical = app(PermissionRegistry::class)->criticalNames();

        return $this->userWithPermissions([...$critical, 'accounts.view', 'accounts.create', 'accounts.deactivate']);
    }

    protected function assertBlockedAsLastAdministrator(Closure $change): void
    {
        try {
            $change();
        } catch (LastAdministratorException) {
            $this->addToAssertionCount(1);

            return;
        }

        $this->fail('Expected the change to be blocked by the last-administrator guard.');
    }
}
