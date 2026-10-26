<?php

namespace App\Models;

use App\Models\Concerns\Audited;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable(['employee_profile_id', 'performance_cycle_id', 'performance_review_id', 'title', 'status', 'summary', 'agreed_at', 'agreed_by', 'created_by'])]
class PerformanceDevelopmentPlan extends Model
{
    use Audited;

    public const STATUSES = ['draft', 'agreed', 'in_progress', 'completed', 'cancelled'];

    protected function casts(): array
    {
        return ['summary' => 'encrypted', 'agreed_at' => 'datetime'];
    }

    protected function auditExcept(): array
    {
        return ['summary'];
    }

    public function employee(): BelongsTo
    {
        return $this->belongsTo(EmployeeProfile::class, 'employee_profile_id')->withTrashed();
    }

    public function cycle(): BelongsTo
    {
        return $this->belongsTo(PerformanceCycle::class, 'performance_cycle_id');
    }

    public function items(): HasMany
    {
        return $this->hasMany(PerformanceDevelopmentItem::class)->orderBy('sort_order')->orderBy('id');
    }
}
