<?php

namespace App\Services\Tickets;

use App\Models\Ticket;
use App\Models\User;
use App\Support\DataTableOrder;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Str;

class TicketTableQuery
{
    /**
     * @return Builder<Ticket>
     */
    public function baseQuery(User $user): Builder
    {
        return Ticket::query()
            ->visibleTo($user)
            ->with([
                'type:id,name,code,kind',
                'project:id,project_number,name',
                'owner:id,name',
                'reporter:id,name',
                'customer',
            ])
            ->orderByDesc('tickets.id');
    }

    /**
     * @param  Builder<Ticket>  $query
     * @param  array{
     *     status?: ?string,
     *     priority?: ?string,
     *     severity?: ?string,
     *     type?: ?int,
     *     kind?: ?string,
     *     project?: ?int,
     *     task?: ?int,
     *     customer?: ?int,
     *     unit?: ?int,
     *     mine?: bool,
     *     open?: bool,
     *     deadline?: ?string
     * }  $filters
     * @return Builder<Ticket>
     */
    public function applyFilters(Builder $query, array $filters, User $user): Builder
    {
        $closed = (array) config('tickets.statuses.closed', ['closed', 'resolved']);
        $today = now()->toDateString();

        if (! empty($filters['status'])) {
            $query->where('tickets.status', $filters['status']);
        }

        if (! empty($filters['priority'])) {
            $query->where('tickets.priority', $filters['priority']);
        }

        if (! empty($filters['severity'])) {
            $query->where('tickets.severity', $filters['severity']);
        }

        if (! empty($filters['type'])) {
            $query->where('tickets.ticket_type_id', $filters['type']);
        }

        if (! empty($filters['kind'])) {
            $query->whereHas('type', fn (Builder $t) => $t->where('kind', $filters['kind']));
        }

        if (! empty($filters['project'])) {
            $query->where('tickets.project_id', $filters['project']);
        }

        if (! empty($filters['task'])) {
            $query->where('tickets.task_id', $filters['task']);
        }

        if (! empty($filters['customer'])) {
            $query->where('tickets.customer_id', $filters['customer']);
        }

        if (! empty($filters['unit'])) {
            $query->where('tickets.organizational_unit_id', $filters['unit']);
        }

        if (! empty($filters['mine'])) {
            $query->where(fn (Builder $w) => $w
                ->where('tickets.owner_user_id', $user->id)
                ->orWhere('tickets.reporter_user_id', $user->id));
        }

        if (! empty($filters['deadline']) && $filters['deadline'] === 'overdue') {
            $query->whereNotIn('tickets.status', $closed)->where('tickets.target_resolution_on', '<', $today);
        }

        if (! empty($filters['open'])) {
            $query->whereNotIn('tickets.status', $closed);
        }

        return $query;
    }

    /**
     * @param  Builder<Ticket>  $query
     * @return Builder<Ticket>
     */
    public function applySearch(Builder $query, ?string $keyword): Builder
    {
        if (! $keyword) {
            return $query;
        }

        $like = '%'.Str::lower($keyword).'%';

        return $query->where(function (Builder $q) use ($like): void {
            $q->whereRaw('LOWER(tickets.title) LIKE ?', [$like])
                ->orWhereRaw('LOWER(tickets.ticket_number) LIKE ?', [$like]);
        });
    }

    /**
     * @param  Builder<Ticket>  $query
     * @return Builder<Ticket>
     */
    public function applyOrder(Builder $query, ?string $column, string $direction = 'desc'): Builder
    {
        $direction = strtolower($direction) === 'asc' ? 'asc' : 'desc';
        $model = new Ticket;

        return match ($column) {
            'title' => $query->orderBy('tickets.title', $direction),
            'project' => $query->orderBy(DataTableOrder::byRelation($model->project(), 'name'), $direction),
            'owner' => $query->orderBy(DataTableOrder::byRelation($model->owner(), 'name'), $direction),
            'status' => $query->orderBy('tickets.status', $direction),
            'priority' => $query->orderBy('tickets.priority', $direction),
            default => $query->orderByDesc('tickets.id'),
        };
    }
}
