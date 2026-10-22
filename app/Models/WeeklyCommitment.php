<?php

namespace App\Models;

use App\Models\Concerns\HasPlainDates;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable([
    'weekly_plan_id', 'title', 'description', 'expected_output', 'assignee_user_id', 'priority', 'due_date',
    'task_id', 'project_deliverable_id', 'requires_evidence', 'status',
    'submission_notes', 'submitted_at', 'submitted_by',
    'review_notes', 'reviewed_at', 'reviewed_by',
    'variance_reason', 'carried_from_commitment_id', 'sort_order',
])]
class WeeklyCommitment extends Model
{
    use HasPlainDates;

    protected function casts(): array
    {
        return [
            'requires_evidence' => 'boolean',
            'submitted_at' => 'datetime',
            'reviewed_at' => 'datetime',
        ];
    }

    protected function dueDate(): Attribute
    {
        return $this->plainDate();
    }

    public function plan(): BelongsTo
    {
        return $this->belongsTo(WeeklyPlan::class, 'weekly_plan_id');
    }

    public function assignee(): BelongsTo
    {
        return $this->belongsTo(User::class, 'assignee_user_id');
    }

    public function task(): BelongsTo
    {
        return $this->belongsTo(Task::class);
    }

    public function deliverable(): BelongsTo
    {
        return $this->belongsTo(ProjectDeliverable::class, 'project_deliverable_id');
    }

    public function submitter(): BelongsTo
    {
        return $this->belongsTo(User::class, 'submitted_by');
    }

    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewed_by');
    }

    public function carriedFrom(): BelongsTo
    {
        return $this->belongsTo(self::class, 'carried_from_commitment_id');
    }

    public function evidence(): HasMany
    {
        return $this->hasMany(WeeklyCommitmentEvidence::class)->latest('id');
    }

    public function isTerminal(): bool
    {
        return in_array($this->status, (array) config('weekly_plans.commitment_terminal', []), true);
    }

    public function isOverdue(): bool
    {
        return ! $this->isTerminal()
            && $this->due_date !== null
            && $this->due_date->toDateString() < now()->toDateString();
    }
}
