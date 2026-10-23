<?php

namespace App\Services\Chat;

use App\Authorization\AccessResolver;
use App\Models\Conversation;
use App\Models\Project;
use App\Models\User;
use App\Services\Projects\ProjectAccess;
use Illuminate\Database\Eloquent\Builder;

/**
 * The one place that answers "may this person open this conversation?".
 * Controllers, search, downloads and (later) broadcast channels must all go through it.
 */
final class ChatAccess
{
    public function __construct(
        private readonly AccessResolver $resolver,
        private readonly ProjectAccess $projects,
    ) {}

    public function canUse(User $user): bool
    {
        // Deactivated accounts and inactive roles already fail this check.
        return $user->can('chat.view');
    }

    public function canView(User $user, Conversation $conversation): bool
    {
        if (! $this->canUse($user)) {
            return false;
        }

        if ($conversation->type === Conversation::TYPE_DIRECT) {
            return $conversation->participants()
                ->where('user_id', $user->getKey())
                ->whereNull('left_at')
                ->exists();
        }

        if ($conversation->project_id !== null) {
            $project = $conversation->project;

            return $project !== null
                && $this->projects->canView($user, $project)
                && $this->projects->canContribute($user, $project);
        }

        return $conversation->organizational_unit_id !== null
            && in_array((int) $conversation->organizational_unit_id, $this->resolver->unitIdsOf($user), true);
    }

    public function canSend(User $user, Conversation $conversation): bool
    {
        return $conversation->archived_at === null
            && $user->can('chat.send')
            && $this->canView($user, $conversation);
    }

    /**
     * Conversations the person may open, for lists and search.
     *
     * @param  Builder<Conversation>  $query
     * @return Builder<Conversation>
     */
    public function constrain(Builder $query, User $user): Builder
    {
        if (! $this->canUse($user)) {
            return $query->whereRaw('1 = 0');
        }

        $userId = (int) $user->getKey();
        $units = $this->resolver->unitIdsOf($user);

        $visibleProjects = Project::query()->accessibleBy($user, 'projects.view')->select('projects.id');

        return $query->where(function (Builder $q) use ($userId, $units, $visibleProjects): void {
            $q->where(fn (Builder $d) => $d
                ->where('conversations.type', Conversation::TYPE_DIRECT)
                ->whereExists(fn ($p) => $p->from('conversation_participants')
                    ->whereColumn('conversation_participants.conversation_id', 'conversations.id')
                    ->where('conversation_participants.user_id', $userId)
                    ->whereNull('conversation_participants.left_at')));

            if ($units !== []) {
                $q->orWhereIn('conversations.organizational_unit_id', $units);
            }

            $q->orWhere(fn (Builder $c) => $c
                ->whereIn('conversations.project_id', $visibleProjects)
                ->where(fn (Builder $involved) => $involved
                    ->whereExists(fn ($p) => $p->from('projects')
                        ->whereColumn('projects.id', 'conversations.project_id')
                        ->where(fn ($o) => $o->where('projects.owner_user_id', $userId)
                            ->orWhere('projects.lead_user_id', $userId)))
                    ->orWhereExists(fn ($p) => $p->from('project_members')
                        ->whereColumn('project_members.project_id', 'conversations.project_id')
                        ->where('project_members.user_id', $userId))
                    ->orWhereExists(fn ($p) => $p->from('project_organizations')
                        ->whereColumn('project_organizations.project_id', 'conversations.project_id')
                        ->whereIn('project_organizations.organizational_unit_id', $units === [] ? [0] : $units))));
        });
    }
}
