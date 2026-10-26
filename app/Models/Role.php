<?php

namespace App\Models;

use App\Authorization\DataScope;
use App\Models\Concerns\Audited;
use Spatie\Permission\Models\Role as SpatieRole;

/**
 * @property string $name
 * @property string|null $description
 * @property bool $is_active
 * @property DataScope $data_scope
 */
class Role extends SpatieRole
{
    use Audited;

    protected function casts(): array
    {
        return [
            'is_active' => 'boolean',
            'data_scope' => DataScope::class,
        ];
    }
}
