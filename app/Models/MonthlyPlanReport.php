<?php

namespace App\Models;

use App\Models\Concerns\HasPlainDates;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

#[Fillable([
    'report_number', 'period_start', 'period_end', 'organizational_unit_id', 'project_id',
    'owner_user_id', 'submitted_by', 'reviewer_user_id', 'status', 'summary', 'metrics_snapshot',
    'submitted_at', 'reviewed_at', 'review_notes',
])]
class MonthlyPlanReport extends Model
{
    use HasPlainDates;

    protected function casts(): array
    {
        return [
            'metrics_snapshot' => 'array',
            'submitted_at' => 'datetime',
            'reviewed_at' => 'datetime',
        ];
    }

    protected function periodStart(): Attribute
    {
        return $this->plainDate();
    }

    protected function periodEnd(): Attribute
    {
        return $this->plainDate();
    }

    public function organizationalUnit(): BelongsTo
    {
        return $this->belongsTo(OrganizationalUnit::class)->withTrashed();
    }

    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class);
    }

    public function owner(): BelongsTo
    {
        return $this->belongsTo(User::class, 'owner_user_id');
    }

    public function submitter(): BelongsTo
    {
        return $this->belongsTo(User::class, 'submitted_by');
    }

    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewer_user_id');
    }

    public function plans(): BelongsToMany
    {
        return $this->belongsToMany(MonthlyPlan::class, 'monthly_plan_report_plans');
    }

    public function isDraft(): bool
    {
        return $this->status === 'draft';
    }
}
