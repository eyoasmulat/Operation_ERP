<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

#[Fillable([
    'event_key', 'severity', 'delay_hours', 'level',
    'recipient_type', 'recipient_id', 'is_active',
])]
class NotificationEscalationRule extends Model
{
    protected function casts(): array
    {
        return [
            'delay_hours' => 'integer',
            'level' => 'integer',
            'is_active' => 'boolean',
        ];
    }
}
