<?php

namespace App\Services\Access;

use App\Models\Role;
use App\Models\User;
use App\Support\BaseDataTableExportService;
use Illuminate\Database\Eloquent\Model;

class UserAccessExportService extends BaseDataTableExportService
{
    /**
     * @var list<string>
     */
    public const HEADERS = [
        'ID',
        'Name',
        'Email',
        'Account Status',
        'Assigned Roles',
        'Created At',
    ];

    public function headers(): array
    {
        return self::HEADERS;
    }

    public function sheetTitle(): string
    {
        return 'UserAccess';
    }

    /**
     * @param  User  $model
     * @return list<string|int|float|null>
     */
    public function row(Model $model): array
    {
        /** @var User $user */
        $user = $model;

        $roles = $user->roles->map(fn (Role $role) => $role->name.($role->is_active ? '' : ' (inactive)'))->implode(', ');

        return [
            $user->id,
            $user->name,
            $user->email,
            $user->accountStatus(),
            $roles ?: 'none',
            $user->created_at?->toDateTimeString() ?? '',
        ];
    }
}

