<?php

namespace App\Models;

use App\Models\Concerns\Audited;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Configurable ticket category (issue, risk, blocker, …). Deactivated, never deleted.
 */
#[Fillable(['name', 'code', 'kind', 'description', 'is_active'])]
class TicketType extends Model
{
    use Audited;

    public const KIND_ISSUE = 'issue';

    public const KIND_RISK = 'risk';

    public const KIND_BLOCKER = 'blocker';

    public const KIND_REQUEST = 'request';

    public const KIND_OTHER = 'other';

    protected function casts(): array
    {
        return ['is_active' => 'boolean'];
    }

    public function tickets(): HasMany
    {
        return $this->hasMany(Ticket::class);
    }

    public function isRisk(): bool
    {
        return $this->kind === self::KIND_RISK;
    }

    public function isBlocker(): bool
    {
        return $this->kind === self::KIND_BLOCKER;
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
