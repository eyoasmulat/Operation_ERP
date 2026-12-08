<?php

namespace App\Models;

use App\Authorization\AccessControlled;
use App\Authorization\ScopedByAccess;
use App\Models\Concerns\Audited;
use App\Models\Concerns\HasPlainDates;
use App\Services\Tasks\TaskAccess;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

#[Fillable([
    'task_number', 'project_id', 'parent_task_id', 'milestone_id', 'deliverable_id', 'task_category_id', 'title', 'description',
    'organizational_unit_id', 'owner_user_id', 'assignee_user_id', 'reviewer_user_id', 'priority', 'status', 'progress_weight', 'weight_source',
    'estimated_hours', 'actual_duration_hours', 'expected_output', 'start_date', 'due_date', 'original_due_date', 'completed_at', 'delay_reason', 'created_by',
    'is_recurring', 'recurrence_pattern', 'recurrence_interval', 'recurrence_days_of_week', 'recurrence_ends_at', 'next_recurrence_date', 'last_recurrence_at', 'recurrence_parent_id',
])]
class Task extends Model implements AccessControlled
{
    use Audited;
    use HasFactory, HasPlainDates, ScopedByAccess;

    public const WEIGHT_SOURCE_CATEGORY = 'category';

    public const WEIGHT_SOURCE_MANUAL = 'manual';

    public const WEIGHT_SOURCE_DEFAULT = 'default';

    protected function casts(): array
    {
        return [
            'completed_at' => 'datetime',
            'progress_weight' => 'integer',
            'estimated_hours' => 'decimal:2',
            'actual_duration_hours' => 'decimal:2',
            'is_recurring' => 'boolean',
            'recurrence_interval' => 'integer',
            'recurrence_days_of_week' => 'array',
            'last_recurrence_at' => 'datetime',
        ];
    }

    protected function originalDueDate(): Attribute
    {
        return $this->plainDate();
    }

    protected function startDate(): Attribute
    {
        return $this->plainDate();
    }

    protected function dueDate(): Attribute
    {
        return $this->plainDate();
    }

    protected function recurrenceEndsAt(): Attribute
    {
        return $this->plainDate();
    }

