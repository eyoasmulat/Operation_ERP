<?php

namespace App\Services\Tickets;

use App\Authorization\AccessResolver;
use App\Models\Project;
use App\Models\Ticket;
use App\Models\User;
use App\Services\Projects\ProjectAccess;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Query\Builder as QueryBuilder;

final class TicketAccess
{
    public function __construct(
        private readonly AccessResolver $resolver,
        private readonly ProjectAccess $projects,
    ) {}

    public function allows(User $user, string $permission, Ticket $ticket): bool
    {
        $reach = $this->resolver->reach($user, $permission);

        if (! $reach->covers($ticket)) {
            return false;
        }

        if ($ticket->project_id === null || $reach->unrestricted) {
            return true;
        }

        if ((int) $ticket->reporter_user_id === (int) $user->getKey()
            || (int) $ticket->owner_user_id === (int) $user->getKey()
            || $this->isAssignee($user, $ticket)) {
            return true;
        }

        $project = $ticket->project;

        if ($project === null || $project->visibility !== Project::VISIBILITY_RESTRICTED) {
            return true;
        }

        return $this->projects->isInvolved($user, $project)
            || in_array((int) $ticket->getKey(), $reach->sharedKeys[$ticket->getMorphClass()] ?? [], true);
    }

    private function isAssignee(User $user, Ticket $ticket): bool
    {
        if ($ticket->relationLoaded('assignees')) {
            return $ticket->assignees->contains(fn (User $assignee): bool => (int) $assignee->getKey() === (int) $user->getKey());
        }

        return $ticket->assignees()->where('users.id', $user->getKey())->exists();
    }

    /**
     * @param  Builder<Ticket>  $query
     * @return Builder<Ticket>
     */
    public function constrain(Builder $query, User $user, string $permission): Builder
    {
        $reach = $this->resolver->reach($user, $permission);

        $reach->constrain($query);

        if ($reach->isDenied() || $reach->unrestricted) {
            return $query;
        }

        $shared = $reach->sharedKeys[(new Ticket)->getMorphClass()] ?? [];
        $id = $user->getKey();

        return $query->where(function (Builder $q) use ($id, $shared): void {
            $q->whereNull('tickets.project_id')
                ->orWhere('tickets.reporter_user_id', $id)
                ->orWhere('tickets.owner_user_id', $id)
                ->orWhereExists(fn (QueryBuilder $a) => $a->from('ticket_assignees')
                    ->whereColumn('ticket_assignees.ticket_id', 'tickets.id')
                    ->where('ticket_assignees.user_id', $id))
                ->orWhereIn('tickets.id', $shared)
                ->orWhereExists(fn (QueryBuilder $p) => $p->from('projects')
                    ->whereColumn('projects.id', 'tickets.project_id')
                    ->where(fn (QueryBuilder $v) => $v
                        ->where('projects.visibility', '!=', Project::VISIBILITY_RESTRICTED)
                        ->orWhere('projects.owner_user_id', $id)
                        ->orWhere('projects.lead_user_id', $id)
                        ->orWhereExists(fn (QueryBuilder $m) => $m->from('project_members')
                            ->whereColumn('project_members.project_id', 'projects.id')
                            ->where('project_members.user_id', $id))));
        });
    }
}
