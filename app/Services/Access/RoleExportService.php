<?php

namespace App\Services\Access;

use App\Models\Role;
use App\Support\BaseDataTableExportService;
use Illuminate\Database\Eloquent\Model;

class RoleExportService extends BaseDataTableExportService
{
    /**
     * @var list<string>
     */
    public const HEADERS = [
        'ID',
        'Role Name',
        'Description',
        'Hierarchy',
        'Reach (Scope)',
        'Permissions Count',
        'Assigned Users Count',
        'Status',
    ];

    public function headers(): array
    {
        return self::HEADERS;
    }

    public function sheetTitle(): string
    {
        return 'Roles';
    }

    /**
     * @param  Role  $model
     * @return list<string|int|float|null>
     */
    public function row(Model $model): array
    {
        /** @var Role $role */
        $role = $model;

        return [
            $role->id,
            $role->name,
            $role->description ?? '',
            $role->organizationalUnit?->name ?? 'Global role',
            $role->data_scope->label(),
            (int) ($role->permissions_count ?? $role->permissions()->count()),
            (int) ($role->users_count ?? 0),
            $role->is_active ? 'Active' : 'Inactive',
        ];
    }
}
