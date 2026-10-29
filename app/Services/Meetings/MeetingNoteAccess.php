<?php

namespace App\Services\Meetings;

use App\Authorization\AccessResolver;
use App\Models\Meeting;
use App\Models\MeetingNote;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;


final class MeetingNoteAccess
{
    public function __construct(
        private readonly AccessResolver $resolver,
        private readonly MeetingAccess $meetings,
    ) {}

    public function canList(User $user): bool
    {
        return $this->resolver->capable($user, 'meeting_notes.view')
            || $this->resolver->capable($user, 'meeting_notes.create');
    }

    public function canView(User $user, MeetingNote $note): bool
    {
        $meeting = $note->meeting;

        if ($meeting === null || ! $this->meetings->allows($user, 'meetings.view', $meeting)) {
            return false;
        }

        if ((int) $note->author_user_id === (int) $user->getKey()) {
            return true;
        }

        return $this->resolver->reach($user, 'meeting_notes.view')->covers($note);
    }

    public function canChange(User $user, string $permission, MeetingNote $note): bool
    {
        return $note->meeting !== null
            && $note->meeting->notesEditable()
            && $this->canView($user, $note)
            && $this->resolver->reach($user, $permission)->covers($note);
    }

    public function canCreate(User $user, Meeting $meeting): bool
    {
        if (! $meeting->notesEditable() || ! $this->meetings->allows($user, 'meetings.view', $meeting)) {
            return false;
        }

        $draft = new MeetingNote(['meeting_id' => $meeting->getKey(), 'author_user_id' => $user->getKey()]);
        $draft->setRelation('meeting', $meeting);

        return $this->resolver->reach($user, 'meeting_notes.create')->covers($draft);
    }

    /**
     * @param  Builder<MeetingNote>  $query
     * @return Builder<MeetingNote>
     */
    public function constrain(Builder $query, User $user): Builder
    {
        $reach = $this->resolver->reach($user, 'meeting_notes.view');

        if ($reach->isDenied()) {
            return $query->whereRaw('1 = 0');
        }

        $query->whereIn('meeting_notes.meeting_id', Meeting::query()->visibleTo($user)->select('meetings.id'));

        if ($reach->excludedUnitIds !== []) {
            $query->whereNotIn('meeting_notes.meeting_id', Meeting::query()
                ->whereIn('meetings.organizational_unit_id', $reach->excludedUnitIds)
                ->select('meetings.id'));
        }

        if ($reach->unrestricted) {
            return $query;
        }

        $shared = $reach->sharedKeys[(new MeetingNote)->getMorphClass()] ?? [];

        return $query->where(function (Builder $q) use ($reach, $user, $shared): void {
            $q->where('meeting_notes.author_user_id', $user->getKey());

            if ($reach->unitIds !== []) {
                $q->orWhereIn('meeting_notes.meeting_id', Meeting::query()
                    ->whereIn('meetings.organizational_unit_id', $reach->unitIds)
                    ->select('meetings.id'));
            }

            if ($shared !== []) {
                $q->orWhereIn('meeting_notes.id', $shared);
            }
        });
    }
}
