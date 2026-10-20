<?php

namespace App\Authorization;

use App\Models\Permission;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\PermissionRegistrar;


final class PermissionSynchronizer
{
    public function __construct(
        private readonly PermissionRegistry $registry,
        private readonly AccessResolver $resolver,
    ) {}

    /**
     * @return array{created: int, updated: int, unregistered: list<string>}
     */
    public function sync(): array
    {
        $guard = (string) config('auth.defaults.guard', 'web');
        $created = 0;
        $updated = 0;

        DB::transaction(function () use ($guard, &$created, &$updated): void {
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
                    $isNew ? $created++ : $updated++;
                }
            }
        });

        app(PermissionRegistrar::class)->forgetCachedPermissions();
        $this->resolver->flush();

        return [
            'created' => $created,
            'updated' => $updated,
            'unregistered' => Permission::query()
                ->whereNotIn('name', $this->registry->names())
                ->orderBy('name')
                ->pluck('name')
                ->all(),
        ];
    }
}
