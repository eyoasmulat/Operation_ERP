<?php

namespace App\Models;

use App\Models\Concerns\HasPlainDates;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['project_id', 'milestone_id', 'title', 'description', 'due_date', 'status', 'accepted_at', 'accepted_by', 'progress_weight'])]
class ProjectDeliverable extends Model
{
    use HasPlainDates;

    public const PENDING = 'pending';

    public const DELIVERED = 'delivered';

    public const ACCEPTED = 'accepted';

    public const STATUSES = [self::PENDING, self::DELIVERED, self::ACCEPTED];

    protected function casts(): array
    {
        return [
            'accepted_at' => 'datetime',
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

    public function milestone(): BelongsTo
    {
        return $this->belongsTo(ProjectMilestone::class, 'milestone_id');
    }

    public function isOverdue(): bool
    {
        return $this->status !== self::ACCEPTED
            && $this->due_date !== null
            && $this->due_date->toDateString() < now()->toDateString();
    }
}
