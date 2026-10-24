<?php

namespace App\Services\Chat;

use App\Models\Conversation;
use App\Models\ConversationParticipant;
use App\Models\Message;
use App\Models\User;
use App\Services\Notifications\NotificationDispatcher;
use App\Services\Notifications\NotificationEventPolicy;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Chat plugs into the notification module instead of sending anything itself, so admins and people
 * can switch these events off exactly like mentions.
 *
 *  - chat.message: only for direct chats and groups (channels already have mentions), and only when a
 *    conversation goes from read to unread for someone. A busy chat does not ping on every message.
 *  - chat.group_added: once for each person who is added to a group.
 */
final class ChatNotifier
{
    public function __construct(
        private readonly ChatAccess $access,
        private readonly NotificationDispatcher $dispatcher,
        private readonly NotificationEventPolicy $policy,
    ) {}

    /** @param  list<int>  $skipUserIds people who already got a mention alert for this message */
    public function messageSent(Message $message, Conversation $conversation, User $author, array $skipUserIds = []): void
    {
        if (! in_array($conversation->type, [Conversation::TYPE_DIRECT, Conversation::TYPE_GROUP], true)) {
            return;
        }

        $candidateIds = ConversationParticipant::query()
            ->where('conversation_id', $conversation->id)
            ->whereNull('left_at')
            ->whereNull('muted_at')
            ->where('user_id', '!=', $author->getKey())
            ->whereNotIn('user_id', $skipUserIds)
            ->pluck('user_id')
            ->map(fn ($id) => (int) $id);

        if ($candidateIds->isEmpty()) {
            return;
        }

        // People who already have something unread (from someone else, before this message) are not pinged again.
        $alreadyUnread = DB::table('conversation_participants as cp')
            ->where('cp.conversation_id', $conversation->id)
            ->whereIn('cp.user_id', $candidateIds->all())
            ->whereExists(fn ($m) => $m->from('messages as m')
                ->select(DB::raw(1))
                ->whereColumn('m.conversation_id', 'cp.conversation_id')
                ->whereColumn('m.user_id', '!=', 'cp.user_id')
                ->where('m.id', '<', $message->id)
                ->whereNull('m.deleted_at')
                ->whereRaw('m.id > COALESCE(cp.last_read_message_id, 0)')
                ->whereColumn('m.id', '>', 'cp.visible_from_message_id'))
            ->pluck('cp.user_id')
            ->map(fn ($id) => (int) $id);

        $users = User::query()
            ->whereIn('id', $candidateIds->diff($alreadyUnread)->values()->all())
            ->get()
            ->filter(fn (User $user) => $this->access->canView($user, $conversation))
            ->values()
            ->all();

        if ($users === []) {
            return;
        }

        $message->loadMissing('attachments');
        $preview = trim($message->body) !== '' ? Str::limit($message->body, 140) : 'Sent an attachment';
        $title = $conversation->isGroup()
            ? "{$author->name} in {$conversation->name}"
            : "{$author->name} sent you a message";

        $this->dispatcher->send(
            'chat.message',
            $this->policy->resolveUsers('chat.message', ['chat_members' => $users]),
            $title,
            $preview,
            '/chat?conversation='.$conversation->id,
            ['conversation_id' => $conversation->id, 'message_id' => $message->id],
            'message',
            $message->id,
            'chat.message:'.$message->id,
        );
    }

    /** @param  Collection<int, User>  $added */
    public function groupAdded(Conversation $group, User $actor, Collection $added): void
    {
        $users = $added->reject(fn (User $user) => $user->is($actor))->values()->all();

        if ($users === []) {
            return;
        }

        $this->dispatcher->send(
            'chat.group_added',
            $this->policy->resolveUsers('chat.group_added', ['added' => $users]),
            "{$actor->name} added you to the group {$group->name}",
            'Open the chat to join the conversation.',
            '/chat?conversation='.$group->id,
            ['conversation_id' => $group->id],
            'conversation',
            $group->id,
            'chat.group_added:'.$group->id.':'.now()->timestamp,
        );
    }
}
