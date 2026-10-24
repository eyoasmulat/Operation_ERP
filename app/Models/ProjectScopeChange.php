<?php

namespace App\Models;

use App\Models\Concerns\HasPlainDates;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable([
    'project_id', 'title', 'description', 'status', 'business_justification', 'requested_by', 'decided_by',
    'decision_note', 'decided_at', 'requested_planned_end_date', 'schedule_impact', 'budget_impact',
    'deliverable_impact', 'milestone_impact', 'resource_impact', 'risk_impact', 'applied_at',
])]
class ProjectScopeChange extends Model
{
    use HasPlainDates;

    public const PENDING = 'pending';

    public const APPROVED = 'approved';

    public const REJECTED = 'rejected';

    public const WITHDRAWN = 'withdrawn';

    /** The structured impact assessment, in the order the form shows it. */
    public const IMPACTS = [
        'schedule_impact' => 'Schedule',
        'budget_impact' => 'Budget',
        'deliverable_impact' => 'Deliverables',
        'milestone_impact' => 'Milestones',
        'resource_impact' => 'Resources',
        'risk_impact' => 'Risk',
    ];

    protected function casts(): array
    {
        return ['decided_at' => 'datetime', 'applied_at' => 'datetime'];
    }

    protected function requestedPlannedEndDate(): Attribute
    {
        return $this->plainDate();
    }

    public function isPending(): bool
    {
        return $this->status === self::PENDING;
    }

    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class);
    }

    public function requester(): BelongsTo
    {
        return $this->belongsTo(User::class, 'requested_by');
    }

    public function decider(): BelongsTo
    {
        return $this->belongsTo(User::class, 'decided_by');
    }
}
