<?php

namespace Tests\Feature\Access;

use App\Authorization\DataScope;
use App\Authorization\PermissionRegistry;
use App\Models\EmployeeProfile;
use App\Models\OrganizationalUnit;
use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Concerns\InteractsWithAccessControl;
use Tests\TestCase;

class RoleAdminTest extends TestCase
{
    use InteractsWithAccessControl, RefreshDatabase;

    public function test_the_roles_list_requires_permission(): void
    {
        $this->get('/access/roles')->assertRedirect(route('login'));
        $this->actingAs(User::factory()->create())->get('/access/roles')->assertForbidden();

        $this->makeRole('Visible', ['employees.view'], DataScope::Unit);

        $this->actingAs($this->userWithPermissions(['roles.view']))
            ->get('/access/roles')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('access/roles/index')
                ->where('can.create', false)
            );
    }

    public function test_unit_leads_only_see_roles_owned_by_their_hierarchy(): void
    {
        $lead = $this->userWithPermissions(['own_roles.view']);
        $leadProfile = EmployeeProfile::factory()->create(['user_id' => $lead->id]);
        $owner = OrganizationalUnit::factory()->create(['lead_employee_profile_id' => $leadProfile->id]);
        $child = OrganizationalUnit::factory()->create(['parent_id' => $owner->id]);
        $outside = OrganizationalUnit::factory()->create();
        $visibleRole = $this->makeRole('Visible Unit Role', ['projects.view']);
        $visibleRole->forceFill(['organizational_unit_id' => $child->id])->save();
        $hiddenRole = $this->makeRole('Outside Unit Role', ['projects.view']);
        $hiddenRole->forceFill(['organizational_unit_id' => $outside->id])->save();

        $response = $this->actingAs($lead)
            ->getJson('/access/roles/data?draw=1&start=0&length=20')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.owner_unit_label', $child->name);

        $this->assertStringContainsString('Visible Unit Role', $response->json('data.0.name'));
    }

    public function test_unit_lead_role_export_only_includes_roles_owned_by_their_hierarchy(): void
    {
        $lead = $this->userWithPermissions(['own_roles.view']);
        $leadProfile = EmployeeProfile::factory()->create(['user_id' => $lead->id]);
        $owner = OrganizationalUnit::factory()->create(['lead_employee_profile_id' => $leadProfile->id]);
        $child = OrganizationalUnit::factory()->create(['parent_id' => $owner->id]);
        $outside = OrganizationalUnit::factory()->create();

        $visibleRole = $this->makeRole('Visible Export Role', ['projects.view']);
        $visibleRole->forceFill(['organizational_unit_id' => $child->id])->save();
        $hiddenRole = $this->makeRole('Hidden Export Role', ['projects.view']);
        $hiddenRole->forceFill(['organizational_unit_id' => $outside->id])->save();
        $this->makeRole('Global Export Role', ['projects.view']);

        $content = $this->actingAs($lead)
            ->get(route('access.roles.export', ['format' => 'csv']))
            ->assertOk()
            ->streamedContent();

        $this->assertStringContainsString('Visible Export Role', $content);
        $this->assertStringNotContainsString('Hidden Export Role', $content);
        $this->assertStringNotContainsString('Global Export Role', $content);
    }

    public function test_unit_leads_create_roles_owned_by_a_unit_in_their_hierarchy(): void
    {
        $lead = $this->userWithPermissions(['own_roles.view', 'own_roles.create']);
        $leadProfile = EmployeeProfile::factory()->create(['user_id' => $lead->id]);
        $owner = OrganizationalUnit::factory()->create(['lead_employee_profile_id' => $leadProfile->id]);
        $child = OrganizationalUnit::factory()->create(['parent_id' => $owner->id]);
        $outside = OrganizationalUnit::factory()->create();

        $this->actingAs($lead)
            ->get('/access/roles/create')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('role_scope_required', true)
                ->where('owner_units', fn ($units) => collect($units)->pluck('id')->contains($child->id))
            );

        $this->actingAs($lead)->post('/access/roles', [
            'name' => 'Child Team Role',
            'data_scope' => 'unit',
            'organizational_unit_id' => $child->id,
        ])->assertRedirect();

        $this->assertDatabaseHas('roles', [
            'name' => 'Child Team Role',
            'organizational_unit_id' => $child->id,
        ]);

        $this->actingAs($lead)->post('/access/roles', [
            'name' => 'Outside Team Role',
            'data_scope' => 'unit',
            'organizational_unit_id' => $outside->id,
        ])->assertSessionHasErrors('organizational_unit_id');

        $this->assertDatabaseMissing('roles', ['name' => 'Outside Team Role']);
    }

    public function test_own_role_permissions_allow_scoped_role_creation_and_assignment_without_global_role_access(): void
    {
        $home = OrganizationalUnit::factory()->create();
        $child = OrganizationalUnit::factory()->create(['parent_id' => $home->id]);
        $lead = $this->userWithPermissions([
            'own_organizational_units.view',
            'own_organizational_units.create',
            'own_organizational_units.update',
            'own_employees.view',
            'own_roles.view',
            'own_roles.create',
            'own_roles.assign',
        ], DataScope::UnitTree);
        $profile = EmployeeProfile::factory()->create([
            'user_id' => $lead->id,
            'organizational_unit_id' => $home->id,
        ]);
        $home->update(['lead_employee_profile_id' => $profile->id]);

        $this->assertFalse($lead->can('roles.view'));
        $this->assertFalse($lead->can('roles.create'));
        $this->assertFalse($lead->can('roles.assign'));

        $this->actingAs($lead)->get('/access/roles')->assertOk();
        $this->actingAs($lead)->post('/access/roles', [
            'name' => 'Child Scoped Role',
            'data_scope' => 'unit_tree',
            'organizational_unit_id' => $child->id,
        ])->assertRedirect();

        $role = Role::query()->where('name', 'Child Scoped Role')->firstOrFail();
        $this->actingAs($lead)
            ->put(route('access.roles.permissions', $role), [
                'permissions' => ['own_employees.view'],
                'permission_scopes' => [],
            ])
            ->assertSessionHasNoErrors();

        $this->actingAs($lead)->post("/organization/units/{$child->id}/roles", [
            'role_id' => $role->id,
            'reason' => 'Scoped role for this unit',
        ])->assertSessionHas('status');

        $this->assertDatabaseHas('organizational_unit_roles', [
            'organizational_unit_id' => $child->id,
            'role_id' => $role->id,
            'revoked_at' => null,
        ]);
        $this->assertSame(['own_employees.view'], $role->fresh()->permissions()->pluck('name')->all());
    }

    public function test_creating_a_role_needs_permission_and_a_unique_name(): void
    {
        $this->syncPermissions();
        $payload = ['name' => 'Team Lead', 'description' => 'example', 'data_scope' => 'unit'];

        $this->actingAs($this->userWithPermissions(['roles.view']))->post('/access/roles', $payload)->assertForbidden();
        $this->assertSame(0, Role::query()->where('name', 'Team Lead')->count());

        $creator = $this->userWithPermissions(['roles.view', 'roles.create']);

        $this->actingAs($creator)->get('/access/roles/create')->assertOk()
            ->assertInertia(fn (Assert $page) => $page->component('access/roles/form')->where('role', null));

        $response = $this->actingAs($creator)->post('/access/roles', $payload);
        $role = Role::query()->where('name', 'Team Lead')->firstOrFail();
        $response->assertRedirect(route('access.roles.edit', $role));
        $this->assertSame(DataScope::Unit, $role->data_scope);

        $this->actingAs($creator)->post('/access/roles', $payload)->assertSessionHasErrors('name');
        $this->actingAs($creator)->post('/access/roles', ['name' => 'X', 'data_scope' => 'galaxy'])->assertSessionHasErrors('data_scope');
    }

    public function test_the_editor_shows_the_permission_matrix_grouped_by_module(): void
    {
        $role = $this->makeRole('Viewer', ['employees.view', 'employees.export']);

        $this->actingAs($this->userWithPermissions(['roles.view']))
            ->get("/access/roles/{$role->id}/edit")
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('access/roles/form')
                ->where('role.name', 'Viewer')
                ->where('can.managePermissions', false)
                ->where('granted', fn ($granted) => collect($granted)->sort()->values()->all() === ['employees.export', 'employees.view'])
                ->where('modules', fn ($modules) => collect($modules)->pluck('module')->contains('employees')
                    && collect($modules)->pluck('module')->contains('roles')
                    && collect($modules)->flatMap(fn ($m) => $m['permissions'])->count() === count(app(PermissionRegistry::class)->names()))
            );
    }

    public function test_a_module_registered_later_appears_in_the_matrix_without_code_changes(): void
    {
        app(PermissionRegistry::class)->module('projects', ['view', 'approve' => ['sensitive' => true]]);
        $role = $this->makeRole('Any');

        $this->actingAs($this->userWithPermissions(['roles.view']))
            ->get("/access/roles/{$role->id}/edit")
            ->assertInertia(fn (Assert $page) => $page->where('modules', fn ($modules) => collect($modules)->pluck('module')->contains('projects')));
    }

    public function test_role_details_can_be_edited_with_roles_update(): void
    {
        $role = $this->makeRole('Old name', [], DataScope::Unit);
        $editor = $this->userWithPermissions(['roles.view', 'roles.update']);

        $this->actingAs($editor)
            ->put("/access/roles/{$role->id}", ['name' => 'New name', 'description' => 'changed', 'data_scope' => 'unit'])
            ->assertSessionHas('status');

        $this->assertDatabaseHas('roles', ['id' => $role->id, 'name' => 'New name', 'description' => 'changed']);

        $this->actingAs($editor)->put("/access/roles/{$role->id}", ['name' => '', 'data_scope' => 'unit'])->assertSessionHasErrors('name');
    }

    public function test_changing_the_data_scope_also_needs_manage_permissions(): void
    {
        $role = $this->makeRole('Scoped', [], DataScope::Own);

        $editorOnly = $this->userWithPermissions(['roles.update']);
        $this->actingAs($editorOnly)
            ->put("/access/roles/{$role->id}", ['name' => 'Scoped', 'data_scope' => 'all'])
            ->assertForbidden();
        $this->assertSame(DataScope::Own, $role->fresh()->data_scope);

        $both = $this->userWithPermissions(['roles.update', 'roles.manage_permissions']);
        $this->actingAs($both)
            ->put("/access/roles/{$role->id}", ['name' => 'Scoped', 'data_scope' => 'all'])
            ->assertSessionHas('status');
        $this->assertSame(DataScope::All, $role->fresh()->data_scope);
    }

    public function test_permissions_can_only_be_changed_with_manage_permissions(): void
    {
        $role = $this->makeRole('Target', ['employees.view']);

        $this->actingAs($this->userWithPermissions(['roles.view', 'roles.update']))
            ->put("/access/roles/{$role->id}/permissions", ['permissions' => ['employees.view', 'employees.export']])
            ->assertForbidden();
        $this->assertSame(['employees.view'], $role->permissions()->pluck('name')->all());

        $manager = $this->userWithPermissions(['roles.manage_permissions']);

        $this->actingAs($manager)
            ->put("/access/roles/{$role->id}/permissions", ['permissions' => ['employees.view', 'employees.export']])
            ->assertSessionHas('status');
        $this->assertEqualsCanonicalizing(['employees.view', 'employees.export'], $role->permissions()->pluck('name')->all());

        $this->actingAs($manager)->put("/access/roles/{$role->id}/permissions", ['permissions' => []])->assertSessionHas('status');
        $this->assertSame(0, $role->permissions()->count());
    }

    public function test_unknown_permission_names_are_rejected(): void
    {
        $role = $this->makeRole('Target');

        $this->actingAs($this->userWithPermissions(['roles.manage_permissions']))
            ->put("/access/roles/{$role->id}/permissions", ['permissions' => ['made.up']])
            ->assertSessionHasErrors('permissions.0');
    }

    public function test_an_orphan_permission_left_on_a_role_does_not_block_saving_the_matrix(): void
    {
        $this->syncPermissions();
        $role = $this->makeRole('Target', ['employees.view']);
        $orphan = Permission::create([
            'name' => 'crm_audit.view',
            'guard_name' => 'web',
            'module' => 'crm_audit',
            'action' => 'view',
        ]);
        $role->permissions()->attach($orphan->id);

        $manager = $this->userWithPermissions(['roles.view', 'roles.manage_permissions']);

        $this->actingAs($manager)
            ->get("/access/roles/{$role->id}/edit")
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('granted', fn ($granted) => ! collect($granted)->contains('crm_audit.view')
                    && collect($granted)->contains('employees.view'))
            );

        $this->actingAs($manager)
            ->put("/access/roles/{$role->id}/permissions", [
                'permissions' => ['employees.view', 'employees.export'],
            ])
            ->assertSessionHas('status');

        $this->assertEqualsCanonicalizing(
            ['employees.export', 'employees.view'],
            $role->fresh()->permissions()->whereIn('name', ['employees.view', 'employees.export'])->pluck('name')->all(),
        );
    }

    public function test_the_last_administrator_cannot_lose_access_management_through_the_web(): void
    {
        $admin = $this->userWithPermissions([
            ...app(PermissionRegistry::class)->criticalNames(),
            'roles.view',
            'own_roles.view',
            'roles.update',
        ]);
        $role = $admin->roles()->firstOrFail();
        $keep = array_values(array_diff(
            $role->permissions()->pluck('name')->all(),
            ['roles.assign'],
        ));

        $this->actingAs($admin)
            ->put("/access/roles/{$role->id}/permissions", ['permissions' => $keep])
            ->assertSessionHasErrors('access');
        $this->assertContains('roles.assign', $role->fresh()->permissions()->pluck('name')->all());

        $this->actingAs($admin)->post("/access/roles/{$role->id}/deactivate")->assertSessionHasErrors('access');
        $this->assertTrue($role->fresh()->is_active);
    }

    public function test_roles_can_be_duplicated_deactivated_and_reactivated(): void
    {
        $role = $this->makeRole('Original', ['employees.view'], DataScope::UnitTree);
        $actor = $this->userWithPermissions(['roles.view', 'roles.create', 'roles.update']);

        $this->actingAs($actor)->post("/access/roles/{$role->id}/duplicate", ['name' => 'Copy of Original']);
        $copy = Role::query()->where('name', 'Copy of Original')->firstOrFail();
        $this->assertSame(DataScope::UnitTree, $copy->data_scope);
        $this->assertSame(['employees.view'], $copy->permissions()->pluck('name')->all());

        $this->actingAs($actor)->post("/access/roles/{$role->id}/duplicate", ['name' => 'Copy of Original'])->assertSessionHasErrors('name');

        $this->actingAs($actor)->post("/access/roles/{$role->id}/deactivate");
        $this->assertFalse($role->fresh()->is_active);

        $this->actingAs($actor)->post("/access/roles/{$role->id}/activate");
        $this->assertTrue($role->fresh()->is_active);
    }

    public function test_duplicating_deactivating_and_editing_are_each_forbidden_without_permission(): void
    {
        $role = $this->makeRole('Locked');
        $viewer = $this->userWithPermissions(['roles.view']);

        $this->actingAs($viewer)->post("/access/roles/{$role->id}/duplicate", ['name' => 'Nope'])->assertForbidden();
        $this->actingAs($viewer)->post("/access/roles/{$role->id}/deactivate")->assertForbidden();
        $this->actingAs($viewer)->post("/access/roles/{$role->id}/activate")->assertForbidden();
        $this->actingAs($viewer)->put("/access/roles/{$role->id}", ['name' => 'Nope', 'data_scope' => 'own'])->assertForbidden();
        $this->actingAs(User::factory()->create())->get("/access/roles/{$role->id}/edit")->assertForbidden();
    }
}
