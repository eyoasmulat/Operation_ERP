<?php

namespace App\Models;

use App\Models\Concerns\Audited;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['performance_review_id', 'performance_criterion_id', 'kind', 'rating', 'comment'])]
class PerformanceRating extends Model
{
    use Audited;

    public const MANAGER = 'manager';

    public const SELF = 'self';

    protected function casts(): array
    {
        return ['rating' => 'integer', 'comment' => 'encrypted'];
    }

    protected function auditExcept(): array
    {
        return ['comment'];
    }

    public function review(): BelongsTo
    {
        return $this->belongsTo(PerformanceReview::class, 'performance_review_id');
    }

    public function criterion(): BelongsTo
    {
        return $this->belongsTo(PerformanceCriterion::class, 'performance_criterion_id');
    }
}
