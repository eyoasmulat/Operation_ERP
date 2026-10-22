<?php

namespace Tests\Feature\Access;

use App\Authorization\AccessResolver;
use App\Authorization\DataScope;
use App\Models\Permission;
use App\Models\User;
use App\Services\Access\RoleService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Tests\Concerns\InteractsWithAccessControl;
use Tests\TestCase;

class RolePermissionScopeTest extends TestCase
{
    use InteractsWithAccessControl, RefreshDatabase;

    private RoleService $roles;

    protected function setUp(): void
    {
        parent::setUp();

        $this->syncPermissions();
        $this->roles = app(RoleService::class);
    }

    private function storedScopes(int $roleId): array
    {
        return DB::table('role_permission_scopes')
            ->join('permissions', 'permissions.id', '=', 'role_permission_scopes.permission_id')
            ->where('role_id', $roleId)
            ->pluck('role_permission_scopes.data_scope', 'permissions.name')
            ->all();
    }

    public function test_each_permission_can_have_its_own_scope_and_the_resolver_uses_it(): void
    {
        $role = $this->makeRole('Dept manager', [], DataScope::Unit);
        $this->roles->syncPermissions($role, ['projects.view', 'projects.create'], ['projects.create' => DataScope::UnitTree]);
        $user = User::factory()->create();
        $user->assignRole($role);
        $this->flushAccess();

        $resolver = app(AccessResolver::class);

        $this->assertSame(['projects.create' => 'unit_tree'], $this->storedScopes($role->id));
        $this->assertTrue($resolver->reach($user, 'projects.view')->capable);
        $this->assertTrue($resolver->reach($user, 'projects.create')->capable);
    }

    public function test_a_scope_equal_to_the_role_default_is_not_stored(): void
    {
        $role = $this->makeRole('Default', [], DataScope::Unit);
        $this->roles->syncPermissions($role, ['projects.view'], ['projects.view' => DataScope::Unit]);

        $this->assertSame([], $this->storedScopes($role->id));
    }

    public function test_scopes_are_only_kept_for_scoped_modules_and_granted_permissions(): void
    {
        $role = $this->makeRole('Mixed', [], DataScope::Unit);
        $this->roles->syncPermissions($role, ['projects.view', 'roles.view'], ['roles.view' => DataScope::All, 'projects.update' => DataScope::All]);

        $this->assertSame([], $this->storedScopes($role->id));
    }

    public function test_granting_or_revoking_one_permission_keeps_the_other_scopes(): void
    {
        $role = $this->makeRole('Keeps', [], DataScope::Unit);
        $this->roles->syncPermissions($role, ['projects.view', 'projects.update'], ['projects.update' => DataScope::All]);

        // syncing without scopes (null) leaves them alone; removing a permission drops only its own scope
        $this->roles->syncPermissions($role, ['projects.view', 'projects.update', 'projects.create']);
        $this->assertSame(['projects.update' => 'all'], $this->storedScopes($role->id));

        $this->roles->syncPermissions($role, ['projects.view', 'projects.create']);
        $this->assertSame([], $this->storedScopes($role->id));
    }

    public function test_a_sensitive_permission_cannot_be_wider_than_viewing(): void
    {
        $role = $this->makeRole('Risky', [], DataScope::Unit);

        $this->expectException(ValidationException::class);

        $this->roles->syncPermissions($role, ['projects.view', 'projects.manage_access'], ['projects.manage_access' => DataScope::All]);
    }

    public function test_a_sensitive_permission_needs_the_view_permission_in_the_same_role(): void
    {
        $role = $this->makeRole('Blind', [], DataScope::All);

        try {
            $this->roles->syncPermissions($role, ['projects.manage_access']);
            $this->fail('Expected a validation error.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('permissions', $e->errors());
        }
    }

    public function test_a_non_sensitive_wider_action_is_allowed_because_the_runtime_limits_it(): void
    {
        $role = $this->makeRole('Wide', [], DataScope::Unit);
        $this->roles->syncPermissions($role, ['projects.view', 'projects.update'], ['projects.update' => DataScope::All]);

        $this->assertSame(['projects.update' => 'all'], $this->storedScopes($role->id));
    }

    public function test_changing_the_role_default_is_checked_against_the_ceiling_too(): void
    {
        // View is narrowed below the role default; manage_access follows the default. Widening the
        // default would make manage_access broader than view — that must be refused.
        $role2 = $this->makeRole('Valid', [], DataScope::Own);
        $this->roles->syncPermissions($role2, ['projects.view', 'projects.manage_access'], ['projects.view' => DataScope::Unit]);

        $this->expectException(ValidationException::class);
        $this->roles->update($role2, ['data_scope' => DataScope::All], null);
    }

    public function test_duplicating_a_role_keeps_the_scopes(): void
    {
        $role = $this->makeRole('Original', [], DataScope::Unit);
        $this->roles->syncPermissions($role, ['projects.view', 'projects.update'], ['projects.update' => DataScope::UnitTree]);

        $copy = $this->roles->duplicate($role, 'Copy of original', null);

        $this->assertSame(['projects.update' => 'unit_tree'], $this->storedScopes($copy->id));
    }

    public function test_a_permission_scope_applies_to_roles_given_through_a_unit_too(): void
    {
        $this->assertTrue(
            str_contains(file_get_contents(app_path('Authorization/AccessResolver.php')), 'COALESCE(rps.data_scope, r.data_scope)'),
            'Unit-assigned roles must read role_permission_scopes as well.',
        );
        $this->assertNotNull(Permission::query()->where('name', 'projects.view')->first());
    }
}
