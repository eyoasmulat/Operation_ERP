<?php

namespace App\Models;

use App\Models\Concerns\Audited;
use App\Models\Concerns\HasPlainDates;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * An employee objective or a team objective with a measurable target. Only AGREED goals count in a review.
 * Progress is the list of updates; the percentage is derived from the latest one, never typed.
 */
#[Fillable([
    'performance_review_id', 'goal_type', 'employee_profile_id', 'organizational_unit_id', 'performance_cycle_id', 'parent_goal_id',
    'title', 'description', 'target', 'measure_type', 'unit', 'baseline', 'target_value', 'current_value', 'weight',
    'start_date', 'deadline', 'status', 'proposed_by', 'agreed_at', 'agreed_by', 'completed_at', 'created_by',
])]
class PerformanceGoal extends Model
{
    use Audited;
    use HasPlainDates;

    public const EMPLOYEE = 'employee';

    public const TEAM = 'team';

    public const TYPES = [self::EMPLOYEE, self::TEAM];

    public const DRAFT = 'draft';

    public const PROPOSED = 'proposed';

    public const AGREED = 'agreed';

    public const IN_PROGRESS = 'in_progress';

    public const ACHIEVED = 'achieved';

    public const PARTIALLY_ACHIEVED = 'partially_achieved';

    public const MISSED = 'missed';

    public const CANCELLED = 'cancelled';

    /** Kept for old callers: a goal that is agreed and not yet finished. */
    public const OPEN = self::AGREED;

    public const STATUSES = [
        self::DRAFT, self::PROPOSED, self::AGREED, self::IN_PROGRESS, self::ACHIEVED, self::PARTIALLY_ACHIEVED, self::MISSED, self::CANCELLED,
    ];

    /** Agreed and still being worked on. */
    public const ACTIVE = [self::AGREED, self::IN_PROGRESS];

    public const FINISHED = [self::ACHIEVED, self::PARTIALLY_ACHIEVED, self::MISSED, self::CANCELLED];

    public const MEASURES = ['numeric', 'percentage', 'boolean', 'milestone'];

    protected function casts(): array
    {
        return [
            'baseline' => 'decimal:2',
            'target_value' => 'decimal:2',
            'current_value' => 'decimal:2',
            'weight' => 'integer',
            'agreed_at' => 'datetime',
            'completed_at' => 'datetime',
        ];
    }

    protected function deadline(): Attribute
    {
        return $this->plainDate();
    }

    protected function startDate(): Attribute
    {
        return $this->plainDate();
    }

    public function isTeam(): bool
    {
        return $this->goal_type === self::TEAM;
    }

    public function isAgreed(): bool
    {
        return $this->agreed_at !== null && in_array($this->status, [...self::ACTIVE, ...self::FINISHED], true);
    }

    public function isFinished(): bool
    {
        return in_array($this->status, self::FINISHED, true);
    }

    /**
     * Progress in percent, derived from the latest value against baseline and target. Never typed by hand.
     * Boolean goals are 0 or 100, milestone goals carry their own percentage.
     */
    public function progressPercent(): ?int
    {
        if ($this->current_value === null) {
            return $this->status === self::ACHIEVED ? 100 : 0;
        }

        $current = (float) $this->current_value;

        $percent = match ($this->measure_type) {
            'boolean' => $current >= 1 ? 100 : 0,
            'milestone', 'percentage' => $current,
            default => $this->numericPercent($current),
        };

        return (int) max(0, min(100, round($percent)));
    }

    private function numericPercent(float $current): float
    {
        $baseline = (float) ($this->baseline ?? 0);
        $target = (float) ($this->target_value ?? 0);

        if ($target === $baseline) {
            return $current >= $target ? 100 : 0;
        }

        return ($current - $baseline) / ($target - $baseline) * 100;
    }

    public function review(): BelongsTo
    {
        return $this->belongsTo(PerformanceReview::class, 'performance_review_id');
    }

    public function employee(): BelongsTo
    {
        return $this->belongsTo(EmployeeProfile::class, 'employee_profile_id')->withTrashed();
    }

    public function unit(): BelongsTo
    {
        return $this->belongsTo(OrganizationalUnit::class, 'organizational_unit_id');
    }

    public function cycle(): BelongsTo
    {
        return $this->belongsTo(PerformanceCycle::class, 'performance_cycle_id');
    }

    public function parent(): BelongsTo
    {
        return $this->belongsTo(self::class, 'parent_goal_id');
    }

    public function children(): HasMany
    {
        return $this->hasMany(self::class, 'parent_goal_id');
    }

    public function updates(): HasMany
    {
        return $this->hasMany(PerformanceGoalUpdate::class)->orderByDesc('id');
    }
}
