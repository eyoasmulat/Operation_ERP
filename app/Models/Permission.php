<?php

namespace App\Models;

use App\Models\Concerns\Audited;
use Spatie\Permission\Models\Permission as SpatiePermission;

/**
 * Rows are created from the code-defined catalogue (permissions:sync).
 *
 * @property string $name
 * @property string|null $module
 * @property string|null $action
 * @property bool $is_critical
 * @property bool $is_sensitive
 */
class Permission extends SpatiePermission
{
    use Audited;

    protected function casts(): array
    {
        return [
            'is_critical' => 'boolean',
            'is_sensitive' => 'boolean',
        ];
    }
}
