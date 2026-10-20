<?php

namespace App\Models;

use App\Models\Concerns\HasActiveWindow;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['user_id', 'permission_id', 'effect', 'scope_type', 'scope_id', 'starts_at', 'expires_at', 'reason', 'created_by', 'revoked_at', 'revoked_by'])]
class UserPermissionGrant extends Model
{
    use HasActiveWindow;

    public const ALLOW = 'allow';

    public const DENY = 'deny';

    protected function casts(): array
    {
        return [
            'starts_at' => 'datetime',
            'expires_at' => 'datetime',
            'revoked_at' => 'datetime',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function permission(): BelongsTo
    {
        return $this->belongsTo(Permission::class);
    }
}
