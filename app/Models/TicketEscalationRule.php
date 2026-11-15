<?php

namespace App\Models;

use App\Models\Concerns\Audited;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable([
    'name', 'trigger_type', 'priority', 'severity', 'ticket_category_id',
    'delay_minutes', 'notify_target', 'notify_user_id', 'is_active',
])]
class TicketEscalationRule extends Model
{
    use Audited;

    public const TRIGGER_CRITICAL_CREATED = 'critical_created';

    public const TRIGGER_RESPONSE_OVERDUE = 'response_overdue';

    public const TRIGGER_RESOLUTION_OVERDUE = 'resolution_overdue';

    public const TARGET_OWNER = 'owner';

    public const TARGET_REVIEWER = 'reviewer';

    public const TARGET_ASSIGNEES = 'assignees';

    public const TARGET_UNIT_LEAD = 'unit_lead';

    public const TARGET_SPECIFIC_USER = 'specific_user';

    protected function casts(): array
    {
        return [
            'delay_minutes' => 'integer',
            'is_active' => 'boolean',
        ];
    }

    public function category(): BelongsTo
    {
        return $this->belongsTo(TicketCategory::class, 'ticket_category_id');
    }

    public function notifyUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'notify_user_id');
    }

    public function logs(): HasMany
    {
        return $this->hasMany(TicketEscalationLog::class);
    }

    /**
     * @param  Builder<static>  $query
     * @return Builder<static>
     */
    public function scopeActive(Builder $query): Builder
    {
        return $query->where('is_active', true);
    }
}
