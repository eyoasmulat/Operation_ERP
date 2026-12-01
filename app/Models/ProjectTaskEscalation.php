<?php

namespace App\Models;

use App\Models\Concerns\Audited;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class ProjectTaskEscalation extends Model
{
    use Audited;

    public const STATUS_SUBMITTED = 'submitted';

    public const STATUS_ACKNOWLEDGED = 'acknowledged';

    public const STATUS_RETURNED = 'returned';

    public const STATUS_RESOLVED = 'resolved';

    public const STATUS_WITHDRAWN = 'withdrawn';

    public const STATUSES = [
        self::STATUS_SUBMITTED => 'Waiting',
        self::STATUS_ACKNOWLEDGED => 'Monitoring',
        self::STATUS_RETURNED => 'Info Requested',
        self::STATUS_RESOLVED => 'Closed',
        self::STATUS_WITHDRAWN => 'Withdrawn',
    ];

    public const OPEN_STATUSES = [
        self::STATUS_SUBMITTED,
        self::STATUS_ACKNOWLEDGED,
    ];

    public const URGENCIES = [
        'normal' => 'Normal',
        'high' => 'High',
        'critical' => 'Critical',
    ];

    public const STALE_THRESHOLD_DAYS = 3;

    protected $fillable = [
        'escalation_number',
        'project_id',
        'task_id',
        'submitted_by',
        'curated_title',
        'summary',
        'urgency',
        'status',
        'is_pinned',
        'pinned_at',
        'reviewed_by',
        'reviewed_at',
        'review_note',
    ];

    protected function casts(): array
    {
        return [
            'is_pinned' => 'boolean',
            'pinned_at' => 'datetime',
            'reviewed_at' => 'datetime',
        ];
    }

    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class);
    }

    public function task(): BelongsTo
    {
        return $this->belongsTo(Task::class);
    }

    public function submitter(): BelongsTo
    {
        return $this->belongsTo(User::class, 'submitted_by');
    }

    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewed_by');
    }

    public function questions(): HasMany
    {
        return $this->hasMany(ProjectMonitoringQuestion::class, 'escalation_id')->orderBy('id');
    }

    public function isProjectLevel(): bool
    {
        return $this->task_id === null;
    }

    public function isEditableBySubmitter(): bool
    {
        return in_array($this->status, [self::STATUS_SUBMITTED, self::STATUS_RETURNED], true);
    }

    public function isReviewable(): bool
    {
        return in_array($this->status, [self::STATUS_SUBMITTED, self::STATUS_ACKNOWLEDGED], true);
    }

    /**
     * Number of whole days since the underlying task or project was last updated.
     */
    public function staleDays(): int
    {
        if (in_array($this->status, [self::STATUS_RESOLVED, self::STATUS_WITHDRAWN], true)) {
            return 0;
        }

        $target = $this->isProjectLevel()
            ? ($this->relationLoaded('project') ? $this->project : $this->project()->first())
            : ($this->relationLoaded('task') ? $this->task : $this->task()->first());

        if ($target === null || $target->updated_at === null) {
            return 0;
        }

        $closedStatuses = $this->isProjectLevel()
            ? (array) config('projects.statuses.closed', ['completed', 'cancelled'])
            : (array) config('tasks.statuses.closed', ['completed', 'cancelled']);

        if (in_array((string) $target->status, $closedStatuses, true)) {
            return 0;
        }

        return max(0, (int) $target->updated_at->diffInDays(now()));
    }

    public function isStale(): bool
    {
        return $this->staleDays() >= self::STALE_THRESHOLD_DAYS;
    }

    /**
     * @param  Builder<self>  $query
     * @return Builder<self>
     */
    public function scopeOpen(Builder $query): Builder
    {
        return $query->whereIn('status', self::OPEN_STATUSES);
    }
}
