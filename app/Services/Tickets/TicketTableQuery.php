<?php

namespace App\Services\Tickets;

use App\Models\Status;
use App\Models\Ticket;
use App\Models\TicketFieldDefinition;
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
                'category:id,name,code,color',
                'project:id,project_number,name',
                'owner:id,name',
                'reporter:id,name',
                'assignees:id,name',
                'customer',
                'fieldValues.definition:id,key,name,show_in_table',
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
    public function isBpoOnlyUser(User $user): bool
    {
        return app(TicketAccess::class)->isBpoOnlyUser($user);
    }

    public function applyFilters(Builder $query, array $filters, User $user): Builder
    {
        $closed = array_values(array_unique([
            ...Status::closedKeys('ticket', (array) config('tickets.statuses.closed', ['closed', 'cancelled'])),
            ...Status::closedKeys('bpo_ticket', []),
        ]));
        $today = now()->toDateString();

        $workflowArea = $this->isBpoOnlyUser($user)
            ? Ticket::WORKFLOW_BPO
            : ($filters['workflow_area'] ?? null);

        if (! empty($workflowArea)) {
            $query->where('tickets.workflow_area', $workflowArea);
        }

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
                ->orWhere('tickets.reporter_user_id', $user->id)
                ->orWhereHas('assignees', fn (Builder $a) => $a->where('users.id', $user->id)));
        }

        if (! empty($filters['category'])) {
            $query->where('tickets.ticket_category_id', (int) $filters['category']);
        }

        if (! empty($filters['assignee'])) {
            $assigneeId = (int) $filters['assignee'];
            $query->where(fn (Builder $w) => $w
                ->where('tickets.owner_user_id', $assigneeId)
                ->orWhereHas('assignees', fn (Builder $a) => $a->where('users.id', $assigneeId)));
        }

        if (! empty($filters['sla_status'])) {
            if ($filters['sla_status'] === 'breached') {
                $query->where('tickets.sla_breached', true);
            } else {
                $query->where('tickets.sla_status', $filters['sla_status']);
            }
        }

        if (! empty($filters['field_filters']) && is_array($filters['field_filters'])) {
            $filterableIds = TicketFieldDefinition::query()
                ->active()
                ->where('is_filterable', true)
                ->pluck('id')
                ->map(fn ($id): int => (int) $id)
                ->all();

            foreach ($filters['field_filters'] as $defId => $val) {
                if (! in_array((int) $defId, $filterableIds, true)) {
                    continue;
                }

                $like = '%'.Str::lower((string) $val).'%';
                $query->whereHas('fieldValues', function (Builder $fv) use ($defId, $like): void {
                    $fv->where('ticket_field_definition_id', (int) $defId)
                        ->where(function (Builder $sub) use ($like): void {
                            $sub->whereRaw("LOWER(COALESCE(value_text, '')) LIKE ?", [$like])
                                ->orWhereRaw("LOWER(COALESCE(value_long, '')) LIKE ?", [$like]);
                        });
                });
            }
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
