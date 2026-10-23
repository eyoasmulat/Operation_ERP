<?php

namespace App\Services\Chat;

use App\Models\Conversation;
use App\Models\ConversationParticipant;
use App\Models\User;
use Illuminate\Database\Eloquent\Collection;

/** The display name of each conversation for one viewer (the other person's name for direct chats). */
final class ConversationTitles
{
    /**
     * @param  Collection<int, Conversation>  $conversations
     * @return array<int, string> conversation id => title
     */
    public function for(Collection $conversations, User $viewer): array
    {
        $conversations->loadMissing(['project:id,name', 'organizationalUnit:id,name']);

        $partners = ConversationParticipant::query()
            ->whereIn('conversation_id', $conversations->where('type', Conversation::TYPE_DIRECT)->pluck('id'))
            ->where('user_id', '!=', $viewer->getKey())
            ->with('user:id,name')
            ->get()
            ->mapWithKeys(fn (ConversationParticipant $p) => [$p->conversation_id => $p->user?->name])
            ->all();

        $titles = [];

        foreach ($conversations as $c) {
            $titles[$c->id] = match ($c->type) {
                Conversation::TYPE_DIRECT => $partners[$c->id] ?? 'Direct message',
                Conversation::TYPE_GROUP => $c->name ?? 'Group',
                default => $c->name ?? $c->project?->name ?? $c->organizationalUnit?->name ?? 'Channel',
            };
        }

        return $titles;
    }
}
