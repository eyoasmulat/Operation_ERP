<?php

namespace App\Models;

use App\Models\Concerns\HasActiveWindow;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['grantee_unit_id', 'target_unit_id', 'permission_id', 'include_descendants', 'starts_at', 'expires_at', 'reason', 'created_by', 'revoked_at'])]
class OrganizationalUnitAccessGrant extends Model
{
    use HasActiveWindow;

    protected function casts(): array
    {
        return [
            'include_descendants' => 'boolean',
            'starts_at' => 'datetime',
            'expires_at' => 'datetime',
            'revoked_at' => 'datetime',
        ];
    }

    public function granteeUnit(): BelongsTo
    {
        return $this->belongsTo(OrganizationalUnit::class, 'grantee_unit_id');
    }

    public function targetUnit(): BelongsTo
    {
        return $this->belongsTo(OrganizationalUnit::class, 'target_unit_id');
    }

    public function permission(): BelongsTo
    {
        return $this->belongsTo(Permission::class);
    }
}
