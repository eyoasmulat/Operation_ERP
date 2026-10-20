<?php

namespace Tests\Feature\Authorization;

use App\Authorization\DataScope;
use App\Events\AccessChanged;
use App\Models\Role;
use App\Models\User;
use App\Services\Access\RoleService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use InvalidArgumentException;
use Tests\Concerns\InteractsWithAccessControl;
use Tests\TestCase;

class RoleManagementTest extends TestCase
{
    use InteractsWithAccessControl, RefreshDatabase;

    private RoleService $roles;

    protected function setUp(): void
    {
        parent::setUp();

        $this->syncPermissions();
        $this->roles = app(RoleService::class);
    }

    public function test_a_role_can_be_created_with_permissions_and_a_data_scope(): void
    {
        $role = $this->roles->create([
            'name' => 'HR Officer',
            'description' => 'Example configuration, not a fixed role',
            'data_scope' => DataScope::Unit,
            'permissions' => ['employees.view', 'employees.update'],
        ]);

        $this->assertSame(DataScope::Unit, $role->fresh()->data_scope);
        $this->assertEqualsCanonicalizing(['employees.view', 'employees.update'], $role->permissions()->pluck('name')->all());
    }

    public function test_unknown_permissions_are_rejected_and_nothing_is_left_behind(): void
    {
        try {
            $this->roles->create(['name' => 'Broken', 'permissions' => ['employees.view', 'made.up']]);
            $this->fail('Expected an InvalidArgumentException.');
        } catch (InvalidArgumentException) {
            $this->assertSame(0, Role::query()->count());
        }
    }

    public function test_a_role_can_be_edited_duplicated_and_deactivated(): void
    {
        $role = $this->roles->create(['name' => 'Team Lead', 'permissions' => ['employees.view'], 'data_scope' => DataScope::UnitTree]);

        $this->roles->update($role, ['name' => 'Team Leader', 'description' => 'renamed', 'data_scope' => DataScope::Unit]);
        $this->assertDatabaseHas('roles', ['id' => $role->id, 'name' => 'Team Leader', 'description' => 'renamed', 'data_scope' => 'unit']);

        $copy = $this->roles->duplicate($role->fresh(), 'Team Leader (copy)');
        $this->assertSame(DataScope::Unit, $copy->data_scope);
        $this->assertSame(['employees.view'], $copy->permissions()->pluck('name')->all());
        $this->assertNotSame($role->id, $copy->id);

        $this->roles->deactivate($role);
        $this->assertFalse($role->fresh()->is_active);
    }

    public function test_permissions_can_be_granted_and_revoked_on_a_role_and_take_effect_immediately(): void
    {
        $role = $this->roles->create(['name' => 'Exporter', 'permissions' => ['employees.view']]);
        $user = User::factory()->create();
        $this->roles->assignRole($user, $role);

        $this->assertTrue($user->can('employees.view'));
        $this->assertFalse($user->can('employees.export'));

        $this->roles->grantPermission($role, 'employees.export');
        $this->assertTrue($user->can('employees.export'));

        $this->roles->revokePermission($role, 'employees.view');
        $this->assertFalse($user->can('employees.view'));
        $this->assertTrue($user->can('employees.export'));
    }

    public function test_a_user_can_hold_several_roles_and_lose_them_one_by_one(): void
    {
        $a = $this->roles->create(['name' => 'A', 'permissions' => ['employees.view']]);
        $b = $this->roles->create(['name' => 'B', 'permissions' => ['employees.export']]);
        $user = User::factory()->create();

        $this->roles->assignRoles($user, [$a, $b]);
        $this->assertTrue($user->can('employees.view') && $user->can('employees.export'));

        $this->roles->removeRole($user, $a);
        $this->assertFalse($user->can('employees.view'));
        $this->assertTrue($user->can('employees.export'));
    }

    public function test_deactivating_a_role_removes_its_access_and_reactivating_restores_it(): void
    {
        $role = $this->roles->create(['name' => 'Switchable', 'permissions' => ['employees.view']]);
        $user = User::factory()->create();
        $this->roles->assignRole($user, $role);

        $this->roles->deactivate($role);
        $this->assertFalse($user->can('employees.view'));

        $this->roles->activate($role);
        $this->assertTrue($user->can('employees.view'));
    }

    public function test_a_deactivated_role_cannot_be_assigned(): void
    {
        $role = $this->roles->create(['name' => 'Retired', 'is_active' => false]);

        $this->expectException(InvalidArgumentException::class);

        $this->roles->assignRole(User::factory()->create(), $role);
    }

    public function test_changes_are_announced_for_the_future_audit_service(): void
    {
        Event::fake([AccessChanged::class]);
        $actor = User::factory()->create();

        $role = $this->roles->create(['name' => 'Audited', 'permissions' => ['employees.view']], $actor);
        $this->roles->grantPermission($role, 'employees.export', $actor);

        Event::assertDispatched(AccessChanged::class, fn (AccessChanged $e) => $e->action === 'role.created' && $e->actorId === $actor->id);
        Event::assertDispatched(AccessChanged::class, fn (AccessChanged $e) => $e->action === 'role.permissions_changed' && $e->details['added'] === ['employees.export']);
    }
}
