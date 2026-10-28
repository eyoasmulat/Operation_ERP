<?php

namespace App\Policies;

use App\Models\Meeting;
use App\Models\User;
use App\Services\Meetings\MeetingAccess;
use App\Services\Meetings\MeetingNoteAccess;

class MeetingPolicy
{
    public function __construct(
        private readonly MeetingAccess $access,
        private readonly MeetingNoteAccess $notes,
    ) {}

    public function viewAny(User $actor): bool
    {
        return $actor->can('meetings.view');
    }

    public function view(User $actor, Meeting $meeting): bool
    {
        return $this->access->allows($actor, 'meetings.view', $meeting);
    }

    public function create(User $actor): bool
    {
        return $actor->can('meetings.create');
    }

    public function update(User $actor, Meeting $meeting): bool
    {
        return ! $meeting->isCancelled() && $this->access->allows($actor, 'meetings.update', $meeting);
    }

    public function manageParticipants(User $actor, Meeting $meeting): bool
    {
        return ! $meeting->isCancelled() && $this->access->allows($actor, 'meetings.manage_participants', $meeting);
    }

    public function manageNotes(User $actor, Meeting $meeting): bool
    {
        return $meeting->notesEditable() && $this->access->allows($actor, 'meetings.manage_notes', $meeting);
    }

    public function createNote(User $actor, Meeting $meeting): bool
    {
        return $this->notes->canCreate($actor, $meeting);
    }

    public function manageActionItems(User $actor, Meeting $meeting): bool
    {
        return ! $meeting->isCancelled() && $this->access->allows($actor, 'meetings.manage_action_items', $meeting);
    }

    public function changeStatus(User $actor, Meeting $meeting): bool
    {
        return $this->access->allows($actor, 'meetings.change_status', $meeting);
    }

    public function manageAttachments(User $actor, Meeting $meeting): bool
    {
        return ! $meeting->isCancelled() && $this->access->allows($actor, 'meetings.manage_attachments', $meeting);
    }
}
