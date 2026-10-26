<?php

namespace App\Services\Chat;

use App\Models\Conversation;
use App\Models\Message;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Searches message text and attached file names, but only inside conversations the person may open.
 * The conversation filter is the same ChatAccess::constrain() the conversation list uses, and groups add
 * the "only messages since you joined" rule, so search can never show more than the chat itself would.
 */
final class ChatSearch
{
    public const MIN_LENGTH = 2;

    public function __construct(
        private readonly ChatAccess $access,
        private readonly ConversationTitles $titles,
    ) {}

    /** @return list<array<string, mixed>> */
    public function search(User $user, string $term): array
    {
        $term = mb_strtolower(trim($term));

        if (mb_strlen($term) < self::MIN_LENGTH) {
            return [];
        }

        $like = '%'.addcslashes($term, '%_\\').'%';
        $userId = (int) $user->getKey();

        $visible = $this->access->constrain(Conversation::query(), $user)
            ->whereNull('conversations.archived_at')
            ->select('conversations.id');

        $messages = Message::query()
            ->whereIn('messages.conversation_id', $visible)
            ->where(fn ($q) => $q
                ->whereNotExists(fn ($c) => $c->from('conversations as g')
                    ->select(DB::raw(1))
                    ->whereColumn('g.id', 'messages.conversation_id')
                    ->where('g.type', Conversation::TYPE_GROUP))
                ->orWhereExists(fn ($p) => $p->from('conversation_participants as cp')
                    ->select(DB::raw(1))
                    ->whereColumn('cp.conversation_id', 'messages.conversation_id')
                    ->where('cp.user_id', $userId)
                    ->whereNull('cp.left_at')
                    ->whereColumn('messages.id', '>', 'cp.visible_from_message_id')))
            ->where(fn ($q) => $q
                ->whereRaw("LOWER(messages.body) LIKE ? ESCAPE '\\'", [$like])
                ->orWhereExists(fn ($a) => $a->from('message_attachments as ma')
                    ->select(DB::raw(1))
                    ->whereColumn('ma.message_id', 'messages.id')
                    ->whereRaw("LOWER(ma.original_name) LIKE ? ESCAPE '\\'", [$like])))
            ->with(['author:id,name', 'attachments'])
            ->orderByDesc('messages.id')
            ->limit(max(1, (int) config('chat.search.limit', 30)))
            ->get();

        if ($messages->isEmpty()) {
            return [];
        }

        $conversations = Conversation::query()
            ->whereIn('id', $messages->pluck('conversation_id')->unique()->all())
            ->get();
        $titles = $this->titles->for($conversations, $user);
        $types = $conversations->pluck('type', 'id');

        return $messages->map(function (Message $m) use ($term, $titles, $types): array {
            $file = $m->attachments->first(fn ($a) => mb_stripos((string) $a->original_name, $term) !== false);

            return [
                'message_id' => $m->id,
                'conversation_id' => $m->conversation_id,
                'conversation_title' => $titles[$m->conversation_id] ?? 'Conversation',
                'conversation_type' => $types[$m->conversation_id] ?? null,
                'author' => $m->author?->name,
                'snippet' => $this->snippet((string) $m->body, $term),
                'matched_file' => $file?->original_name,
                'created_at' => $m->created_at?->toIso8601String(),
            ];
        })->values()->all();
    }

    /** A short window of the text around the first hit. */
    private function snippet(string $body, string $term): string
    {
        $body = trim(preg_replace('/\s+/u', ' ', $body) ?? '');
        $pos = mb_stripos($body, $term);

        if ($pos === false || mb_strlen($body) <= 160) {
            return Str::limit($body, 160);
        }

        $start = max(0, $pos - 50);
        $text = mb_substr($body, $start, 160);

        return ($start > 0 ? '…' : '').$text.($start + 160 < mb_strlen($body) ? '…' : '');
    }
}
