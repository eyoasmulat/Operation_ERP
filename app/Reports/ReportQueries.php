<?php

namespace App\Reports;

use App\Authorization\AccessResolver;
use App\Models\Activity;
use App\Models\BusinessDocument;
use App\Models\Campaign;
use App\Models\ContractedService;
use App\Models\CrmSchool;
use App\Models\Customer;
use App\Models\EmployeeProfile;
use App\Models\Lead;
use App\Models\Meeting;
use App\Models\Opportunity;
use App\Models\Project;
use App\Models\Task;
use App\Models\Ticket;
use App\Models\Timesheet;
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

    public function __construct(private readonly ReportContext $ctx)
    {
    }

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
            $query->where(fn(Builder $q) => $q->where('projects.owner_user_id', $user)->orWhere('projects.lead_user_id', $user));
        }

        return $query;
    }

    public function milestones(): Builder
    {
        $query = DB::table('project_milestones')
            ->whereIn('project_milestones.project_id', $this->projects()->select('projects.id'));

        if ($this->ctx->milestoneStatus !== null) {
            $query->where('project_milestones.status', $this->ctx->milestoneStatus);
        }

        return $query;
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

        if ($this->ctx->ticketPriority !== null) {
            $query->where('tickets.priority', $this->ctx->ticketPriority);
        }

        if ($this->ctx->ticketStatus !== null) {
            $query->where('tickets.status', $this->ctx->ticketStatus);
        }

        if ($this->ctx->ticketCategoryId !== null) {
            $query->where('tickets.ticket_category_id', $this->ctx->ticketCategoryId);
        }

        if ($this->ctx->ticketWorkflowArea !== null) {
            $query->where('tickets.workflow_area', $this->ctx->ticketWorkflowArea);
        }

        return $this->narrow($query, 'tickets.organizational_unit_id', 'tickets.project_id', 'tickets.owner_user_id');
    }

    /** Weekly commitments, joined with their plan (columns must be qualified by the caller). */
    public function commitments(): Builder
    {
        $query = DB::table('weekly_commitments')
            ->join('weekly_plans', 'weekly_plans.id', '=', 'weekly_commitments.weekly_plan_id')
            ->whereIn('weekly_plans.id', $this->ids(WeeklyPlan::class, 'weekly_plans.view'));

        if ($this->ctx->commitmentStatus !== null) {
            $query->where('weekly_commitments.status', $this->ctx->commitmentStatus);
        }

        if ($this->ctx->carryOverStatus !== null) {
            $carriedStatuses = Support::commitmentCarried();
            if ($this->ctx->carryOverStatus === 'carried') {
                $query->where(function ($w) use ($carriedStatuses) {
                    $w->whereIn('weekly_commitments.status', $carriedStatuses)
                        ->orWhereNotNull('weekly_commitments.carried_to_commitment_id')
                        ->orWhereNotNull('weekly_commitments.carried_from_commitment_id');
                });
            } elseif ($this->ctx->carryOverStatus === 'chronic') {
                $query->whereNotNull('weekly_commitments.carried_from_commitment_id');
            } elseif ($this->ctx->carryOverStatus === 'not_carried') {
                $query->whereNotIn('weekly_commitments.status', $carriedStatuses)
                    ->whereNull('weekly_commitments.carried_to_commitment_id')
                    ->whereNull('weekly_commitments.carried_from_commitment_id');
            }
        }

        return $this->narrow($query, 'weekly_plans.organizational_unit_id', 'weekly_plans.project_id', 'weekly_commitments.assignee_user_id');
    }

    public function meetings(): Builder
    {
        $query = DB::table('meetings')->whereIn('meetings.id', $this->ids(Meeting::class, 'meetings.view'));

        if ($this->ctx->unitIds !== null) {
            $query->whereIn('meetings.organizational_unit_id', $this->ctx->unitIds);
        }

        if ($this->ctx->projectId !== null) {
            $query->where('meetings.project_id', $this->ctx->projectId);
        }

        if ($this->ctx->userId !== null) {
            $uid = $this->ctx->userId;
            $query->where(function ($w) use ($uid) {
                $w->where('meetings.organizer_user_id', $uid)
                    ->orWhereExists(function ($sub) use ($uid) {
                        $sub->select(DB::raw(1))
                            ->from('meeting_participants')
                            ->whereColumn('meeting_participants.meeting_id', 'meetings.id')
                            ->where('meeting_participants.user_id', $uid);
                    });
            });
        }

        if ($this->ctx->meetingStatus !== null) {
            $query->where('meetings.status', $this->ctx->meetingStatus);
        }

        if ($this->ctx->meetingType !== null) {
            if ($this->ctx->meetingType === 'project') {
                $query->whereNotNull('meetings.project_id');
            } elseif ($this->ctx->meetingType === 'department') {
                $query->whereNotNull('meetings.organizational_unit_id');
            } elseif ($this->ctx->meetingType === 'crm') {
                $query->where(function ($crm) {
                    $crm->whereNotNull('meetings.crm_context_type')
                        ->orWhereNotNull('meetings.lead_id')
                        ->orWhereNotNull('meetings.organization_id')
                        ->orWhereNotNull('meetings.customer_id');
                });
            }
        }

        return $query;
    }

    /** Meeting action items, joined with their meeting. */
    public function actionItems(): Builder
    {
        $query = DB::table('meeting_action_items')
            ->join('meetings', 'meetings.id', '=', 'meeting_action_items.meeting_id')
            ->whereIn('meetings.id', $this->ids(Meeting::class, 'meetings.view'));

        if ($this->ctx->unitIds !== null) {
            $query->whereIn('meetings.organizational_unit_id', $this->ctx->unitIds);
        }

        if ($this->ctx->projectId !== null) {
            $query->where('meetings.project_id', $this->ctx->projectId);
        }

        if ($this->ctx->userId !== null) {
            $query->where('meeting_action_items.owner_user_id', $this->ctx->userId);
        }

        if ($this->ctx->meetingStatus !== null) {
            $query->where('meetings.status', $this->ctx->meetingStatus);
        }

        if ($this->ctx->actionItemStatus !== null) {
            $closed = Support::actionClosed();
            $today = $this->ctx->todayDate();
            if ($this->ctx->actionItemStatus === 'open') {
                $query->where('meeting_action_items.status', 'open');
            } elseif ($this->ctx->actionItemStatus === 'in_progress') {
                $query->where('meeting_action_items.status', 'in_progress');
            } elseif ($this->ctx->actionItemStatus === 'done') {
                $query->whereIn('meeting_action_items.status', ['done', 'completed']);
            } elseif ($this->ctx->actionItemStatus === 'overdue') {
                $query->whereNotIn('meeting_action_items.status', $closed)
                    ->whereNotNull('meeting_action_items.due_date')
                    ->where('meeting_action_items.due_date', '<', $today);
            }
        }

        return $query;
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

    public function activities(): Builder
    {
        $query = DB::table('activities')
            ->whereNull('activities.deleted_at')
            ->whereIn('activities.id', $this->ids(Activity::class, 'crm_activities.view'));

        return $this->narrowOwner($query, 'activities');
    }

    public function timesheets(): Builder
    {
        $query = DB::table('timesheets')
            ->whereIn('timesheets.id', $this->ids(Timesheet::class, 'timesheets.view'));

        if ($this->ctx->projectId !== null) {
            $query->whereExists(function ($sub) {
                $sub->selectRaw(1)
                    ->from('time_entries')
                    ->whereColumn('time_entries.timesheet_id', 'timesheets.id')
                    ->where('time_entries.project_id', $this->ctx->projectId);
            });
        }

        return $this->narrow($query, 'timesheets.organizational_unit_id', null, 'timesheets.user_id');
    }

    public function timeEntries(): Builder
    {
        $query = DB::table('time_entries')
            ->join('timesheets', 'timesheets.id', '=', 'time_entries.timesheet_id')
            ->whereIn('timesheets.id', $this->ids(Timesheet::class, 'timesheets.view'));

        return $this->narrow($query, 'timesheets.organizational_unit_id', 'time_entries.project_id', 'time_entries.user_id');
    }

    public function documents(): Builder
    {
        $query = DB::table('business_documents')
            ->whereNull('business_documents.deleted_at')
            ->whereIn('business_documents.id', $this->ids(BusinessDocument::class, 'documents.view'));

        return $this->narrow($query, 'business_documents.organizational_unit_id', null, 'business_documents.owner_id');
    }

    public function schools(): Builder
    {
        $query = DB::table('crm_schools')
            ->whereNull('crm_schools.deleted_at')
            ->whereIn('crm_schools.id', $this->ids(CrmSchool::class, 'crm_customers.view'));

        if ($this->ctx->userId !== null) {
            $user = $this->ctx->userId;
            $query->where(fn(Builder $q) => $q->where('crm_schools.sales_owner_id', $user)
                ->orWhere('crm_schools.implementation_owner_id', $user)
                ->orWhere('crm_schools.kyc_verified_by', $user));
        }

        if ($this->ctx->unitIds !== null) {
            $query->whereIn('crm_schools.organizational_unit_id', $this->ctx->unitIds);
        }

        if ($this->ctx->projectId !== null) {
            $query->where('crm_schools.project_id', $this->ctx->projectId);
        }

        return $query;
    }

    public function schoolChecklistItems(): Builder
    {
        $query = DB::table('crm_school_checklist_items')
            ->join('crm_schools', 'crm_schools.id', '=', 'crm_school_checklist_items.school_id')
            ->whereNull('crm_schools.deleted_at')
            ->whereIn('crm_schools.id', $this->ids(CrmSchool::class, 'crm_customers.view'));

        if ($this->ctx->userId !== null) {
            $user = $this->ctx->userId;
            $query->where(fn(Builder $q) => $q->where('crm_school_checklist_items.assigned_to_user_id', $user)
                ->orWhere('crm_school_checklist_items.completed_by_user_id', $user)
                ->orWhere('crm_schools.sales_owner_id', $user)
                ->orWhere('crm_schools.implementation_owner_id', $user));
        }

        if ($this->ctx->unitIds !== null) {
            $query->whereIn('crm_schools.organizational_unit_id', $this->ctx->unitIds);
        }

        if ($this->ctx->projectId !== null) {
            $query->where('crm_schools.project_id', $this->ctx->projectId);
        }

        return $query;
    }

    public function schoolBranches(): Builder
    {
        $query = DB::table('crm_school_branches')
            ->join('crm_schools', 'crm_schools.id', '=', 'crm_school_branches.school_id')
            ->whereNull('crm_schools.deleted_at')
            ->whereIn('crm_schools.id', $this->ids(CrmSchool::class, 'crm_customers.view'));

        if ($this->ctx->userId !== null) {
            $user = $this->ctx->userId;
            $query->where(fn(Builder $q) => $q->where('crm_schools.sales_owner_id', $user)
                ->orWhere('crm_schools.implementation_owner_id', $user));
        }

        if ($this->ctx->unitIds !== null) {
            $query->whereIn('crm_schools.organizational_unit_id', $this->ctx->unitIds);
        }

        return $query;
    }

    public function campaigns(): Builder
    {
        $query = DB::table('campaigns')
            ->whereNull('campaigns.deleted_at')
            ->whereIn('campaigns.id', $this->ids(Campaign::class, 'crm_campaigns.view'));

        if ($this->ctx->userId !== null) {
            $user = $this->ctx->userId;
            $query->where(fn(Builder $q) => $q->where('campaigns.owner_id', $user)->orWhere('campaigns.assigned_to_id', $user));
        }

        if ($this->ctx->projectId !== null) {
            $query->where('campaigns.project_id', $this->ctx->projectId);
        }

        return $query;
    }

    public function customers(): Builder
    {
        $query = DB::table('customers')
            ->whereNull('customers.deleted_at')
            ->whereIn('customers.id', $this->ids(Customer::class, 'crm_customers.view'));

        if ($this->ctx->userId !== null) {
            $query->where('customers.owner_id', $this->ctx->userId);
        }

        return $query;
    }

    public function contractedServices(): Builder
    {
        $query = DB::table('contracted_services')
            ->join('customers', 'customers.id', '=', 'contracted_services.customer_id')
            ->whereNull('customers.deleted_at')
            ->whereIn('customers.id', $this->ids(Customer::class, 'crm_customers.view'));

        if ($this->ctx->userId !== null) {
            $query->where('customers.owner_id', $this->ctx->userId);
        }

        return $query;
    }

    /** Records of $model the person may see, as a subquery selecting only the key. */
    private function ids(string $model, string $permission, bool $permissionOnly = false): EloquentBuilder
    {
        $key = $model . '|' . $permission . '|' . (int) $permissionOnly;

        if (!isset($this->ids[$key])) {
            $instance = new $model;
            $query = $model::query();

            if (!$permissionOnly && method_exists($instance, 'scopeVisibleTo')) {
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
            $query->where(fn(Builder $q) => $q->where("{$table}.owner_id", $user)->orWhere("{$table}.assigned_to_id", $user));
        }

        return $query;
    }
}
