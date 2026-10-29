<?php

namespace App\Providers;

use App\Authorization\AccessResolver;
use App\Authorization\PermissionRegistry;
use App\Authorization\ProjectManagerScope;
use App\Authorization\ProjectMemberScope;
use App\Authorization\ScopeRegistry;
use App\Authorization\TaskScope;
use App\Models\Meeting;
use App\Models\MeetingParticipant;
use App\Models\Project;
use App\Models\ProjectMember;
use App\Models\User;
use Illuminate\Support\ServiceProvider;

/** Registers meeting permissions and scopes. Run `php artisan permissions:sync` after deploy. */
class MeetingServiceProvider extends ServiceProvider
{
    public function boot(PermissionRegistry $registry, ScopeRegistry $scopes, AccessResolver $resolver): void
    {
        $registry->module('meetings', [
            'view' => 'View meetings (within the role\'s data scope, and always meetings you organize or attend)',
            'create' => 'Schedule meetings',
            'update' => 'Edit meeting details',
            'manage_participants' => 'Add and remove meeting participants',
            'manage_notes' => 'Edit agenda, notes and decisions',
            'manage_action_items' => 'Create and update meeting action items',
            'change_status' => 'Change a meeting\'s status',
            'manage_attachments' => 'Upload and remove meeting attachments',
        ]);

        $registry->module('meeting_notes', [
            'view' => 'View meeting notes (own notes only, notes of your unit, or all notes, depending on the data scope; authors always see their own)',
            'create' => 'Write notes in meetings you can see',
            'update' => 'Edit meeting notes',
            'delete' => 'Delete meeting notes',
        ]);

        $scopes->register(new TaskScope(
            'meeting',
            ['meetings.view', 'meetings.update', 'meetings.manage_participants', 'meetings.manage_notes', 'meetings.manage_action_items', 'meetings.change_status', 'meetings.manage_attachments', 'meeting_notes.create'],
            fn (User $u) => Meeting::query()->where('organizer_user_id', $u->getKey())->pluck('id')->all(),
        ));

        $scopes->register(new TaskScope(
            'meeting_participant',
            ['meetings.view', 'meetings.manage_notes', 'meeting_notes.create'],
            fn (User $u) => MeetingParticipant::query()->where('user_id', $u->getKey())->pluck('meeting_id')->unique()->values()->all(),
        ));

        $scopes->register(new TaskScope(
            'meeting_project',
            ['meetings.view'],
            fn (User $u) => (new ProjectMemberScope)->userScopeIds($u),
        ));

        $scopes->register(new TaskScope(
            'meeting_project_manager',
            ['meetings.view', 'meetings.create', 'meetings.update', 'meetings.manage_participants', 'meetings.manage_notes', 'meetings.manage_action_items', 'meetings.change_status', 'meetings.manage_attachments', 'meeting_notes.create'],
            fn (User $u) => (new ProjectManagerScope)->userScopeIds($u),
        ));

        foreach ([Meeting::class, MeetingParticipant::class, Project::class, ProjectMember::class] as $model) {
            $model::saved(fn () => $resolver->flush());
            $model::deleted(fn () => $resolver->flush());
        }
    }
}
