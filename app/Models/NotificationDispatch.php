<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable([
    'event_key', 'subject_type', 'subject_id', 'user_id',
    'dedupe_key', 'escalation_level', 'dispatched_at',
])]
class NotificationDispatch extends Model
{
    protected function casts(): array
    {
        return [
            'dispatched_at' => 'datetime',
            'escalation_level' => 'integer',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
