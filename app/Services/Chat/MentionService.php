<?php

namespace App\Services\Chat;

use App\Models\Conversation;
use App\Models\Message;
use App\Models\User;
use App\Services\Notifications\NotificationDispatcher;
use App\Services\Notifications\NotificationEventPolicy;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Saves who a message mentions and tells them through the notification module.
 * Only people who can open the conversation can be mentioned, so a mention never reveals
 * a private channel (or its text) to an outsider.
 */
final class MentionService
{
    public function __construct(
        private readonly ChatAccess $access,
        private readonly NotificationDispatcher $dispatcher,
        private readonly NotificationEventPolicy $policy,
    ) {}

    /**
     * @param  list<int|string>  $requested  user ids picked from the @ suggestions
     * @return list<int> the ids that were really mentioned
     */
    public function record(Message $message, Conversation $conversation, User $author, array $requested): array
    {
        $ids = collect($requested)
            ->map(fn ($id) => (int) $id)
            ->filter(fn (int $id) => $id > 0 && $id !== (int) $author->getKey())
            ->unique()
            ->take(20)
            ->values();

        if ($ids->isEmpty()) {
            return [];
        }

        $mentioned = User::query()->whereIn('id', $ids)->get()
            // The message must really contain "@Name", so a hidden id cannot ping someone silently.
            ->filter(fn (User $user) => mb_stripos($message->body, '@'.$user->name) !== false)
            ->filter(fn (User $user) => $this->access->canView($user, $conversation))
            ->values();

        if ($mentioned->isEmpty()) {
            return [];
        }

        DB::table('message_mentions')->insert($mentioned->map(fn (User $user) => [
            'message_id' => $message->id,
            'user_id' => $user->id,
            'created_at' => now(),
        ])->all());

        // Mentions still save for history, but muted people are not alerted.
        $muted = DB::table('conversation_participants')
            ->where('conversation_id', $conversation->id)
            ->whereIn('user_id', $mentioned->pluck('id'))
            ->whereNotNull('muted_at')
            ->whereNull('left_at')
            ->pluck('user_id')
            ->map(fn ($id) => (int) $id)
            ->all();
        $alertable = $mentioned->reject(fn (User $user) => in_array((int) $user->id, $muted, true))->values();

        if ($alertable->isNotEmpty()) {
            $where = $conversation->type === Conversation::TYPE_DIRECT
                ? 'a direct message'
                : '#'.($conversation->name ?? 'a channel');

            $this->dispatcher->send(
                'chat.mention',
                $this->policy->resolveUsers('chat.mention', ['mentioned' => $alertable->all()]),
                "{$author->name} mentioned you in {$where}",
                Str::limit($message->body, 140),
                '/chat?conversation='.$conversation->id,
                ['conversation_id' => $conversation->id, 'message_id' => $message->id],
                'message',
                $message->id,
                'chat.mention:'.$message->id,
            );
        }

        return $mentioned->pluck('id')->map(fn ($id) => (int) $id)->all();
    }
}
