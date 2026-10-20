<?php

namespace App\Models;

use App\Models\Concerns\HasActiveWindow;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['shareable_type', 'shareable_id', 'grantee_type', 'grantee_id', 'permission_id', 'starts_at', 'expires_at', 'created_by', 'revoked_at'])]
class ResourceShare extends Model
{
    use HasActiveWindow;

    public const GRANTEE_USER = 'user';

    public const GRANTEE_UNIT = 'organizational_unit';

    protected function casts(): array
    {
        return [
            'starts_at' => 'datetime',
            'expires_at' => 'datetime',
            'revoked_at' => 'datetime',
        ];
    }

    public function permission(): BelongsTo
    {
        return $this->belongsTo(Permission::class);
    }
}
