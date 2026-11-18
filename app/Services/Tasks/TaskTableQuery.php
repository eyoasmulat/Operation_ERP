<?php

namespace App\Services\Tasks;

use App\Models\Task;
use App\Models\User;
use App\Support\DataTableOrder;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Str;

class TaskTableQuery
{
    /**
     * @return Builder<Task>
     */
    public function baseQuery(User $user): Builder
    {
        return Task::query()
            ->visibleTo($user)
            ->orderByRaw('COALESCE((SELECT p.parent_task_id FROM tasks p WHERE p.id = tasks.parent_task_id), tasks.parent_task_id, tasks.id) DESC')
            ->orderByRaw('CASE WHEN tasks.parent_task_id IS NULL THEN 0 ELSE 1 END ASC')
            ->orderByRaw('CASE WHEN (SELECT p.parent_task_id FROM tasks p WHERE p.id = tasks.parent_task_id) IS NOT NULL THEN tasks.parent_task_id ELSE tasks.id END ASC')
            ->orderByRaw('CASE WHEN tasks.id = (CASE WHEN (SELECT p.parent_task_id FROM tasks p WHERE p.id = tasks.parent_task_id) IS NOT NULL THEN tasks.parent_task_id ELSE tasks.id END) THEN 0 ELSE 1 END ASC')
            ->orderBy('tasks.due_date', 'asc')
            ->orderBy('tasks.id', 'asc')
            ->with([
                'project:id,project_number,name,owner_user_id,lead_user_id',
                'parentTask:id,task_number,title,parent_task_id',
                'parentTask.parentTask:id,task_number,title',
                'assignee:id,name',
                'owner:id,name',
            ])
            ->withCount([
                'checklistItems as checklist_total',
                'checklistItems as checklist_done' => fn (Builder $q) => $q->where('is_done', true),
                'subtasks as subtasks_total' => fn (Builder $q) => $q->where('status', '!=', config('tasks.statuses.cancelled', 'cancelled')),
                'subtasks as subtasks_done' => fn (Builder $q) => $q->where('status', config('tasks.statuses.completed', 'completed')),
            ]);
    }

    /**
     * @param  Builder<Task>  $query
     * @param  array{
     *     status?: ?string,
     *     priority?: ?string,
     *     project?: ?int,
     *     unit?: ?int,
     *     mine?: bool,
     *     awaiting?: bool,
     *     open?: bool,
     *     deadline?: ?string
     * }  $filters
     * @return Builder<Task>
     */
    public function applyFilters(Builder $query, array $filters, User $user): Builder
    {
        $closed = (array) config('tasks.statuses.closed', ['completed', 'cancelled']);
        $today = now()->toDateString();
        $reviewStatus = (string) config('tasks.review.status', 'in_review');

        if (! empty($filters['status'])) {
            $query->where('tasks.status', $filters['status']);
        }

        if (! empty($filters['priority'])) {
            $query->where('tasks.priority', $filters['priority']);
        }

        if (! empty($filters['project'])) {
            $query->where('tasks.project_id', $filters['project']);
        }

        if (! empty($filters['unit'])) {
            $query->where('tasks.organizational_unit_id', $filters['unit']);
        }

        if (! empty($filters['mine'])) {
            $query->where('tasks.assignee_user_id', $user->id);
        }

        if (! empty($filters['awaiting'])) {
            $query->whereIn('tasks.status', [$reviewStatus, (string) config('tasks.review.reviewed', 'reviewed')])
                ->where('tasks.reviewer_user_id', $user->id);
        }

        if (! empty($filters['deadline'])) {
            if ($filters['deadline'] === 'overdue') {
                $query->whereNotIn('tasks.status', $closed)->where('tasks.due_date', '<', $today);
            } elseif ($filters['deadline'] === 'soon') {
                $query->whereNotIn('tasks.status', $closed)
                    ->whereBetween('tasks.due_date', [$today, now()->addDays((int) config('tasks.due_soon_days', 3))->toDateString()]);
            }
        }

        if (! empty($filters['open'])) {
            $query->whereNotIn('tasks.status', $closed);
        }

        return $query;
    }

    /**
     * @param  Builder<Task>  $query
     * @return Builder<Task>
     */
    public function applySearch(Builder $query, ?string $keyword): Builder
    {
        if (! $keyword) {
            return $query;
        }

        $like = '%'.Str::lower($keyword).'%';

        return $query->where(function (Builder $q) use ($like): void {
            $q->whereRaw('LOWER(tasks.title) LIKE ?', [$like])
                ->orWhereRaw('LOWER(tasks.task_number) LIKE ?', [$like])
                ->orWhereHas('project', fn (Builder $p) => $p->whereRaw('LOWER(name) LIKE ?', [$like]));
        });
    }

    /**
     * @param  Builder<Task>  $query
     * @return Builder<Task>
     */
    public function applyOrder(Builder $query, ?string $column, string $direction = 'asc'): Builder
    {
        $direction = strtolower($direction) === 'desc' ? 'desc' : 'asc';
        $model = new Task;

        return match ($column) {
            'title' => $query->orderBy('tasks.title', $direction),
            'project' => $query->orderBy(DataTableOrder::byRelation($model->project(), 'name'), $direction),
            'assignee' => $query->orderBy(DataTableOrder::byRelation($model->assignee(), 'name'), $direction),
            'status' => $query->orderBy('tasks.status', $direction),
            'priority' => $query->orderBy('tasks.priority', $direction),
            'due_date' => $query->orderBy('tasks.due_date', $direction),
            default => $query->orderBy('tasks.due_date', $direction)->orderByDesc('tasks.id'),
        };
    }
}