    protected function nextRecurrenceDate(): Attribute
    {
        return $this->plainDate();
    }

    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class);
    }

    public function parentTask(): BelongsTo
    {
        return $this->belongsTo(self::class, 'parent_task_id');
    }

    public function subtasks(): HasMany
    {
        return $this->hasMany(self::class, 'parent_task_id')->orderBy('id');
    }

    public function milestone(): BelongsTo
    {
        return $this->belongsTo(ProjectMilestone::class, 'milestone_id');
    }

    public function deliverable(): BelongsTo
    {
        return $this->belongsTo(ProjectDeliverable::class, 'deliverable_id');
    }

    public function category(): BelongsTo
    {
        return $this->belongsTo(TaskCategory::class, 'task_category_id');
    }

    /**
     * Rollup of non-cancelled descendant leaf tasks: done weight, total weight, and leaf count.
     * For a leaf task, returns its own weight.
     *
     * @return array{done: int, total: int, leaf_count: int, is_parent: bool}
     */
    public function leafWeightRollup(): array
    {
        $cancelled = (string) config('tasks.statuses.cancelled', 'cancelled');
        $completed = (string) config('tasks.statuses.completed', 'completed');

        $directChildren = self::query()
            ->where('parent_task_id', $this->getKey())
            ->get(['id', 'status', 'progress_weight']);

        if ($directChildren->isEmpty()) {
            $ownWeight = max(1, (int) ($this->progress_weight ?? 1));
            $isCancelled = (string) $this->status === $cancelled;

            return [
                'done' => (! $isCancelled && (string) $this->status === $completed) ? $ownWeight : 0,
                'total' => $isCancelled ? 0 : $ownWeight,
                'leaf_count' => $isCancelled ? 0 : 1,
                'is_parent' => false,
            ];
        }

        $done = 0;
        $total = 0;
        $leafCount = 0;
        $frontier = $directChildren;

        while ($frontier->isNotEmpty()) {
            $ids = $frontier->pluck('id')->map(fn ($id) => (int) $id)->all();
            $nextChildren = self::query()
                ->whereIn('parent_task_id', $ids)
                ->get(['id', 'parent_task_id', 'status', 'progress_weight']);
            $parentsWithChildren = $nextChildren->pluck('parent_task_id')->map(fn ($id) => (int) $id)->unique()->all();

            foreach ($frontier as $node) {
                if (in_array((int) $node->id, $parentsWithChildren, true)) {
                    continue;
                }
                if ((string) $node->status === $cancelled) {
                    continue;
                }
                $w = max(1, (int) ($node->progress_weight ?? 1));
                $total += $w;
                $leafCount++;
                if ((string) $node->status === $completed) {
                    $done += $w;
                }
            }

            $frontier = $nextChildren;
        }

        return [
            'done' => $done,
            'total' => $total,
            'leaf_count' => $leafCount,
            'is_parent' => true,
        ];
    }

    public function organizationalUnit(): BelongsTo
    {
        return $this->belongsTo(OrganizationalUnit::class)->withTrashed();
    }

    public function owner(): BelongsTo
    {
        return $this->belongsTo(User::class, 'owner_user_id');
    }

    public function assignee(): BelongsTo
    {
        return $this->belongsTo(User::class, 'assignee_user_id');
    }

    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewer_user_id');
    }

    public function collaborators(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'task_collaborators')->withTimestamps();
    }

    public function comments(): HasMany
    {
        return $this->hasMany(TaskComment::class)->latest('id');
    }

    public function escalations(): HasMany
    {
        return $this->hasMany(ProjectTaskEscalation::class)->latest('id');
    }

    public function deadlineChanges(): HasMany
    {
        return $this->hasMany(TaskDeadlineChange::class)->latest('id');
    }

    public function checklistItems(): HasMany
    {
        return $this->hasMany(TaskChecklistItem::class)->orderBy('sort_order')->orderBy('id');
    }

    public function attachments(): HasMany
    {
        return $this->hasMany(TaskAttachment::class)->latest('id');
    }

    /** Tasks this one depends on. */
    public function dependencies(): HasMany
    {
        return $this->hasMany(TaskDependency::class);
    }

    /** Dependency rows where another task depends on this one. */
    public function dependents(): HasMany
    {
        return $this->hasMany(TaskDependency::class, 'depends_on_task_id');
    }

    public function statusHistory(): HasMany
    {
        return $this->hasMany(TaskStatusHistory::class)->latest('id');
    }

    public function recurringParent(): BelongsTo
    {
        return $this->belongsTo(self::class, 'recurrence_parent_id');
    }

    public function recurringInstances(): HasMany
    {
        return $this->hasMany(self::class, 'recurrence_parent_id')->orderByDesc('id');
    }

    public function isRecurringMaster(): bool
    {
        return (bool) $this->is_recurring && $this->recurrence_parent_id === null;
    }

    public function isRecurringInstance(): bool
    {
        return $this->recurrence_parent_id !== null;
    }

    public function isClosed(): bool
    {
        return in_array($this->status, Status::closedKeys('task', (array) config('tasks.statuses.closed', [])), true);
    }

    public function isOverdue(): bool
    {
        return ! $this->isClosed()
            && $this->due_date !== null
            && $this->due_date->toDateString() < now()->toDateString();
    }

    /**
     * Days late against the current approved deadline: for a finished task up to its completion date,
     * for an open one up to today. Null when it has no end yet (cancelled) and 0 when on time.
     */
    public function delayDays(): ?int
    {
        return $this->daysLateAgainst($this->due_date);
    }

    /** Same, but against the deadline the task was created with, so approved extensions stay visible. */
    public function delayDaysAgainstOriginal(): ?int
    {
        return $this->daysLateAgainst($this->original_due_date ?? $this->due_date);
    }

    private function daysLateAgainst(?Carbon $deadline): ?int
    {
        if ($deadline === null) {
            return null;
        }

        if ($this->completed_at !== null) {
            $end = $this->completed_at->copy()->startOfDay();
        } elseif ($this->isClosed()) {
            return null;
        } else {
            $end = now()->startOfDay();
        }

        return max(0, (int) $deadline->diffInDays($end, false));
    }

    public function isDueSoon(): bool
    {
        if ($this->isClosed() || $this->due_date === null || $this->isOverdue()) {
            return false;
        }

        return $this->due_date->toDateString() <= now()->addDays((int) config('tasks.due_soon_days', 3))->toDateString();
    }

    /**
     * Tasks this person may reach with the given permission (role data scope, shares, task and project
     * involvement), narrowed by the visibility of the project they belong to.
     *
     * @param  Builder<Task>  $query
     * @return Builder<Task>
     */
    public function scopeVisibleTo(Builder $query, User $user, string $permission = 'tasks.view'): Builder
    {
        return app(TaskAccess::class)->constrain($query, $user, $permission);
    }

    public function accessOwnerUserId(): ?int
    {
        return $this->assignee_user_id === null ? null : (int) $this->assignee_user_id;
    }

    public function accessOrganizationalUnitId(): ?int
    {
        return $this->organizational_unit_id === null ? null : (int) $this->organizational_unit_id;
    }

    public function accessScopes(): array
    {
        $id = $this->getKey() === null ? null : (int) $this->getKey();
        $project = $this->project_id === null ? null : (int) $this->project_id;

        return [
            'task' => $id,
            'task_owner' => $id,
            'task_reviewer' => $id,
            'task_collaborator' => $id,
            'task_project' => $project,
            'task_project_manager' => $project,
        ];
    }

    public static function accessColumns(): array
    {
        return [
            'owner' => 'assignee_user_id',
            'unit' => 'organizational_unit_id',
            'scopes' => [
                'task' => 'id',
                'task_owner' => 'id',
                'task_reviewer' => 'id',
                'task_collaborator' => 'id',
                'task_project' => 'project_id',
                'task_project_manager' => 'project_id',
            ],
        ];
    }
}
