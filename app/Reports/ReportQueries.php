<?php

namespace App\Reports;

use App\Authorization\AccessResolver;
use App\Models\EmployeeProfile;
use App\Models\Lead;
use App\Models\Meeting;
use App\Models\Opportunity;
use App\Models\Project;
use App\Models\Task;
use App\Models\Ticket;
use App\Models\WeeklyPlan;
use Illuminate\Database\Eloquent\Builder as EloquentBuilder;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/**
 * The single place where reports obtain data.
 *
 * Every method returns a query builder that can only reach the records the signed-in person
 * is allowed to see (the same rules as the module's own lists), narrowed by the report's
 * unit / project / person filters. Reports never query a module table directly.
 *
 * Visibility is applied as `whereIn(<table>.id, <visible ids subquery>)`, so each call returns a plain
 * query builder over the table with predictable, fully-qualified column names.
 */
final class ReportQueries
{
    /** @var array<string, EloquentBuilder<*>> */
    private array $ids = [];

    public function __construct(private readonly ReportContext $ctx) {}

    public function tasks(): Builder
    {
        $query = DB::table('tasks')->whereIn('tasks.id', $this->ids(Task::class, 'tasks.view'));

        return $this->narrow($query, 'tasks.organizational_unit_id', 'tasks.project_id', 'tasks.assignee_user_id');
    }

    /** Active (not archived) projects. */
    public function projects(): Builder
    {
        $query = DB::table('projects')
            ->whereNull('projects.archived_at')
            ->whereIn('projects.id', $this->ids(Project::class, 'projects.view'));

        if ($this->ctx->unitIds !== null) {
            $query->whereIn('projects.organizational_unit_id', $this->ctx->unitIds);
        }

        if ($this->ctx->projectId !== null) {
            $query->where('projects.id', $this->ctx->projectId);
        }

        if ($this->ctx->userId !== null) {
            $user = $this->ctx->userId;
            $query->where(fn (Builder $q) => $q->where('projects.owner_user_id', $user)->orWhere('projects.lead_user_id', $user));
        }

        return $query;
    }

    public function milestones(): Builder
    {
        return DB::table('project_milestones')
            ->whereIn('project_milestones.project_id', $this->projects()->select('projects.id'));
    }

    public function deliverables(): Builder
    {
        return DB::table('project_deliverables')
            ->whereIn('project_deliverables.project_id', $this->projects()->select('projects.id'));
    }

    public function risks(): Builder
    {
        return DB::table('project_risks')
            ->whereNull('project_risks.deleted_at')
            ->whereIn('project_risks.project_id', $this->projects()->select('projects.id'));
    }

    public function scopeChanges(): Builder
    {
        return DB::table('project_scope_changes')
            ->whereIn('project_scope_changes.project_id', $this->projects()->select('projects.id'));
    }

    public function tickets(): Builder
    {
        $query = DB::table('tickets')->whereIn('tickets.id', $this->ids(Ticket::class, 'tickets.view'));

        return $this->narrow($query, 'tickets.organizational_unit_id', 'tickets.project_id', 'tickets.owner_user_id');
    }

    /** Weekly commitments, joined with their plan (columns must be qualified by the caller). */
    public function commitments(): Builder
    {
        $query = DB::table('weekly_commitments')
            ->join('weekly_plans', 'weekly_plans.id', '=', 'weekly_commitments.weekly_plan_id')
            ->whereIn('weekly_plans.id', $this->ids(WeeklyPlan::class, 'weekly_plans.view'));

        return $this->narrow($query, 'weekly_plans.organizational_unit_id', 'weekly_plans.project_id', 'weekly_commitments.assignee_user_id');
    }

    public function meetings(): Builder
    {
        $query = DB::table('meetings')->whereIn('meetings.id', $this->ids(Meeting::class, 'meetings.view'));

        return $this->narrow($query, 'meetings.organizational_unit_id', 'meetings.project_id', 'meetings.organizer_user_id');
    }

