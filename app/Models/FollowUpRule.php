<?php

namespace App\Models;

use App\Enums\CrmEntityType;
use Illuminate\Database\Eloquent\Model;

class FollowUpRule extends Model
{
    /**
     * @var list<string>
     */
    protected $fillable = [
        'name',
        'trigger_entity',
        'trigger_event',
        'activity_subject',
        'due_days',
        'is_active',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'trigger_entity' => CrmEntityType::class,
            'is_active' => 'boolean',
        ];
    }
}
