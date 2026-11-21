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

    public function hasBpoView(User $user): bool
    {
        return $this->resolver->capable($user, 'bpo_tickets.view', includeImplied: false)
            || $this->hasBpoViewAll($user);
    }

    public function hasBpoViewAll(User $user): bool
    {
        return $this->resolver->capable($user, 'bpo_tickets.view_all', includeImplied: false)
            || $this->hasBpoManage($user);
    }

    public function hasBpoCreate(User $user): bool
    {
        return $this->resolver->capable($user, 'bpo_tickets.create', includeImplied: false)
            || $this->hasBpoManage($user);
    }

    public function hasBpoManage(User $user): bool
    {
        return $this->resolver->capable($user, 'bpo_tickets.manage', includeImplied: false);
    }

    public function hasRegularView(User $user): bool
    {
        return $this->resolver->capable($user, 'tickets.view', includeImplied: false);
    }

    public function hasRegularCreate(User $user): bool
    {
        return $this->resolver->capable($user, 'tickets.create', includeImplied: false);
    }

    public function isBpoOnlyUser(User $user): bool
    {
        return $this->hasBpoView($user) && ! $this->hasRegularView($user);
    }

    /**
     * Active users who explicitly hold at least one of the given permissions (via role,
     * active allow grant, or active unit membership role), excluding active deny grants.
     *
     * @param  list<string>  $permissions
     * @param  list<int>  $includeUserIds
     * @return Builder<User>
     */
    public function assignableUsersQuery(array $permissions, array $includeUserIds = []): Builder
    {
        return User::query()
            ->whereNull('deactivated_at')
            ->where(function (Builder $query) use ($permissions, $includeUserIds): void {
                $query->where(function (Builder $sub) use ($permissions): void {
                    $sub->whereHas('roles.permissions', fn (Builder $p) => $p->whereIn('name', $permissions))
                        ->orWhereHas('permissionGrants', fn (Builder $g) => $g->where('effect', 'allow')
                            ->whereNull('revoked_at')
                            ->whereNull('expires_at')
                            ->whereHas('permission', fn (Builder $p) => $p->whereIn('name', $permissions)))
                        ->orWhereHas('employeeProfile.memberships.roles.permissions', fn (Builder $p) => $p->whereIn('name', $permissions));
                })
                    ->whereDoesntHave('permissionGrants', fn (Builder $g) => $g->where('effect', 'deny')
                        ->whereNull('revoked_at')
                        ->whereNull('expires_at')
                        ->whereHas('permission', fn (Builder $p) => $p->whereIn('name', $permissions)));

                $filtered = array_values(array_filter($includeUserIds));
                if ($filtered !== []) {
                    $query->orWhereIn('id', $filtered);
                }
            });
    }

    /**
     * Resolve the Ticket Assignee dropdown options for the logged-in actor and workflow area.
     *
     * @return list<array{id: int, label: string}>
     */
    public function assignableUsersFor(User $actor, string $workflowArea, ?Ticket $ticket = null): array
    {
        $existingIds = [];
        if ($ticket !== null) {
            if ($ticket->owner_user_id !== null) {
                $existingIds[] = (int) $ticket->owner_user_id;
            }
            $existingIds = array_values(array_unique([
                ...$existingIds,
                ...$ticket->assignees->pluck('id')->map(fn ($id) => (int) $id)->all(),
            ]));
        }

        if ($workflowArea === Ticket::WORKFLOW_BPO) {
            if (! $this->hasBpoManage($actor)) {
                $ids = array_values(array_unique([(int) $actor->getKey(), ...$existingIds]));

                return User::query()
                    ->whereIn('id', $ids)
                    ->whereNull('deactivated_at')
                    ->orderBy('name')
                    ->get(['id', 'name'])
                    ->map(fn (User $u): array => ['id' => (int) $u->id, 'label' => $u->name])
                    ->all();
            }

            return $this->assignableUsersQuery(['bpo_tickets.create', 'bpo_tickets.manage'], $existingIds)
                ->orderBy('name')
                ->limit(500)
                ->get(['id', 'name'])
                ->map(fn (User $u): array => ['id' => (int) $u->id, 'label' => $u->name])
                ->all();
        }

        if (! $this->resolver->capable($actor, 'tickets.assign', includeImplied: false)) {
            $ids = array_values(array_unique([(int) $actor->getKey(), ...$existingIds]));

            return User::query()
                ->whereIn('id', $ids)
                ->whereNull('deactivated_at')
                ->orderBy('name')
                ->get(['id', 'name'])
                ->map(fn (User $u): array => ['id' => (int) $u->id, 'label' => $u->name])
                ->all();
        }

        return $this->assignableUsersQuery(['tickets.create'], $existingIds)
            ->orderBy('name')
            ->limit(500)
            ->get(['id', 'name'])
            ->map(fn (User $u): array => ['id' => (int) $u->id, 'label' => $u->name])
            ->all();
    }

    public function isOwnerOrParticipant(User $user, Ticket $ticket): bool
    {
        return (int) $ticket->reporter_user_id === (int) $user->getKey()
            || (int) $ticket->owner_user_id === (int) $user->getKey()
            || $this->isAssignee($user, $ticket);
    }

    public function allowsBpo(User $user, string $action, Ticket $ticket): bool
    {
        if (! $ticket->isBpo()) {
            return false;
        }

        if ($this->hasBpoManage($user)) {
            return true;
        }

        return match ($action) {
            'view' => $this->hasBpoViewAll($user)
                || ($this->resolver->capable($user, 'bpo_tickets.view', includeImplied: false) && $this->isOwnerOrParticipant($user, $ticket)),
            'update' => $this->resolver->capable($user, 'bpo_tickets.update', includeImplied: false)
                && $this->isOwnerOrParticipant($user, $ticket),
            'change_status' => $this->resolver->capable($user, 'bpo_tickets.change_status', includeImplied: false)
                && $this->isOwnerOrParticipant($user, $ticket),
            default => false,
        };
    }

    public function allows(User $user, string $permission, Ticket $ticket): bool
    {
        $reach = $this->resolver->reach($user, $permission);

        if (! $reach->covers($ticket)) {
            return false;
        }

        if ($ticket->project_id === null || $reach->unrestricted) {
            return true;
        }

        if ($this->isOwnerOrParticipant($user, $ticket)) {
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
        if ($permission !== 'tickets.view') {
            return $this->constrainRegular($query, $user, $permission);
        }

        $canRegular = ! $this->isBpoOnlyUser($user) && $this->resolver->capable($user, 'tickets.view');
        $canBpoAll = $this->hasBpoViewAll($user);
        $canBpoOwn = $this->resolver->capable($user, 'bpo_tickets.view', includeImplied: false);
        $canBpo = $canBpoAll || $canBpoOwn;

        if (! $canRegular && ! $canBpo) {
            return $query->whereRaw('1 = 0');
        }

        if ($canRegular && ! $canBpo) {
            $query->where('tickets.workflow_area', '!=', Ticket::WORKFLOW_BPO);

            return $this->constrainRegular($query, $user, $permission);
        }

        if (! $canRegular && $canBpo) {
            $query->where('tickets.workflow_area', Ticket::WORKFLOW_BPO);

            if (! $canBpoAll) {
                $this->constrainOwn($query, $user);
            }

            return $query;
        }

        // Hybrid / Admin user: can see permitted non-BPO tickets OR permitted BPO tickets.
        return $query->where(function (Builder $outer) use ($user, $permission, $canBpoAll): void {
            $outer->where(function (Builder $regular) use ($user, $permission): void {
                $regular->where('tickets.workflow_area', '!=', Ticket::WORKFLOW_BPO);
                $this->constrainRegular($regular, $user, $permission);
            })->orWhere(function (Builder $bpo) use ($user, $canBpoAll): void {
                $bpo->where('tickets.workflow_area', Ticket::WORKFLOW_BPO);
                if (! $canBpoAll) {
                    $this->constrainOwn($bpo, $user);
                }
            });
        });
    }

    /**
     * @param  Builder<Ticket>  $query
     * @return Builder<Ticket>
     */
    private function constrainOwn(Builder $query, User $user): Builder
    {
        $id = $user->getKey();

        return $query->where(function (Builder $q) use ($id): void {
            $q->where('tickets.reporter_user_id', $id)
                ->orWhere('tickets.owner_user_id', $id)
                ->orWhereExists(fn (QueryBuilder $a) => $a->from('ticket_assignees')
                    ->whereColumn('ticket_assignees.ticket_id', 'tickets.id')
                    ->where('ticket_assignees.user_id', $id));
        });
    }

    /**
     * @param  Builder<Ticket>  $query
     * @return Builder<Ticket>
     */
    private function constrainRegular(Builder $query, User $user, string $permission): Builder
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
