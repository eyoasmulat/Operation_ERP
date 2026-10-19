<?php

namespace App\Models;

use App\Authorization\DataScope;
use Spatie\Permission\Models\Role as SpatieRole;

/**
 * Configurable role. Roles are plain database rows: nothing in the application
 * looks a role up by name.
 *
 * @property string $name
 * @property string|null $description
 * @property bool $is_active
 * @property DataScope $data_scope
 */
class Role extends SpatieRole
{
    protected function casts(): array
    {
        return [
            'is_active' => 'boolean',
            'data_scope' => DataScope::class,
        ];
    }
}
