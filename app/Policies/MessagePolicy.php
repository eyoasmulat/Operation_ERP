<?php

namespace App\Policies;

use App\Models\Message;
use App\Models\User;
use App\Services\Chat\ChatAccess;

class MessagePolicy
{
    public function __construct(private readonly ChatAccess $access) {}

    /** Only the author may edit while the conversation still accepts messages. */
    public function update(User $user, Message $message): bool
    {
        $conversation = $message->conversation;

        return $conversation !== null
            && (int) $message->user_id === (int) $user->getKey()
            && $message->deleted_at === null
            && $this->access->canSend($user, $conversation)
            && $this->access->canSeeMessage($user, $message);
    }

    /** Only the author may delete a message they can still see. */
    public function delete(User $user, Message $message): bool
    {
        $conversation = $message->conversation;

        return $conversation !== null
            && (int) $message->user_id === (int) $user->getKey()
            && $message->deleted_at === null
            && $this->access->canView($user, $conversation)
            && $this->access->canSeeMessage($user, $message);
    }
}
