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
}
