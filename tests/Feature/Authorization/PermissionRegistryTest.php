<?php

namespace Tests\Feature\Authorization;

use App\Authorization\DataScope;
use App\Authorization\PermissionRegistry;
use App\Authorization\PermissionSynchronizer;
use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use Database\Seeders\RoleCatalogSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use InvalidArgumentException;
use Tests\Concerns\InteractsWithAccessControl;
use Tests\TestCase;

class PermissionRegistryTest extends TestCase
{
    use InteractsWithAccessControl, RefreshDatabase;

    public function test_core_modules_are_registered(): void
    {
        $registry = app(PermissionRegistry::class);

        foreach ([
            'accounts.create',
            'roles.assign',
            'employees.view_sensitive',
            'organizational_units.update',
            'own_organizational_units.view',
            'own_organizational_units.create',
            'own_organizational_units.update',
            'own_employees.view',
            'own_roles.view',
            'own_roles.create',
            'own_roles.assign',
            'system_settings.update',
            'notifications.manage', 'executive_digest.receive',
        ] as $name) {
            $this->assertTrue($registry->has($name), "{$name} should be registered");
        }

        $critical = $registry->criticalNames();
        sort($critical);

        $this->assertSame([
            'access_grants.manage',
            'audit_alerts.manage',
            'payroll.approve',
            'payroll.finalize',
            'payroll.manage_components',
            'payroll.manage_pension',
            'payroll.manage_salaries',
            'payroll.manage_tax',
            'payroll.save',
            'payroll.submit',
            'roles.assign',
            'roles.manage_permissions',
            'workflow.manage',
        ], $critical);
    }

    public function test_department_head_role_uses_scoped_organizational_unit_view(): void
    {
        $this->seed(RoleCatalogSeeder::class);
        $role = Role::query()->where('name', 'Department Head')->firstOrFail();

        $this->assertTrue($role->permissions()->where('name', 'own_organizational_units.view')->exists());
        $this->assertTrue($role->permissions()->where('name', 'own_employees.view')->exists());
        $this->assertFalse($role->permissions()->where('name', 'organizational_units.view')->exists());
        $this->assertFalse($role->permissions()->where('name', 'employees.view')->exists());
    }

    public function test_a_new_module_can_register_permissions_without_changing_the_authorization_system(): void
    {
        app(PermissionRegistry::class)->module('projects', [
            'view',
            'create' => 'Create projects',
            'approve' => ['description' => 'Approve projects'],
        ]);

        $this->syncPermissions();

        $this->assertDatabaseHas('permissions', ['name' => 'projects.approve', 'module' => 'projects', 'action' => 'approve']);

        // ...and it is immediately usable through roles and the Gate.
        $user = $this->userWithPermissions(['projects.view']);

        $this->assertTrue($user->can('projects.view'));
        $this->assertFalse($user->can('projects.approve'));
    }

    public function test_invalid_names_are_rejected(): void
    {
        $this->expectException(InvalidArgumentException::class);

        app(PermissionRegistry::class)->module('Bad Module', ['view']);
    }

    public function test_sync_is_idempotent_and_never_deletes(): void
    {
        $synchronizer = app(PermissionSynchronizer::class);
        $synchronizer->sync();

        $second = $synchronizer->sync();
        $this->assertSame(0, $second['created']);
        $this->assertSame(0, $second['updated']);

        Permission::create(['name' => 'legacy.thing', 'guard_name' => 'web']);

        $third = $synchronizer->sync();

        $this->assertContains('legacy.thing', $third['unregistered']);
        $this->assertDatabaseHas('permissions', ['name' => 'legacy.thing']);
        $this->assertSame(0, $third['detached']);
    }

    public function test_sync_detaches_unregistered_permissions_from_roles_and_grants_new_ones_to_the_administrator(): void
    {
        $this->syncPermissions();

        $admin = $this->makeRole(
            (string) config('authorization.initial_administrator_role'),
            ['employees.view'],
        );

        $orphan = Permission::create(['name' => 'crm_audit.view', 'guard_name' => 'web', 'module' => 'crm_audit', 'action' => 'view']);
        $admin->permissions()->attach($orphan->id);
        $this->assertTrue($admin->permissions()->where('name', 'crm_audit.view')->exists());

        app(PermissionRegistry::class)->module('brand_new_mod', ['view']);
        $result = app(PermissionSynchronizer::class)->sync();

        $this->assertSame(1, $result['created']);
        $this->assertGreaterThan(0, $result['detached']);
        $this->assertSame(1, $result['granted_to_administrator']);
        $this->assertFalse($admin->fresh()->permissions()->where('name', 'crm_audit.view')->exists());
        $this->assertTrue($admin->fresh()->permissions()->where('name', 'brand_new_mod.view')->exists());
        $this->assertDatabaseHas('permissions', ['name' => 'crm_audit.view']);
    }

    public function test_permission_sync_grants_executive_digest_access_to_the_initial_administrator_role(): void
    {
        $administrator = Role::query()->create([
            'name' => (string) config('authorization.initial_administrator_role'),
            'guard_name' => 'web',
            'data_scope' => DataScope::All,
            'is_active' => true,
        ]);

        app(PermissionSynchronizer::class)->sync();

        $this->assertTrue($administrator->fresh()->permissions()->where('name', 'executive_digest.receive')->exists());
    }

    public function test_sync_updates_changed_metadata(): void
    {
        $registry = app(PermissionRegistry::class);

        $registry->module('reports', ['export' => ['description' => 'Version one']]);
        $this->syncPermissions();

        $registry->module('reports', ['export' => ['description' => 'Version two', 'sensitive' => true]]);
        $result = app(PermissionSynchronizer::class)->sync();

        $this->assertSame(1, $result['updated']);
        $this->assertDatabaseHas('permissions', ['name' => 'reports.export', 'description' => 'Version two', 'is_sensitive' => true]);
    }

    public function test_direct_spatie_permission_methods_are_blocked_to_keep_one_authorization_path(): void
    {
        $this->syncPermissions();
        $user = User::factory()->create();

        $this->expectException(\LogicException::class);

        $user->givePermissionTo('employees.view');
    }
}
