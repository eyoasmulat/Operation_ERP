<?php

namespace App\Models;

use App\Authorization\AccessControlled;
use App\Authorization\ScopedByAccess;
use App\Models\Concerns\Audited;
use App\Models\Concerns\HasPlainDates;
use App\Services\Projects\ProjectAccess;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable([
    'project_number', 'name', 'description', 'business_objective', 'organizational_unit_id',
    'owner_user_id', 'lead_user_id', 'start_date', 'planned_end_date', 'original_planned_end_date', 'actual_end_date',
    'priority', 'status', 'visibility', 'reporting_frequency', 'reporting_requirements',
    'created_by', 'archived_at', 'archived_by',
])]
class Project extends Model implements AccessControlled
{
    use Audited;
    use HasFactory, HasPlainDates, ScopedByAccess;

    public const VISIBILITY_UNIT = 'unit';

    public const VISIBILITY_RESTRICTED = 'restricted';

    protected function casts(): array
    {
        return ['archived_at' => 'datetime'];
    }

    protected function startDate(): Attribute
    {
        return $this->plainDate();
    }

    protected function plannedEndDate(): Attribute
    {
        return $this->plainDate();
    }

    protected function originalPlannedEndDate(): Attribute
    {
        return $this->plainDate();
    }

    protected function actualEndDate(): Attribute
    {
        return $this->plainDate();
    }

    public function organizationalUnit(): BelongsTo
    {
        return $this->belongsTo(OrganizationalUnit::class)->withTrashed();
    }

    public function owner(): BelongsTo
    {
        return $this->belongsTo(User::class, 'owner_user_id');
    }

    public function lead(): BelongsTo
    {
        return $this->belongsTo(User::class, 'lead_user_id');
    }

    public function members(): HasMany
    {
        return $this->hasMany(ProjectMember::class);
    }

    public function participatingOrganizations(): HasMany
    {
        return $this->hasMany(ProjectOrganization::class);
    }

    public function risks(): HasMany
    {
        return $this->hasMany(ProjectRisk::class)->latest('id');
    }

    public function scopeChanges(): HasMany
    {
        return $this->hasMany(ProjectScopeChange::class)->latest('id');
    }

    public function milestones(): HasMany
    {
        return $this->hasMany(ProjectMilestone::class)->orderBy('sort_order')->orderBy('id');
    }

    public function deliverables(): HasMany
    {
        return $this->hasMany(ProjectDeliverable::class)->orderBy('id');
    }

    /** Projects this one depends on. */
    public function dependencies(): HasMany
    {
        return $this->hasMany(ProjectDependency::class);
    }

    /** Dependency rows where another project depends on this one. */
    public function dependents(): HasMany
    {
        return $this->hasMany(ProjectDependency::class, 'depends_on_project_id');
    }

    public function tasks(): HasMany
    {
        return $this->hasMany(Task::class);
    }

    public function taskEscalations(): HasMany
    {
        return $this->hasMany(ProjectTaskEscalation::class)->latest('id');
    }

    public function documents(): HasMany
    {
        return $this->hasMany(ProjectDocument::class)->latest('id');
    }

    public function statusHistory(): HasMany
    {
        return $this->hasMany(ProjectStatusHistory::class)->latest('id');
    }

    public function isArchived(): bool
    {
        return $this->archived_at !== null;
    }

    /** Completed or cancelled: planning data is read-only. */
    public function isClosed(): bool
    {
        return in_array($this->status, Status::closedKeys('project', (array) config('projects.statuses.closed', [])), true);
    }

    public function isOverdue(): bool
    {
        return ! $this->isClosed()
            && $this->planned_end_date !== null
            && $this->planned_end_date->toDateString() < now()->toDateString();
    }

    /**
     * Counts and weights that the progress rules (ProjectProgress) are computed from, in one query
     * (so project lists never load every milestone, deliverable and task).
     *
     * Cancelled items drop out. Only leaf tasks count: a task that has subtasks is a summary of
     * them and is not completable until they are closed, so counting it too would count the work twice.
     *
     * @param  Builder<Project>  $query
     * @return Builder<Project>
     */
    public function scopeWithProgressCounts(Builder $query): Builder
    {
        $milestoneOpen = fn (Builder $q) => $q->where('status', '!=', ProjectMilestone::CANCELLED);
        $milestoneDone = fn (Builder $q) => $q->where('status', ProjectMilestone::COMPLETED);
        $deliverableDone = fn (Builder $q) => $q->where('status', ProjectDeliverable::ACCEPTED);
        $taskOpen = fn (Builder $q) => $q->doesntHave('subtasks')->where('status', '!=', config('tasks.statuses.cancelled'));
        $taskDone = fn (Builder $q) => $q->doesntHave('subtasks')->where('status', config('tasks.statuses.completed'));

        return $query
            ->withCount([
                'milestones as milestones_total' => $milestoneOpen,
                'milestones as milestones_done' => $milestoneDone,
                'deliverables as deliverables_total',
                'deliverables as deliverables_done' => $deliverableDone,
                'tasks as tasks_total' => $taskOpen,
                'tasks as tasks_done' => $taskDone,
            ])
            ->withSum([
                'milestones as milestones_weight_total' => $milestoneOpen,
                'milestones as milestones_weight_done' => $milestoneDone,
                'deliverables as deliverables_weight_total' => fn (Builder $q) => $q,
                'deliverables as deliverables_weight_done' => $deliverableDone,
                'tasks as tasks_weight_total' => $taskOpen,
                'tasks as tasks_weight_done' => $taskDone,
            ], 'progress_weight');
    }

    /**
     * Projects this person may reach with the given permission: the role's data scope, shares and
     * project involvement (AccessResolver), narrowed by each project's own visibility setting.
     *
     * @param  Builder<Project>  $query
     * @return Builder<Project>
     */
    public function scopeVisibleTo(Builder $query, User $user, string $permission = 'projects.view'): Builder
    {
        return app(ProjectAccess::class)->constrain($query, $user, $permission);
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

        return ['project' => $id, 'project_manager' => $id];
    }

    public static function accessColumns(): array
    {
        return [
            'owner' => 'owner_user_id',
            'unit' => 'organizational_unit_id',
            'scopes' => ['project' => 'id', 'project_manager' => 'id'],
        ];
    }
}
