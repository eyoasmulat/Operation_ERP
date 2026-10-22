<?php

namespace App\Services\Meetings;

use App\Authorization\AccessResolver;
use App\Models\Meeting;
use App\Models\Project;
use App\Models\User;
use App\Services\Projects\ProjectAccess;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Query\Builder as QueryBuilder;

final class MeetingAccess
{
    public function __construct(
        private readonly AccessResolver $resolver,
        private readonly ProjectAccess $projects,
    ) {}

    public function allows(User $user, string $permission, Meeting $meeting): bool
    {
        $reach = $this->resolver->reach($user, $permission);

        if (! $reach->covers($meeting)) {
            return false;
        }

        if ($meeting->project_id === null || $reach->unrestricted) {
            return true;
        }

        if ((int) $meeting->organizer_user_id === (int) $user->getKey()) {
            return true;
        }

        $project = $meeting->project;

        if ($project === null || $project->visibility !== Project::VISIBILITY_RESTRICTED) {
            return true;
        }

        return $this->projects->isInvolved($user, $project)
            || in_array((int) $meeting->getKey(), $reach->sharedKeys[$meeting->getMorphClass()] ?? [], true);
    }

    /**
     * @param  Builder<Meeting>  $query
     * @return Builder<Meeting>
     */
    public function constrain(Builder $query, User $user, string $permission): Builder
    {
        $reach = $this->resolver->reach($user, $permission);

        $reach->constrain($query);

        if ($reach->isDenied() || $reach->unrestricted) {
            return $query;
        }

        $shared = $reach->sharedKeys[(new Meeting)->getMorphClass()] ?? [];
        $id = $user->getKey();

        return $query->where(function (Builder $q) use ($id, $shared): void {
            $q->whereNull('meetings.project_id')
                ->orWhere('meetings.organizer_user_id', $id)
                ->orWhereIn('meetings.id', $shared)
                ->orWhereExists(fn (QueryBuilder $p) => $p->from('meeting_participants')
                    ->whereColumn('meeting_participants.meeting_id', 'meetings.id')
                    ->where('meeting_participants.user_id', $id))
                ->orWhereExists(fn (QueryBuilder $p) => $p->from('projects')
                    ->whereColumn('projects.id', 'meetings.project_id')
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
