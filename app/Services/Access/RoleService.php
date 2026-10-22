<?php

namespace App\Services\Access;

use App\Authorization\DataScope;
use App\Authorization\LastAdministratorGuard;
use App\Authorization\PermissionRegistry;
use App\Models\OrganizationalUnit;
use App\Models\OrganizationalUnitRole;
use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

final class RoleService
{
    use RecordsAccessChanges;

    public function __construct(
        private readonly LastAdministratorGuard $guard,
        private readonly PermissionRegistry $registry,
    ) {}

    /**
     * @param  array{name: string, description?: ?string, data_scope?: DataScope|string, is_active?: bool, permissions?: list<string>}  $data
     */
    public function create(array $data, ?User $actor = null): Role
    {
        return DB::transaction(function () use ($data, $actor): Role {
            $role = Role::create([
                'name' => $data['name'],
                'guard_name' => $this->guardName(),
                'description' => $data['description'] ?? null,
                'data_scope' => $data['data_scope'] ?? DataScope::Own,
                'is_active' => $data['is_active'] ?? true,
            ]);

            if (! empty($data['permissions'])) {
                $role->syncPermissions(...$this->permissionModels($data['permissions']));
            }

            $this->record('role.created', $actor, $role, ['permissions' => $data['permissions'] ?? []]);

            return $role;
        });
    }

    /**
     * @param  array{name?: string, description?: ?string, data_scope?: DataScope|string, is_active?: bool}  $attributes
     */
    public function update(Role $role, array $attributes, ?User $actor = null): Role
    {
        $changes = array_intersect_key($attributes, array_flip(['name', 'description', 'data_scope', 'is_active']));

        return $this->guard->protect(function () use ($role, $changes, $actor): Role {
            $role->fill($changes)->save();

            $action = array_key_exists('is_active', $changes)
                ? ($changes['is_active'] ? 'role.activated' : 'role.deactivated')
                : 'role.updated';

            $this->record($action, $actor, $role, array_map(fn ($v) => $v instanceof DataScope ? $v->value : $v, $changes));

            return $role;
        });
    }

    public function deactivate(Role $role, ?User $actor = null): Role
    {
        return $this->update($role, ['is_active' => false], $actor);
    }

    public function activate(Role $role, ?User $actor = null): Role
    {
        return $this->update($role, ['is_active' => true], $actor);
    }

    public function duplicate(Role $source, string $name, ?User $actor = null): Role
    {
        return DB::transaction(function () use ($source, $name, $actor): Role {
            $copy = $this->create([
                'name' => $name,
                'description' => $source->description,
                'data_scope' => $source->data_scope,
                'is_active' => true,
                'permissions' => $source->permissions()->pluck('name')->all(),
            ], $actor);

            $this->record('role.duplicated', $actor, $copy, ['source_role_id' => $source->getKey()]);

            return $copy;
        });
    }

    /**
     * Replace the permissions of a role.
     *
     * @param  list<string>  $names
     */
    public function syncPermissions(Role $role, array $names, array $scopes = [], ?User $actor = null): Role
    {
        $models = $this->permissionModels($names);

        return $this->guard->protect(function () use ($role, $models, $names, $scopes, $actor): Role {
            $before = $role->permissions()->pluck('name')->all();

            $role->syncPermissions(...$models);
            $permissionIds = Permission::query()->whereIn('name', $names)->pluck('id', 'name');
            DB::table('role_permission_scopes')->where('role_id', $role->id)->delete();
            foreach ($scopes as $permission => $scope) {
                if (isset($permissionIds[$permission])) {
                    DB::table('role_permission_scopes')->insert([
                        'role_id' => $role->id,
                        'permission_id' => $permissionIds[$permission],
                        'data_scope' => $scope instanceof DataScope ? $scope->value : $scope,
                        'created_at' => now(),
                        'updated_at' => now(),
                    ]);
                }
            }

            $this->record('role.permissions_changed', $actor, $role, [
                'added' => array_values(array_diff($names, $before)),
                'removed' => array_values(array_diff($before, $names)),
            ]);

            return $role;
        });
    }

    public function grantPermission(Role $role, string $name, ?User $actor = null): Role
    {
        $current = $role->permissions()->pluck('name')->all();

        return $this->syncPermissions($role, array_values(array_unique([...$current, $name])), [], $actor);
    }

    public function revokePermission(Role $role, string $name, ?User $actor = null): Role
    {
        $current = $role->permissions()->pluck('name')->all();

        return $this->syncPermissions($role, array_values(array_diff($current, [$name])), [], $actor);
    }

