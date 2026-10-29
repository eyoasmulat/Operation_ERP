<?php

namespace App\Policies;

use App\Models\MeetingNote;
use App\Models\User;
use App\Services\Meetings\MeetingNoteAccess;

class MeetingNotePolicy
{
    public function __construct(private readonly MeetingNoteAccess $access) {}

    public function viewAny(User $actor): bool
    {
        return $this->access->canList($actor);
    }

    public function view(User $actor, MeetingNote $note): bool
    {
        return $this->access->canView($actor, $note);
    }

    public function update(User $actor, MeetingNote $note): bool
    {
        return $this->access->canChange($actor, 'meeting_notes.update', $note);
    }

    public function delete(User $actor, MeetingNote $note): bool
    {
        return $this->access->canChange($actor, 'meeting_notes.delete', $note);
    }
}
