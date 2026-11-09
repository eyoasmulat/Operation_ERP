<?php

use App\Models\Conversation;
use App\Services\Chat\ChatAccess;
use Illuminate\Support\Facades\Broadcast;

Broadcast::channel('App.Models.User.{id}', function ($user, $id) {
    return (int) $user->id === (int) $id;
});

// Chat: only people who may open the conversation can listen to it (same rule as the chat pages).
Broadcast::channel('chat.conversation.{id}', function ($user, $id) {
    $conversation = Conversation::query()->find($id);

    return $conversation !== null && app(ChatAccess::class)->canView($user, $conversation);
});

// Chat: each person's own channel, used to refresh unread badges.
Broadcast::channel('chat.user.{id}', fn ($user, $id) => (int) $user->id === (int) $id);
