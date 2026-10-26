<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** One progress report on a goal. Append-only (database trigger). */
#[Fillable(['performance_goal_id', 'value', 'note', 'evidence_type', 'evidence_id', 'created_by'])]
class PerformanceGoalUpdate extends Model
{
    public const UPDATED_AT = null;

    protected function casts(): array
    {
        return ['value' => 'decimal:2', 'note' => 'encrypted'];
    }

    public function goal(): BelongsTo
    {
        return $this->belongsTo(PerformanceGoal::class, 'performance_goal_id');
    }

    public function author(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}
