<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class AutomationExecution extends Model
{
    /**
     * @var list<string>
     */
    protected $fillable = [
        'follow_up_rule_id',
        'trigger_event_id',
        'entity_type',
        'entity_id',
        'status',
        'scheduled_at',
        'started_at',
        'completed_at',
        'attempt_count',
        'error_summary',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'scheduled_at' => 'datetime',
            'started_at' => 'datetime',
            'completed_at' => 'datetime',
            'attempt_count' => 'integer',
        ];
    }

    /**
     * @return BelongsTo<FollowUpRule, $this>
     */
    public function rule(): BelongsTo
    {
        return $this->belongsTo(FollowUpRule::class, 'follow_up_rule_id');
    }
}
