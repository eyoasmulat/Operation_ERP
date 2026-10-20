<?php

namespace App\Models;

use App\Models\Concerns\HasActiveWindow;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A role granted to every member of an organizational unit (optionally the units
 * below it too). Can be temporary. Rows are revoked, never deleted, so the history stays.
 */
#[Fillable(['organizational_unit_id', 'role_id', 'include_descendants', 'starts_at', 'expires_at', 'reason', 'created_by', 'revoked_at', 'revoked_by'])]
class OrganizationalUnitRole extends Model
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

    public function organizationalUnit(): BelongsTo
    {
        return $this->belongsTo(OrganizationalUnit::class);
    }

    public function role(): BelongsTo
    {
        return $this->belongsTo(Role::class);
    }
}
