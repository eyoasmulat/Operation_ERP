<?php

namespace App\Models;

use App\Models\Concerns\Audited;
use App\Models\Concerns\HasPlainDates;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** A review period managed as one object: dates, who takes part, which criteria apply. */
#[Fillable(['name', 'period_start', 'period_end', 'self_assessment_due', 'manager_due', 'approval_due', 'requires_self_assessment', 'status', 'scope_type', 'opened_at', 'closed_at', 'created_by'])]
class PerformanceCycle extends Model
{
    use Audited;
    use HasPlainDates;

    public const DRAFT = 'draft';

    public const OPEN = 'open';

    public const CLOSED = 'closed';

    public const SCOPES = ['all', 'units', 'employees'];

    protected function casts(): array
    {
        return ['requires_self_assessment' => 'boolean', 'opened_at' => 'datetime', 'closed_at' => 'datetime'];
    }

    protected function periodStart(): Attribute
    {
        return $this->plainDate();
    }

    protected function periodEnd(): Attribute
    {
        return $this->plainDate();
    }

    protected function selfAssessmentDue(): Attribute
    {
        return $this->plainDate();
    }

    protected function managerDue(): Attribute
    {
        return $this->plainDate();
    }

    protected function approvalDue(): Attribute
    {
        return $this->plainDate();
    }

    public function reviews(): HasMany
    {
        return $this->hasMany(PerformanceReview::class);
    }

    public function participants(): HasMany
    {
        return $this->hasMany(PerformanceCycleParticipant::class);
    }

    public function criteria(): BelongsToMany
    {
        return $this->belongsToMany(PerformanceCriterion::class, 'performance_cycle_criteria')->orderBy('sort_order');
    }
}
