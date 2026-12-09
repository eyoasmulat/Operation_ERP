<?php

namespace App\Models;

use App\Models\Concerns\Audited;
use App\Models\Concerns\HasPlainDates;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable(['project_id', 'title', 'description', 'due_date', 'status', 'completed_at', 'sort_order', 'progress_weight'])]
class ProjectMilestone extends Model
{
    use Audited;
    use HasPlainDates;

    public const PENDING = 'pending';

    public const IN_PROGRESS = 'in_progress';

    public const COMPLETED = 'completed';

    public const CANCELLED = 'cancelled';

    public const STATUSES = [self::PENDING, self::IN_PROGRESS, self::COMPLETED, self::CANCELLED];

    protected function casts(): array
    {
        return [
            'completed_at' => 'datetime',
            'progress_weight' => 'integer',
        ];
    }

    protected function dueDate(): Attribute
    {
        return $this->plainDate();
    }

    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class);
    }

    public function deliverables(): HasMany
    {
        return $this->hasMany(ProjectDeliverable::class, 'milestone_id');
    }

    /** Still open (not completed, not cancelled). */
    public function isOpen(): bool
    {
        return in_array($this->status, [self::PENDING, self::IN_PROGRESS], true);
    }

    public function isOverdue(): bool
    {
        return $this->isOpen()
            && $this->due_date !== null
            && $this->due_date->toDateString() < now()->toDateString();
    }
}
