<?php

namespace App\Models;

use App\Enums\CrmEntityType;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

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
        'conditions',
        'delay_minutes',
        'created_by_user_id',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'trigger_entity' => CrmEntityType::class,
            'is_active' => 'boolean',
            'conditions' => 'array',
            'delay_minutes' => 'integer',
        ];
    }

    /**
     * @return HasMany<FollowUpRuleAction, $this>
     */
    public function actions(): HasMany
    {
        return $this->hasMany(FollowUpRuleAction::class, 'follow_up_rule_id')->orderBy('position');
    }

    /**
     * @return HasMany<AutomationExecution, $this>
     */
    public function executions(): HasMany
    {
        return $this->hasMany(AutomationExecution::class, 'follow_up_rule_id');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function createdBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by_user_id');
    }
}
