<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class FollowUpRuleAction extends Model
{
    /**
     * @var list<string>
     */
    protected $fillable = [
        'follow_up_rule_id',
        'action_type',
        'action_configuration',
        'position',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'action_configuration' => 'array',
            'position' => 'integer',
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
