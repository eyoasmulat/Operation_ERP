<?php

namespace Tests\Feature\Authorization;

use App\Authorization\LastAdministratorGuard;
use App\Authorization\PermissionRegistry;
use App\Models\Role;
use App\Models\User;
use App\Models\UserPermissionGrant;
use App\Services\Access\AccessGrantService;
use App\Services\Access\RoleService;
use App\Services\Accounts\AccountService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\InteractsWithAccessControl;
use Tests\TestCase;

class LastAdministratorTest extends TestCase
{
    use InteractsWithAccessControl, RefreshDatabase;

    private RoleService $roles;

    private AccessGrantService $grants;

    protected function setUp(): void
    {
        parent::setUp();

        $this->syncPermissions();
        $this->roles = app(RoleService::class);
        $this->grants = app(AccessGrantService::class);
    }

    private function administrators(): int
    {
        return app(LastAdministratorGuard::class)->administratorCount();
    }

    public function test_removing_a_critical_permission_from_the_only_administrators_role_is_blocked(): void
    {
        $admin = $this->administrator();
        $role = $admin->roles()->first();
        $keep = array_values(array_diff($role->permissions()->pluck('name')->all(), ['roles.assign']));

        $this->assertBlockedAsLastAdministrator(fn () => $this->roles->syncPermissions($role, $keep));

        $this->assertContains('roles.assign', $role->fresh()->permissions()->pluck('name')->all());
        $this->assertSame(1, $this->administrators());
    }

    public function test_deactivating_the_only_administrators_role_is_blocked(): void
    {
        $role = $this->administrator()->roles()->first();

        $this->assertBlockedAsLastAdministrator(fn () => $this->roles->deactivate($role));

        $this->assertTrue($role->fresh()->is_active);
    }

    public function test_removing_the_role_from_the_only_administrator_is_blocked(): void
    {
        $admin = $this->administrator();
        $role = $admin->roles()->first();

        $this->assertBlockedAsLastAdministrator(fn () => $this->roles->removeRole($admin, $role));
        $this->assertBlockedAsLastAdministrator(fn () => $this->roles->assignRoles($admin, []));

        $this->assertTrue($admin->fresh()->hasRole($role));
    }

    public function test_deactivating_the_only_administrator_account_is_blocked(): void
    {
        $admin = $this->administrator();

        $this->assertBlockedAsLastAdministrator(fn () => app(AccountService::class)->deactivate($admin));

        $this->assertNull($admin->fresh()->deactivated_at);
    }

    public function test_denying_a_critical_permission_to_the_only_administrator_is_blocked(): void
    {
        $admin = $this->administrator();

        $this->assertBlockedAsLastAdministrator(fn () => $this->grants->deny($admin, 'roles.assign', 'oops'));

        $this->assertSame(0, UserPermissionGrant::query()->count());
    }

    public function test_an_administrator_made_of_direct_grants_is_protected_too(): void
    {
        $user = User::factory()->create();
        $grants = [];

        foreach (app(PermissionRegistry::class)->criticalNames() as $permission) {
            $grants[] = $this->grants->grant($user, $permission, 'bootstrap');
        }

        $this->assertSame(1, $this->administrators());
        $this->assertBlockedAsLastAdministrator(fn () => $this->grants->revoke($grants[0]));
    }

    public function test_changes_are_allowed_while_another_administrator_remains(): void
    {
        $first = $this->administrator();
        $second = $this->administrator();

        $this->roles->deactivate($first->roles()->first());
        $this->assertSame(1, $this->administrators());

        $this->assertBlockedAsLastAdministrator(fn () => $this->roles->deactivate($second->roles()->first()));
    }

    public function test_changes_that_do_not_touch_administrators_are_never_blocked(): void
    {
        $this->administrator();
        $role = $this->roles->create(['name' => 'Ordinary', 'permissions' => ['employees.view']]);

        $this->roles->grantPermission($role, 'employees.export');
        $this->roles->deactivate($role);

        $this->assertSame(1, $this->administrators());
    }

    public function test_first_time_setup_is_not_blocked_when_no_administrator_exists_yet(): void
    {
        $this->assertSame(0, $this->administrators());

        $role = $this->roles->create(['name' => 'Starter', 'permissions' => ['employees.view']]);
        $this->roles->assignRole(User::factory()->create(), $role);
        $this->roles->deactivate($role);

        $this->assertSame(0, Role::query()->where('is_active', true)->count());
    }
}
