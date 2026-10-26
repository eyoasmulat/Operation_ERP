<?php

namespace App\Models;

use App\Models\Concerns\Audited;
use App\Models\Concerns\HasPlainDates;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['performance_development_plan_id', 'area', 'action', 'item_type', 'target_date', 'status', 'notes', 'completed_at', 'sort_order'])]
class PerformanceDevelopmentItem extends Model
{
    use Audited;
    use HasPlainDates;

    public const TYPES = ['training', 'mentoring', 'stretch', 'certification', 'course'];

    public const STATUSES = ['planned', 'in_progress', 'done', 'dropped'];

    protected function casts(): array
    {
        return ['notes' => 'encrypted', 'completed_at' => 'datetime'];
    }

    protected function auditExcept(): array
    {
        return ['notes'];
    }

    protected function targetDate(): Attribute
    {
        return $this->plainDate();
    }

    public function plan(): BelongsTo
    {
        return $this->belongsTo(PerformanceDevelopmentPlan::class, 'performance_development_plan_id');
    }
}
