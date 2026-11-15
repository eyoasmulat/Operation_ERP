<?php

namespace App\Providers;

use App\Authorization\AccessResolver;
use App\Authorization\PermissionRegistry;
use App\Authorization\ProjectManagerScope;
use App\Authorization\ProjectMemberScope;
use App\Authorization\ScopeRegistry;
use App\Authorization\TaskScope;
use App\Models\Project;
use App\Models\ProjectMember;
use App\Models\Ticket;
use App\Models\User;
use Illuminate\Support\ServiceProvider;

/** Registers ticket permissions and scopes. Run `php artisan permissions:sync` after deploy. */
class TicketServiceProvider extends ServiceProvider
{
    public function boot(PermissionRegistry $registry, ScopeRegistry $scopes, AccessResolver $resolver): void
    {
        $registry->module('tickets', [
            'view' => 'View tickets (within the role\'s data scope, and always tickets you report, own, or that belong to your projects)',
            'create' => 'Create tickets, issues, risks and blockers',
            'update' => 'Edit ticket details and comments',
            'assign' => 'Change a ticket\'s owner and reviewer',
            'change_status' => 'Change a ticket\'s status',
            'manage_types' => 'Create, edit and deactivate ticket types',
            'manage_settings' => 'Manage ticket types, kinds and ticket configuration',
        ]);

        $scopes->register(new TaskScope(
            'ticket',
            ['tickets.view', 'tickets.update', 'tickets.assign', 'tickets.change_status'],
            fn (User $u) => Ticket::query()
                ->where('owner_user_id', $u->getKey())
                ->orWhereHas('assignees', fn ($q) => $q->where('users.id', $u->getKey()))
                ->pluck('id')
                ->all(),
        ));

        $scopes->register(new TaskScope(
            'ticket_reporter',
            ['tickets.view', 'tickets.update', 'tickets.change_status'],
            fn (User $u) => Ticket::query()->where('reporter_user_id', $u->getKey())->pluck('id')->all(),
        ));

        $scopes->register(new TaskScope(
            'ticket_project',
            ['tickets.view'],
            fn (User $u) => (new ProjectMemberScope)->userScopeIds($u),
        ));

        $scopes->register(new TaskScope(
            'ticket_project_manager',
            ['tickets.view', 'tickets.create', 'tickets.update', 'tickets.assign', 'tickets.change_status'],
            fn (User $u) => (new ProjectManagerScope)->userScopeIds($u),
        ));

        foreach ([Ticket::class, Project::class, ProjectMember::class] as $model) {
            $model::saved(fn () => $resolver->flush());
            $model::deleted(fn () => $resolver->flush());
        }
    }
}
