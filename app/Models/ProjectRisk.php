<?php

namespace App\Models;

use App\Models\Concerns\Audited;
use App\Models\Concerns\HasPlainDates;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

#[Fillable([
    'project_id', 'title', 'description', 'category', 'probability', 'impact', 'status',
    'owner_user_id', 'mitigation_plan', 'contingency_plan', 'target_resolution_date', 'closed_at',
    'created_by', 'updated_by',
])]
class ProjectRisk extends Model
{
    use Audited;
    use HasPlainDates, SoftDeletes;

    public const OPEN = 'open';

    public const MONITORING = 'monitoring';

    public const MITIGATED = 'mitigated';

    public const ACCEPTED = 'accepted';

    public const CLOSED = 'closed';

    public const STATUSES = [self::OPEN, self::MONITORING, self::MITIGATED, self::ACCEPTED, self::CLOSED];

    /** Statuses that no longer need active attention (no overdue flag, no "active" count). */
    public const RESOLVED = [self::MITIGATED, self::ACCEPTED, self::CLOSED];

    /** Moving a risk to one of these records a decision, so a note is required. */
    public const NOTE_REQUIRED = [self::ACCEPTED, self::CLOSED];

    protected function casts(): array
    {
        return ['closed_at' => 'datetime', 'probability' => 'integer', 'impact' => 'integer'];
    }

    protected function targetResolutionDate(): Attribute
    {
        return $this->plainDate();
    }

    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class);
    }

    public function owner(): BelongsTo
    {
        return $this->belongsTo(User::class, 'owner_user_id');
    }

    public function createdBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function updatedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'updated_by');
    }

    public function histories(): HasMany
    {
        return $this->hasMany(ProjectRiskHistory::class)->latest('id');
    }

    public function score(): int
    {
        return (int) $this->probability * (int) $this->impact;
    }

    public static function severityForScore(int $score): string
    {
        return match (true) {
            $score >= 16 => 'critical',
            $score >= 10 => 'high',
            $score >= 5 => 'medium',
            default => 'low',
        };
    }

    public function severity(): string
    {
        return self::severityForScore($this->score());
    }

    public function isResolved(): bool
    {
        return in_array($this->status, self::RESOLVED, true);
    }

    public function isOverdue(): bool
    {
        return ! $this->isResolved()
            && $this->target_resolution_date !== null
            && $this->target_resolution_date->toDateString() < now()->toDateString();
    }
}
