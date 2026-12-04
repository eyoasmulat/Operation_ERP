<?php

namespace App\Models;

use App\Authorization\DataScope;
use App\Models\Concerns\Audited;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Spatie\Permission\Models\Role as SpatieRole;

/**
 * @property string $name
 * @property string|null $description
 * @property bool $is_active
 * @property DataScope $data_scope
 * @property int|null $organizational_unit_id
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

    public function organizationalUnit(): BelongsTo
    {
        return $this->belongsTo(OrganizationalUnit::class);
    }
}
