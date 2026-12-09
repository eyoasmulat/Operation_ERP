<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ExecutiveDigestSetting extends Model
{
    protected $fillable = [
        'id',
        'enabled',
        'send_at',
        'sections',
        'thresholds',
        'recipient_role_ids',
        'recipient_user_ids',
        'updated_by',
    ];

    protected function casts(): array
    {
        return [
            'enabled' => 'boolean',
            'sections' => 'array',
            'thresholds' => 'array',
            'recipient_role_ids' => 'array',
            'recipient_user_ids' => 'array',
        ];
    }
}