    /** Meeting action items, joined with their meeting. */
    public function actionItems(): Builder
    {
        $query = DB::table('meeting_action_items')
            ->join('meetings', 'meetings.id', '=', 'meeting_action_items.meeting_id')
            ->whereIn('meetings.id', $this->ids(Meeting::class, 'meetings.view'));

        return $this->narrow($query, 'meetings.organizational_unit_id', 'meetings.project_id', 'meeting_action_items.owner_user_id');
    }

    /** Employee records the person may see with the given permission (default: employees.view). */
    public function employees(string $permission = 'employees.view'): Builder
    {
        return DB::table('employee_profiles')
            ->whereNull('employee_profiles.deleted_at')
            ->whereIn('employee_profiles.id', $this->employeeIds($permission));
    }

    /** @return EloquentBuilder<EmployeeProfile> */
    public function employeeIds(string $permission = 'employees.view'): EloquentBuilder
    {
        $query = $this->ids(EmployeeProfile::class, $permission, true);

        if ($this->ctx->unitIds !== null) {
            $query->whereIn('employee_profiles.organizational_unit_id', $this->ctx->unitIds);
        }

        if ($this->ctx->userId !== null) {
            $query->where('employee_profiles.user_id', $this->ctx->userId);
        }

        return $query;
    }

    public function leave(): Builder
    {
        return DB::table('leave_requests')
            ->whereIn('leave_requests.employee_profile_id', $this->employeeIds('leave.view'));
    }

    public function attendance(): Builder
    {
        return DB::table('attendance_records')
            ->whereIn('attendance_records.employee_profile_id', $this->employeeIds('attendance.view'));
    }

    public function opportunities(): Builder
    {
        $query = DB::table('opportunities')
            ->whereNull('opportunities.deleted_at')
            ->whereIn('opportunities.id', $this->ids(Opportunity::class, 'crm_opportunities.view'));

        return $this->narrowOwner($query, 'opportunities');
    }

    public function leads(): Builder
    {
        $query = DB::table('leads')
            ->whereNull('leads.deleted_at')
            ->whereIn('leads.id', $this->ids(Lead::class, 'crm_leads.view'));

        return $this->narrowOwner($query, 'leads');
    }

    /** Records of $model the person may see, as a subquery selecting only the key. */
    private function ids(string $model, string $permission, bool $permissionOnly = false): EloquentBuilder
    {
        $key = $model.'|'.$permission.'|'.(int) $permissionOnly;

        if (! isset($this->ids[$key])) {
            $instance = new $model;
            $query = $model::query();

            if (! $permissionOnly && method_exists($instance, 'scopeVisibleTo')) {
                // The module's own list rules (data scope, shares, membership, project visibility).
                $query->visibleTo($this->ctx->user);
            } else {
                $query = app(AccessResolver::class)->constrain($query, $this->ctx->user, $permission);
            }

            $this->ids[$key] = $query->select($instance->getQualifiedKeyName());
        }

        return clone $this->ids[$key];
    }

    private function narrow(Builder $query, ?string $unit, ?string $project, ?string $user): Builder
    {
        if ($unit !== null && $this->ctx->unitIds !== null) {
            $query->whereIn($unit, $this->ctx->unitIds);
        }

        if ($project !== null && $this->ctx->projectId !== null) {
            $query->where($project, $this->ctx->projectId);
        }

        if ($user !== null && $this->ctx->userId !== null) {
            $query->where($user, $this->ctx->userId);
        }

        return $query;
    }

    private function narrowOwner(Builder $query, string $table): Builder
    {
        if ($this->ctx->userId !== null) {
            $user = $this->ctx->userId;
            $query->where(fn (Builder $q) => $q->where("{$table}.owner_id", $user)->orWhere("{$table}.assigned_to_id", $user));
        }

        return $query;
    }
}
