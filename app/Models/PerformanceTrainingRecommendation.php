<?php

namespace App\Models;

use App\Models\Concerns\Audited;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['employee_profile_id', 'performance_review_id', 'performance_development_item_id', 'title', 'provider', 'rationale', 'priority', 'status', 'recommended_by', 'decided_at', 'completed_on', 'employee_training_record_id'])]
class PerformanceTrainingRecommendation extends Model
{
    use Audited;

    public const PRIORITIES = ['low', 'medium', 'high'];

    public const STATUSES = ['recommended', 'accepted', 'declined', 'completed'];

    protected function casts(): array
    {
        return ['rationale' => 'encrypted', 'decided_at' => 'datetime', 'completed_on' => 'date'];
    }

    protected function auditExcept(): array
    {
        return ['rationale'];
    }

    public function employee(): BelongsTo
    {
        return $this->belongsTo(EmployeeProfile::class, 'employee_profile_id')->withTrashed();
    }

    public function trainingRecord(): BelongsTo
    {
        return $this->belongsTo(EmployeeTrainingRecord::class, 'employee_training_record_id');
    }

    public function item(): BelongsTo
    {
        return $this->belongsTo(PerformanceDevelopmentItem::class, 'performance_development_item_id');
    }
}
