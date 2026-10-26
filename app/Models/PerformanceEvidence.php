<?php

namespace App\Models;

use App\Models\Concerns\Audited;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Approved work attached to a review, stored as a snapshot so it survives later edits of the work itself. */
#[Fillable(['performance_review_id', 'performance_goal_id', 'source_type', 'source_id', 'snapshot', 'note', 'added_by'])]
class PerformanceEvidence extends Model
{
    use Audited;

    protected $table = 'performance_evidence';

    protected function casts(): array
    {
        return ['snapshot' => 'encrypted:array', 'note' => 'encrypted'];
    }

    protected function auditExcept(): array
    {
        return ['snapshot', 'note'];
    }

    public function review(): BelongsTo
    {
        return $this->belongsTo(PerformanceReview::class, 'performance_review_id');
    }

    public function goal(): BelongsTo
    {
        return $this->belongsTo(PerformanceGoal::class, 'performance_goal_id');
    }
}
