<?php

namespace App\Services\Dashboard;

use App\Models\Project;
use App\Models\Task;
use App\Models\Ticket;
use App\Models\WeeklyCommitment;
use App\Models\WeeklyPlan;
use Illuminate\Database\Eloquent\Builder;

final class DashboardQueries
{
    public function __construct(private readonly StatusSemantics $status) {}

    /** @return Builder<Task> */
    public function tasks(DashboardContext $c, bool $applyMine = true): Builder
    {
        $q = Task::query()->visibleTo($c->user);

        if ($c->unitId !== null) {
            $q->where('tasks.organizational_unit_id', $c->unitId);
        }

        if ($applyMine && $c->mine) {
            $q->where('tasks.assignee_user_id', $c->user->id);
        }

        return $c->constrainCreated($q);
    }

    /** @return Builder<Task> */
    public function openTasks(DashboardContext $c, bool $applyMine = true): Builder
    {
        return $this->tasks($c, $applyMine)->whereNotIn('tasks.status', $this->status->safe($this->status->closed('tasks')));
    }

    /** @return Builder<Project> */
    public function projects(DashboardContext $c): Builder
    {
        $q = Project::query()->visibleTo($c->user)->whereNull('projects.archived_at');

        if ($c->unitId !== null) {
            $q->where('projects.organizational_unit_id', $c->unitId);
        }

        if ($c->mine) {
            $q->where(fn (Builder $w) => $w
                ->where('projects.owner_user_id', $c->user->id)
                ->orWhere('projects.lead_user_id', $c->user->id)
                ->orWhereHas('members', fn (Builder $m) => $m->where('user_id', $c->user->id)));
        }

        return $c->constrainCreated($q);
    }

    /** @return Builder<Project> */
    public function openProjects(DashboardContext $c): Builder
    {
        return $this->projects($c)->whereNotIn('projects.status', $this->status->safe($this->status->closed('projects')));
    }

    /**
     * A project is at risk when it is marked at risk, or it is still open past its planned end date.
     * The project list's ?risk=1 filter calls this same method.
     *
     * @param  Builder<Project>  $query
     * @return Builder<Project>
     */
    public function constrainProjectsAtRisk(Builder $query): Builder
    {
        $closed = $this->status->safe($this->status->closed('projects'));

        return $query->where(fn (Builder $w) => $w
            ->whereIn('projects.status', $this->status->safe($this->status->keys('projects', 'at_risk')))
            ->orWhere(fn (Builder $late) => $late
                ->whereNotIn('projects.status', $closed)
                ->where('projects.planned_end_date', '<', now()->toDateString())));
    }

    /** @return Builder<Ticket> */
    public function tickets(DashboardContext $c): Builder
    {
        $q = Ticket::query()->visibleTo($c->user);

        if ($c->unitId !== null) {
            $q->where('tickets.organizational_unit_id', $c->unitId);
        }

        if ($c->mine) {
            $q->where(fn (Builder $w) => $w
                ->where('tickets.owner_user_id', $c->user->id)
                ->orWhere('tickets.reporter_user_id', $c->user->id)
                ->orWhere('tickets.reviewer_user_id', $c->user->id)
                ->orWhereHas('project.members', fn (Builder $m) => $m->where('user_id', $c->user->id)));
        }

        return $c->constrainCreated($q);
    }

    /** @return Builder<Ticket> */
    public function openTickets(DashboardContext $c): Builder
    {
        return $this->tickets($c)->whereNotIn('tickets.status', $this->status->safe($this->status->closed('tickets')));
    }

    /** @return Builder<WeeklyPlan> */
    public function plans(DashboardContext $c): Builder
    {
        $q = WeeklyPlan::query()->visibleTo($c->user);

        if ($c->unitId !== null) {
            $q->where('weekly_plans.organizational_unit_id', $c->unitId);
        }

        return $c->constrainCreated($q);
    }

    /**
     * Plans running this week (not draft or cancelled). The weekly plan list's ?week=current filter calls this too.
     *
     * @param  Builder<WeeklyPlan>  $query
     * @return Builder<WeeklyPlan>
     */
    public function constrainCurrentWeek(Builder $query): Builder
    {
        return $query
            ->where('weekly_plans.period_start', '<=', now()->endOfWeek()->toDateString())
            ->where('weekly_plans.period_end', '>=', now()->startOfWeek()->toDateString())
            ->whereNotIn('weekly_plans.status', $this->status->safe($this->status->keys('weekly_plans', 'inactive')));
    }

    /** Commitments (deliverables) of the plans running this week that the viewer can see. @return Builder<WeeklyCommitment> */
    public function commitments(DashboardContext $c): Builder
    {
        $plans = $this->constrainCurrentWeek($this->plans($c))->select('weekly_plans.id');

        $q = WeeklyCommitment::query()
            ->whereIn('weekly_commitments.weekly_plan_id', $plans)
            ->whereNotIn('weekly_commitments.status', $this->status->safe($this->status->keys('weekly_commitments', 'cancelled')));

        if ($c->mine) {
            $q->where('weekly_commitments.assignee_user_id', $c->user->id);
        }

        return $c->constrainCreated($q);
    }
}
