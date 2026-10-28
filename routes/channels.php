<?php

use Illuminate\Support\Facades\Broadcast;

Broadcast::channel('App.Models.User.{id}', function ($user, $id) {
    return (int) $user->id === (int) $id;
});

// Chat: only people who may open the conversation can listen to it (same rule as the chat pages).
\Illuminate\Support\Facades\Broadcast::channel('chat.conversation.{id}', function ($user, $id) {
    $conversation = \App\Models\Conversation::query()->find($id);

    return $conversation !== null && app(\App\Services\Chat\ChatAccess::class)->canView($user, $conversation);
});

// Chat: each person's own channel, used to refresh unread badges.
\Illuminate\Support\Facades\Broadcast::channel('chat.user.{id}', fn ($user, $id) => (int) $user->id === (int) $id);
