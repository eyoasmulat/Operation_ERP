<?php

use App\Models\Conversation;
use App\Services\Chat\ChatAccess;
use App\Services\Dashboard\DashboardRealtime;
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

// Dashboard: zero-data live invalidation channels scoped by user, unit membership/leadership, or global reach.
Broadcast::channel('dashboard.user.{id}', fn ($user, $id) => (int) $user->id === (int) $id);
Broadcast::channel('dashboard.unit.{unitId}', fn ($user, $unitId) => app(DashboardRealtime::class)->canListenUnit($user, (int) $unitId));
Broadcast::channel('dashboard.global', fn ($user) => app(DashboardRealtime::class)->canListenGlobal($user));
