<?php

namespace App\Authorization;

use App\Models\Permission;
use App\Models\Role;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\PermissionRegistrar;

final class PermissionSynchronizer
{
    public function __construct(
        private readonly PermissionRegistry $registry,
        private readonly AccessResolver $resolver,
    ) {}

    /**
     * @return array{
     *     created: int,
     *     updated: int,
     *     detached: int,
     *     granted_to_administrator: int,
     *     unregistered: list<string>
     * }
     */
    public function sync(): array
    {
        $guard = (string) config('auth.defaults.guard', 'web');
        $created = 0;
        $updated = 0;
        /** @var list<string> $createdNames */
        $createdNames = [];

        DB::transaction(function () use ($guard, &$created, &$updated, &$createdNames): void {
            foreach ($this->registry->all() as $definition) {
                $permission = Permission::query()->firstOrNew([
                    'name' => $definition->name,
                    'guard_name' => $guard,
                ]);

                $isNew = ! $permission->exists;

                $permission->fill([
                    'module' => $definition->module,
                    'action' => $definition->action,
                    'description' => $definition->description,
                    'is_critical' => $definition->critical,
                    'is_sensitive' => $definition->sensitive,
                ]);

                if ($isNew || $permission->isDirty()) {
                    $permission->save();
                    if ($isNew) {
                        $created++;
                        $createdNames[] = $definition->name;
                    } else {
                        $updated++;
                    }
                }
            }
        });

        $detached = $this->detachUnregistered();
        $granted = $this->grantNewToAdministrator($createdNames, $guard);

        app(PermissionRegistrar::class)->forgetCachedPermissions();
        $this->resolver->flush();

        return [
            'created' => $created,
            'updated' => $updated,
            'detached' => $detached,
            'granted_to_administrator' => $granted,
            'unregistered' => Permission::query()
                ->whereNotIn('name', $this->registry->names())
                ->orderBy('name')
                ->pluck('name')
                ->all(),
        ];
    }

    /**
     * Orphan permission rows (removed from code) stay in the table, but they must not stay
     * attached to roles/users — otherwise the role editor resubmits them and the save fails.
     */
    private function detachUnregistered(): int
    {
        $orphanIds = Permission::query()
            ->whereNotIn('name', $this->registry->names())
            ->pluck('id');

        if ($orphanIds->isEmpty()) {
            return 0;
        }

        $rolePivot = (string) config('permission.table_names.role_has_permissions', 'role_has_permissions');
        $modelPivot = (string) config('permission.table_names.model_has_permissions', 'model_has_permissions');

        $detached = DB::table($rolePivot)->whereIn('permission_id', $orphanIds)->delete()
            + DB::table($modelPivot)->whereIn('permission_id', $orphanIds)->delete();

        return (int) $detached;
    }

    /**
     * New modules appear after the first admin is created. Give those new abilities to the
     * initial administrator role so it keeps matching "everything registered in code".
     *
     * @param  list<string>  $createdNames
     */
    private function grantNewToAdministrator(array $createdNames, string $guard): int
    {
        if ($createdNames === []) {
            return 0;
        }

        $roleNames = array_unique(array_filter([
            (string) config('authorization.initial_administrator_role', 'Company Administrator'),
            'Super Admin',
        ]));
        $roles = Role::query()->whereIn('name', $roleNames)->where('guard_name', $guard)->get();

        if ($roles->isEmpty()) {
            return 0;
        }

        $permissionIds = Permission::query()
            ->where('guard_name', $guard)
            ->whereIn('name', $createdNames)
            ->pluck('id');

        if ($permissionIds->isEmpty()) {
            return 0;
        }

        $pivot = (string) config('permission.table_names.role_has_permissions', 'role_has_permissions');
        $granted = 0;

        foreach ($roles as $role) {
            foreach ($permissionIds as $permissionId) {
                $inserted = DB::table($pivot)->insertOrIgnore([
                    'permission_id' => $permissionId,
                    'role_id' => $role->getKey(),
                ]);
                $granted += (int) $inserted;
            }
        }

        return $granted;
    }
}
