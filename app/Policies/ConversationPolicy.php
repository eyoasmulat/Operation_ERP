<?php

namespace App\Policies;

use App\Models\Conversation;
use App\Models\User;
use App\Services\Chat\ChatAccess;

class ConversationPolicy
{
    public function __construct(private readonly ChatAccess $access) {}

    public function viewAny(User $user): bool
    {
        return $this->access->canUse($user);
    }

    public function view(User $user, Conversation $conversation): bool
    {
        return $this->access->canView($user, $conversation);
    }

    public function send(User $user, Conversation $conversation): bool
    {
        return $this->access->canSend($user, $conversation);
    }

    public function create(User $user): bool
    {
        return $user->can('chat.send');
    }

    /** Only the creator of a group adds or removes people, and an archived group is read-only. */
    public function manageMembers(User $user, Conversation $conversation): bool
    {
        return $conversation->isGroup()
            && $conversation->archived_at === null
            && (int) $conversation->created_by === (int) $user->getKey()
            && $this->access->canView($user, $conversation);
    }

    /** Members may leave a group themselves. The creator cannot, so a group never ends up without an owner. */
    public function leave(User $user, Conversation $conversation): bool
    {
        return $conversation->isGroup()
            && (int) $conversation->created_by !== (int) $user->getKey()
            && $this->access->canView($user, $conversation);
    }

    /** Only the group creator may rename while it is active. */
    public function rename(User $user, Conversation $conversation): bool
    {
        return $conversation->isGroup()
            && $conversation->archived_at === null
            && (int) $conversation->created_by === (int) $user->getKey()
            && $this->access->canView($user, $conversation);
    }

    /** Group creator, or anyone with chat.manage for channels. */
    public function archive(User $user, Conversation $conversation): bool
    {
        if ($conversation->archived_at !== null || ! $this->access->canView($user, $conversation)) {
            return false;
        }

        if ($conversation->isGroup()) {
            return (int) $conversation->created_by === (int) $user->getKey();
        }

        return $conversation->type === Conversation::TYPE_CHANNEL && $user->can('chat.manage');
    }

    /** Same people who may archive may bring an archived chat back. */
    public function restore(User $user, Conversation $conversation): bool
    {
        if ($conversation->archived_at === null || ! $this->access->canView($user, $conversation)) {
            return false;
        }

        if ($conversation->isGroup()) {
            return (int) $conversation->created_by === (int) $user->getKey();
        }

        return $conversation->type === Conversation::TYPE_CHANNEL && $user->can('chat.manage');
    }

    /** Any active member (or channel viewer) may mute their own alerts for this chat. */
    public function mute(User $user, Conversation $conversation): bool
    {
        return $conversation->archived_at === null
            && $this->access->canView($user, $conversation);
    }

    public function createChannel(User $user): bool
    {
        return $user->can('chat.manage') && $this->access->canUse($user);
    }
}