    /**
     * Replace all roles of a user. A user can hold any number of roles.
     *
     * @param  list<Role>  $roles
     */
    public function assignRoles(User $user, array $roles, ?User $actor = null): User
    {
        $current = $user->roles()->pluck('roles.id')->all();

        foreach ($roles as $role) {
            if (! $role->is_active && ! in_array($role->getKey(), $current, false)) {
                throw new InvalidArgumentException("Role [{$role->name}] is deactivated and cannot be assigned.");
            }
        }

        return $this->guard->protect(function () use ($user, $roles, $actor): User {
            $before = $user->roles()->pluck('roles.id')->all();

            $user->syncRoles(...$roles);

            $this->record('user.roles_changed', $actor, $user, [
                'before' => $before,
                'after' => array_map(fn (Role $role) => $role->getKey(), $roles),
            ]);

            return $user;
        });
    }

    public function assignRole(User $user, Role $role, ?User $actor = null): User
    {
        return $this->assignRoles($user, [...$user->roles()->get()->all(), $role], $actor);
    }

    public function removeRole(User $user, Role $role, ?User $actor = null): User
    {
        $remaining = $user->roles()->get()->reject(fn (Role $r) => $r->is($role))->values()->all();

        return $this->assignRoles($user, $remaining, $actor);
    }

    /**
     * Give a role to everyone who belongs to a unit (and, optionally, to the units
     * below it). Members get the role's permissions with the role's own data scope,
     * exactly as if it had been assigned to them one by one, and lose it again when
     * they leave the unit, the grant expires or is revoked, or the unit is switched off.
     */
    public function assignRoleToUnit(
        OrganizationalUnit $unit,
        Role $role,
        ?string $reason = null,
        bool $includeDescendants = false,
        ?CarbonInterface $expiresAt = null,
        ?CarbonInterface $startsAt = null,
        ?User $actor = null,
    ): OrganizationalUnitRole {
        if (! $unit->isOperating()) {
            throw new InvalidArgumentException('Roles cannot be given through an inactive unit or one whose dates are outside today.');
        }

        if (! $role->is_active) {
            throw new InvalidArgumentException("Role [{$role->name}] is deactivated and cannot be assigned.");
        }

        if ($expiresAt !== null && $expiresAt <= now()) {
            throw new InvalidArgumentException('The expiry must be in the future.');
        }

        if ($startsAt !== null && $expiresAt !== null && $expiresAt <= $startsAt) {
            throw new InvalidArgumentException('The expiry must be after the start.');
        }

        $alreadyGiven = OrganizationalUnitRole::query()
            ->where('organizational_unit_id', $unit->getKey())
            ->where('role_id', $role->getKey())
            ->whereNull('revoked_at')
            ->where(fn ($q) => $q->whereNull('expires_at')->orWhere('expires_at', '>', now()))
            ->exists();

        if ($alreadyGiven) {
            throw new InvalidArgumentException("Role [{$role->name}] is already given to this unit. Revoke it first to change it.");
        }

        return DB::transaction(function () use ($unit, $role, $reason, $includeDescendants, $expiresAt, $startsAt, $actor): OrganizationalUnitRole {
            $grant = OrganizationalUnitRole::create([
                'organizational_unit_id' => $unit->getKey(),
                'role_id' => $role->getKey(),
                'include_descendants' => $includeDescendants,
                'starts_at' => $startsAt,
                'expires_at' => $expiresAt,
                'reason' => $reason,
                'created_by' => $actor?->getKey(),
            ]);

            $this->record('unit_role.created', $actor, $grant, [
                'organizational_unit_id' => $unit->getKey(),
                'role_id' => $role->getKey(),
                'include_descendants' => $includeDescendants,
                'expires_at' => $expiresAt?->toIso8601String(),
            ]);

            return $grant;
        });
    }

    public function revokeUnitRole(OrganizationalUnitRole $grant, ?User $actor = null): OrganizationalUnitRole
    {
        return $this->guard->protect(function () use ($grant, $actor): OrganizationalUnitRole {
            $grant->forceFill(['revoked_at' => now(), 'revoked_by' => $actor?->getKey()])->save();

            $this->record('unit_role.revoked', $actor, $grant, [
                'organizational_unit_id' => $grant->organizational_unit_id,
                'role_id' => $grant->role_id,
            ]);

            return $grant;
        });
    }

    /**
     * @param  list<string>  $names
     * @return list<Permission>
     */
    private function permissionModels(array $names): array
    {
        $names = array_values(array_unique($names));

        $unknown = array_values(array_filter($names, fn (string $name) => ! $this->registry->has($name)));

        if ($unknown !== []) {
            throw new InvalidArgumentException('Unknown permission(s): '.implode(', ', $unknown));
        }

        $models = Permission::query()->whereIn('name', $names)->get();

        if ($models->count() !== count($names)) {
            throw new InvalidArgumentException('Some permissions are not in the database yet. Run: php artisan permissions:sync');
        }

        return $models->all();
    }

    private function guardName(): string
    {
        return (string) config('auth.defaults.guard', 'web');
    }
}
