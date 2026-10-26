<?php

namespace App\Models;

use App\Models\Concerns\Audited;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

#[Fillable(['event_key', 'enabled', 'recipients'])]
class NotificationEventSetting extends Model
{
    use Audited;

    protected function casts(): array
    {
        return [
            'enabled' => 'boolean',
            'recipients' => 'array',
        ];
    }
}
