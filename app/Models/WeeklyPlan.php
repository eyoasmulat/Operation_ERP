<?php

namespace App\Models;

use App\Authorization\AccessControlled;
use App\Authorization\ScopedByAccess;
use App\Models\Concerns\Audited;
use App\Models\Concerns\HasPlainDates;
use App\Services\WeeklyPlans\WeeklyPlanAccess;
use Database\Factories\WeeklyPlanFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable([
    'plan_number', 'plan_scope', 'title', 'notes', 'expected_weekly_deliverables',
    'period_start', 'period_end', 'include_saturday',
    'organizational_unit_id', 'project_id', 'owner_user_id', 'reviewer_user_id',
    'capacity_hours_per_assignee', 'status', 'created_by', 'closed_at',
])]
class WeeklyPlan extends Model implements AccessControlled
{
    use Audited;

    /** @use HasFactory<WeeklyPlanFactory> */
    use HasFactory, HasPlainDates, ScopedByAccess;

    protected function casts(): array
    {
        return [
            'closed_at' => 'datetime',
            'capacity_hours_per_assignee' => 'decimal:2',
            'include_saturday' => 'boolean',
        ];
    }

    public function isEmployeePlan(): bool
    {
        return $this->plan_scope === 'employee';
    }

    public function isProjectPlan(): bool
    {
        return $this->plan_scope === 'project' || $this->project_id !== null;
    }

    public function isUnitPlan(): bool
    {
        return $this->plan_scope === 'unit' && $this->project_id === null;
    }

    /** Period has ended but the plan is still active (needs close). */
    public function isPastDueForClose(): bool
    {
        return $this->isActive()
            && $this->period_end !== null
            && $this->period_end->toDateString() < now()->toDateString();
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

    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewer_user_id');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function commitments(): HasMany
    {
        return $this->hasMany(WeeklyCommitment::class)->orderBy('sort_order')->orderBy('id');
    }

    public function statusHistory(): HasMany
    {
        return $this->hasMany(WeeklyPlanStatusHistory::class)->latest('id');
    }

    public function reports(): BelongsToMany
    {
        return $this->belongsToMany(WeeklyPlanReport::class, 'weekly_plan_report_plans');
    }

    public function isEditable(): bool
    {
        return in_array($this->status, (array) config('weekly_plans.statuses.editable', ['draft']), true);
    }

    public function isClosed(): bool
    {
        return in_array($this->status, (array) config('weekly_plans.statuses.closed', []), true);
    }

    public function isActive(): bool
    {
        return $this->status === 'active';
    }

    /**
     * @param  Builder<WeeklyPlan>  $query
     * @return Builder<WeeklyPlan>
     */
    public function scopeVisibleTo(Builder $query, User $user, string $permission = 'weekly_plans.view'): Builder
    {
        return app(WeeklyPlanAccess::class)->constrain($query, $user, $permission);
    }

    public function accessOwnerUserId(): ?int
    {
        return $this->owner_user_id === null ? null : (int) $this->owner_user_id;
    }

    public function accessOrganizationalUnitId(): ?int
    {
        return $this->organizational_unit_id === null ? null : (int) $this->organizational_unit_id;
    }

    public function accessScopes(): array
    {
        $id = $this->getKey() === null ? null : (int) $this->getKey();
        $project = $this->project_id === null ? null : (int) $this->project_id;

        return [
            'weekly_plan' => $id,
            'weekly_plan_reviewer' => $id,
            'weekly_plan_assignee' => $id,
            'weekly_plan_project' => $project,
            'weekly_plan_project_manager' => $project,
        ];
    }

    public static function accessColumns(): array
    {
        return [
            'owner' => 'owner_user_id',
            'unit' => 'organizational_unit_id',
            'scopes' => [
                'weekly_plan' => 'id',
                'weekly_plan_reviewer' => 'id',
                'weekly_plan_assignee' => 'id',
                'weekly_plan_project' => 'project_id',
                'weekly_plan_project_manager' => 'project_id',
            ],
        ];
    }
}
