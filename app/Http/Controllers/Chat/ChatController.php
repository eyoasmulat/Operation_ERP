<?php

namespace App\Http\Controllers\Chat;

use App\Events\ChatMessageSent;
use App\Http\Controllers\Controller;
use App\Models\Conversation;
use App\Models\ConversationParticipant;
use App\Models\Message;
use App\Models\User;
use App\Services\Audit\AuditTrail;
use App\Services\Chat\ChannelProvisioner;
use App\Services\Chat\ChatAccess;
use App\Services\Chat\ChatAttachmentService;
use App\Services\Chat\ChatMembers;
use App\Services\Chat\ChatNotifier;
use App\Services\Chat\ConversationTitles;
use App\Services\Chat\MentionService;
use App\Services\Chat\RecordLinkService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Throwable;

class ChatController extends Controller
{
    public function __construct(
        private readonly ChatAccess $access,
        private readonly ChannelProvisioner $channels,
        private readonly MentionService $mentions,
        private readonly ChatMembers $members,
        private readonly RecordLinkService $links,
        private readonly ChatAttachmentService $attachments,
        private readonly ConversationTitles $titles,
        private readonly ChatNotifier $notifier,
        private readonly AuditTrail $audit,
    ) {}

    /** The conversations the person may open, newest activity first, with unread counts. */
    public function conversations(Request $request): JsonResponse
    {
        $this->authorize('viewAny', Conversation::class);
        $user = $request->user();
        $archivedOnly = $request->boolean('archived');

        // Created on page load and every minute (?sync=1), not on every poll.
        if ($request->boolean('sync') && ! $archivedOnly) {
            $this->channels->ensureFor($user);
        }

        $query = $this->access->constrain(Conversation::query(), $user)
            ->with(['project:id,name', 'organizationalUnit:id,name']);

        if ($archivedOnly) {
            $query->whereNotNull('conversations.archived_at');
        } else {
            $query->whereNull('conversations.archived_at');
        }

        $rows = $query
            ->orderByDesc('conversations.last_message_at')
            ->orderByDesc('conversations.id')
            ->limit(200)
            ->get();

        if ($archivedOnly) {
            $rows = $rows->filter(fn (Conversation $c) => $user->can('restore', $c))->values();
        }

        $participants = ConversationParticipant::query()
            ->where('user_id', $user->id)
            ->whereIn('conversation_id', $rows->pluck('id'))
            ->get()
            ->keyBy('conversation_id');

        $titles = $this->titles->for($rows, $user);

        $memberCounts = DB::table('conversation_participants')
            ->whereIn('conversation_id', $rows->where('type', Conversation::TYPE_GROUP)->pluck('id'))
            ->whereNull('left_at')
            ->groupBy('conversation_id')
            ->selectRaw('conversation_id, count(*) as total')
            ->pluck('total', 'conversation_id');

        $unread = $archivedOnly ? [] : $this->unreadCounts($rows->pluck('id')->all(), (int) $user->id);

        return response()->json([
            'data' => $rows->map(function (Conversation $c) use ($titles, $memberCounts, $unread, $user, $participants): array {
                $mine = $participants->get($c->id);

                return [
                    'id' => $c->id,
                    'type' => $c->type,
                    'title' => $titles[$c->id] ?? 'Conversation',
                    'last_message_at' => $c->last_message_at?->toIso8601String(),
                    'unread' => (int) ($unread[$c->id] ?? 0),
                    'muted' => $mine?->muted_at !== null,
                    'member_count' => $c->isGroup() ? (int) ($memberCounts[$c->id] ?? 0) : null,
                    'can_manage_members' => $c->isGroup() && (int) $c->created_by === (int) $user->id && $c->archived_at === null,
                    'can_rename' => $c->isGroup() && (int) $c->created_by === (int) $user->id && $c->archived_at === null,
                    'can_archive' => $c->archived_at === null && (
                        ($c->isGroup() && (int) $c->created_by === (int) $user->id)
                        || ($c->type === Conversation::TYPE_CHANNEL && $user->can('chat.manage'))
                    ),
                    'can_restore' => $c->archived_at !== null && $user->can('restore', $c),
                    'archived' => $c->archived_at !== null,
                ];
            })->values(),
        ]);
    }

    /** Open (or create) the direct chat with another person. One pair never gets two chats. */
    public function openDirect(Request $request, User $user): JsonResponse
    {
        $me = $request->user();
        $this->authorize('create', Conversation::class);

        abort_if($user->is($me), 422, 'You cannot message yourself.');
        // The other person must be able to use chat too (deactivated accounts and inactive roles fail this).
        abort_unless($user->can('chat.view'), 403);

        $conversation = Conversation::query()->firstOrCreate(
            ['direct_key' => Conversation::directKey($me->id, $user->id)],
            ['type' => Conversation::TYPE_DIRECT, 'created_by' => $me->id],
        );

        foreach ([$me->id, $user->id] as $id) {
            $participant = ConversationParticipant::query()->firstOrCreate(
                ['conversation_id' => $conversation->id, 'user_id' => $id],
                ['joined_at' => now()],
            );
            if ($participant->left_at !== null && $id === $me->id) {
                $participant->update(['left_at' => null]);
            }
        }

        return response()->json(['id' => $conversation->id], $conversation->wasRecentlyCreated ? 201 : 200);
    }

    /**
     * Message window for a conversation.
     * - (default) latest 50
     * - ?after={id} newer than id (polling)
     * - ?before={id} older than id (load earlier history)
     * - ?around={id} a window centred on that message (search jump)
     */
    public function messages(Request $request, Conversation $conversation): JsonResponse
    {
        $this->authorize('view', $conversation);

        $after = $request->integer('after');
        $before = $request->integer('before');
        $around = $request->integer('around');
        // Groups: people added later never see what was said before they joined.
        $floor = $this->access->firstVisibleMessageId($request->user(), $conversation);

        $base = Message::query()
            ->where('conversation_id', $conversation->id)
            ->where('id', '>', $floor)
            ->with(['author:id,name', 'mentions:id,message_id,user_id', 'links', 'attachments']);

        $hasMoreBefore = false;
        $focusId = null;

        if ($around > $floor) {
            $focusId = $around;
            $beforeRows = (clone $base)->where('id', '<=', $around)->orderByDesc('id')->limit(26)->get()->reverse()->values();
            $afterRows = (clone $base)->where('id', '>', $around)->orderBy('id')->limit(25)->get();
            $messages = $beforeRows->concat($afterRows)->values();
            $oldest = $messages->first()?->id;
            $hasMoreBefore = $oldest !== null && (clone $base)->where('id', '<', $oldest)->exists();
        } elseif ($before > 0) {
            $messages = (clone $base)->where('id', '<', $before)->orderByDesc('id')->limit(50)->get()->reverse()->values();
            $oldest = $messages->first()?->id;
            $hasMoreBefore = $oldest !== null && (clone $base)->where('id', '<', $oldest)->exists();
        } elseif ($after > 0) {
            $messages = (clone $base)->where('id', '>', $after)->orderBy('id')->limit(100)->get();
        } else {
            $messages = (clone $base)->orderByDesc('id')->limit(50)->get()->reverse()->values();
            $oldest = $messages->first()?->id;
            $hasMoreBefore = $oldest !== null && (clone $base)->where('id', '<', $oldest)->exists();
        }

        // Every link is checked against the VIEWER's own access to that record, on every read.
        $cards = $this->links->resolveFor($messages, $request->user());

        return response()->json([
            'data' => $messages->map(fn (Message $m) => $this->present($m, $cards[$m->id] ?? []))->values(),
            'has_more_before' => $hasMoreBefore,
            'focus_message_id' => $focusId,
        ]);
    }

    /**
     * Sends a message. Files arrive in the same multipart request (files[]), so there is never a
     * half-sent message and never an orphaned upload: everything is checked before anything is stored.
     * Uploading uses the same permission as writing (archived chats stay read-only).
     */
    public function send(Request $request, Conversation $conversation): JsonResponse
    {
        $this->authorize('send', $conversation);

        $maxKb = (int) config('chat.attachments.max_kb');
        $maxFiles = (int) config('chat.attachments.max_files');

        $data = $request->validate([
            'body' => ['nullable', 'required_without:files', 'string', 'max:5000'],
            'parent_message_id' => ['nullable', 'integer'],
            'mentions' => ['nullable', 'array', 'max:20'],
            'mentions.*' => ['integer'],
            'links' => ['nullable', 'array', 'max:'.RecordLinkService::MAX_PER_MESSAGE],
            'links.*.type' => ['required', 'string'],
            'links.*.id' => ['required', 'integer', 'min:1'],
            'files' => ['nullable', 'array', 'max:'.$maxFiles],
            'files.*' => ['file', 'max:'.$maxKb, 'mimes:'.implode(',', (array) config('chat.attachments.mimes'))],
        ], [
            'body.required_without' => 'Write a message or attach a file.',
            'files.max' => "You can attach up to {$maxFiles} files per message.",
            'files.*.file' => 'A file could not be uploaded. It may be larger than the server allows.',
            'files.*.uploaded' => 'A file could not be uploaded. It may be larger than the server allows.',
            'files.*.max' => 'Each file must be '.round($maxKb / 1024, 1).' MB or smaller.',
            'files.*.mimes' => 'That file type is not allowed.',
        ]);

        // Checked BEFORE the message exists: the sender must be allowed to see every record they link.
        $linked = $this->links->prepare($request->user(), $data['links'] ?? []);

        if (! empty($data['parent_message_id'])
            && ! Message::withTrashed()->where('conversation_id', $conversation->id)->whereKey($data['parent_message_id'])->exists()) {
            throw ValidationException::withMessages(['parent_message_id' => 'That message is not in this conversation.']);
        }

        // Files go to the private disk first; if the message cannot be saved they are removed again.
        $stored = $this->attachments->storeFiles($conversation, array_values(Arr::wrap($request->file('files', []))));

        try {
            $message = DB::transaction(function () use ($request, $conversation, $data, $stored): Message {
                $message = Message::query()->create([
                    'conversation_id' => $conversation->id,
                    'user_id' => $request->user()->id,
                    'parent_message_id' => $data['parent_message_id'] ?? null,
                    'body' => trim((string) ($data['body'] ?? '')),
                ]);

                $this->attachments->attach($message, $stored, $request->user());

                return $message;
            });
        } catch (Throwable $e) {
            $this->attachments->discard($stored);

            throw $e;
        }

        $conversation->forceFill(['last_message_at' => $message->created_at])->save();
        $this->moveReadPointer($conversation, $request->user(), $message->id);

        $mentioned = $this->mentions->record($message, $conversation, $request->user(), $data['mentions'] ?? []);
        $this->links->store($message, $linked);

        $message->load(['author:id,name', 'mentions:id,message_id,user_id', 'links', 'attachments']);

        // People who were @mentioned already got a mention alert, so they are not pinged twice.
        $this->notifier->messageSent($message, $conversation, $request->user(), $mentioned);

        $this->broadcastMessage($message, $conversation, $request->user());

        $cards = $this->links->resolveFor(collect([$message]), $request->user());

        return response()->json(['data' => $this->present($message, $cards[$message->id] ?? [])], 201);
    }

    public function updateMessage(Request $request, Conversation $conversation, Message $message): JsonResponse
    {
        abort_unless((int) $message->conversation_id === (int) $conversation->id, 404);
        $this->authorize('update', $message);

        $data = $request->validate([
            'body' => ['required', 'string', 'max:5000'],
        ]);

        $before = ['body' => $message->body];
        $body = trim($data['body']);

        abort_if($body === '' && $message->attachments()->doesntExist(), 422, 'Write a message or keep an attachment.');

        $message->forceFill([
            'body' => $body,
            'edited_at' => now(),
        ])->save();

        $this->audit->record('chat.message_edited', $message, $before, [
            'body' => $message->body,
            'conversation_id' => $conversation->id,
        ], null, $request->user());

        $message->load(['author:id,name', 'mentions:id,message_id,user_id', 'links', 'attachments']);
        $this->broadcastMessage($message, $conversation, $request->user());
        $cards = $this->links->resolveFor(collect([$message]), $request->user());

        return response()->json(['data' => $this->present($message, $cards[$message->id] ?? [])]);
    }

    public function destroyMessage(Request $request, Conversation $conversation, Message $message): JsonResponse
    {
        abort_unless((int) $message->conversation_id === (int) $conversation->id, 404);
        $this->authorize('delete', $message);

        $message->forceFill(['deleted_by' => $request->user()->id])->save();
        $message->delete();

        $this->audit->record('chat.message_deleted', $message, [
            'conversation_id' => $conversation->id,
            'body' => $message->body,
        ], null, null, $request->user());

        $this->broadcastMessage($message, $conversation, $request->user());

        return response()->json(['data' => ['id' => $message->id, 'deleted' => true]]);
    }

    public function mute(Request $request, Conversation $conversation): JsonResponse
    {
        $this->authorize('mute', $conversation);

        $participant = ConversationParticipant::query()->firstOrCreate(
            ['conversation_id' => $conversation->id, 'user_id' => $request->user()->id],
            ['joined_at' => now()],
        );
        $participant->forceFill(['muted_at' => now()])->save();

        return response()->json(['muted' => true]);
    }

    public function unmute(Request $request, Conversation $conversation): JsonResponse
    {
        $this->authorize('mute', $conversation);

        ConversationParticipant::query()
            ->where('conversation_id', $conversation->id)
            ->where('user_id', $request->user()->id)
            ->update(['muted_at' => null, 'updated_at' => now()]);

        return response()->json(['muted' => false]);
    }

    /** People who can be mentioned here: only those who can really open this conversation. */
    public function members(Request $request, Conversation $conversation): JsonResponse
    {
        $this->authorize('view', $conversation);

        if ($conversation->isGroup()) {
            return response()->json(['data' => $this->groupSuggestions($conversation, $request->user(), (string) $request->query('q', ''))]);
        }

        return response()->json([
            'data' => $this->members->suggest($conversation, $request->user(), (string) $request->query('q', '')),
        ]);
    }

    public function markRead(Request $request, Conversation $conversation): JsonResponse
    {
        $this->authorize('view', $conversation);

        $latest = (int) Message::query()->where('conversation_id', $conversation->id)->max('id');
        $this->moveReadPointer($conversation, $request->user(), $latest);

        return response()->json(['last_read_message_id' => $latest]);
    }

    /**
     * Tells connected browsers to fetch. Only ids go over the socket; the data is read through the normal
     * access-checked endpoint. A socket outage is reported but never stops a message from being sent.
     */
    private function broadcastMessage(Message $message, Conversation $conversation, User $author): void
    {
        $userIds = in_array($conversation->type, [Conversation::TYPE_DIRECT, Conversation::TYPE_GROUP], true)
            ? ConversationParticipant::query()
                ->where('conversation_id', $conversation->id)
                ->whereNull('left_at')
                ->where('user_id', '!=', $author->id)
                ->pluck('user_id')
                ->map(fn ($id) => (int) $id)
                ->all()
            : [];

        rescue(fn () => event(new ChatMessageSent($conversation->id, $message->id, $userIds)), null, true);
    }

    /**
     * Unread counts for many conversations in one query (respects group join floor + read pointer).
     *
     * @param  list<int>  $conversationIds
     * @return array<int, int>
     */
    private function unreadCounts(array $conversationIds, int $userId): array
    {
        if ($conversationIds === []) {
            return [];
        }

        return DB::table('messages as m')
            ->join('conversations as c', 'c.id', '=', 'm.conversation_id')
            ->leftJoin('conversation_participants as cp', function ($join) use ($userId): void {
                $join->on('cp.conversation_id', '=', 'm.conversation_id')
                    ->where('cp.user_id', '=', $userId)
                    ->whereNull('cp.left_at');
            })
            ->whereIn('m.conversation_id', $conversationIds)
            ->where('m.user_id', '!=', $userId)
            ->whereNull('m.deleted_at')
            // Portable "greater of two values" (pgsql has no scalar max(a,b); SQLite may lack GREATEST).
            ->whereRaw(
                'm.id > CASE
                    WHEN c.type = ? THEN
                        CASE
                            WHEN COALESCE(cp.last_read_message_id, 0) >= COALESCE(cp.visible_from_message_id, 0)
                                THEN COALESCE(cp.last_read_message_id, 0)
                            ELSE COALESCE(cp.visible_from_message_id, 0)
                        END
                    ELSE COALESCE(cp.last_read_message_id, 0)
                END',
                [Conversation::TYPE_GROUP],
            )
            ->groupBy('m.conversation_id')
            ->selectRaw('m.conversation_id, count(*) as total')
            ->pluck('total', 'conversation_id')
            ->map(fn ($n) => (int) $n)
            ->all();
    }

    /** The pointer only ever moves forward. Channels get their row the first time someone reads or writes. */
    private function moveReadPointer(Conversation $conversation, User $user, int $messageId): void
    {
        $participant = ConversationParticipant::query()->firstOrCreate(
            ['conversation_id' => $conversation->id, 'user_id' => $user->id],
            ['joined_at' => now()],
        );

        if ($messageId > (int) $participant->last_read_message_id) {
            $participant->update(['last_read_message_id' => $messageId]);
        }
    }

    /** @return list<array{id: int, name: string}> */
    private function groupSuggestions(Conversation $group, User $me, string $query): array
    {
        $term = mb_strtolower(trim($query));
        $like = '%'.addcslashes($term, '%_\\').'%';

        $ids = DB::table('conversation_participants')
            ->where('conversation_id', $group->id)
            ->whereNull('left_at')
            ->where('user_id', '!=', $me->id)
            ->pluck('user_id');

        return User::query()
            ->whereIn('id', $ids)
            ->when($term !== '', fn ($q) => $q->whereRaw("LOWER(name) LIKE ? ESCAPE '\\'", [$like]))
            ->orderBy('name')
            ->limit(8)
            ->get(['id', 'name'])
            ->map(fn (User $u) => ['id' => (int) $u->id, 'name' => (string) $u->name])
            ->values()
            ->all();
    }

    /** @return array<string, mixed> */
    private function present(Message $m, array $links = []): array
    {
        return [
            'id' => $m->id,
            'user_id' => $m->user_id,
            'author' => $m->author?->name,
            'body' => $m->body,
            'parent_message_id' => $m->parent_message_id,
            'created_at' => $m->created_at?->toIso8601String(),
            'edited_at' => $m->edited_at?->toIso8601String(),
            'mentioned_user_ids' => $m->relationLoaded('mentions') ? $m->mentions->pluck('user_id')->map(fn ($id) => (int) $id)->all() : [],
            'links' => $links,
            // Name, size and a link to the access-checked download route. Never the storage path.
            'attachments' => $m->relationLoaded('attachments')
                ? $m->attachments->map(fn ($a) => [
                    'id' => $a->id,
                    'name' => $a->original_name,
                    'size' => (int) $a->size,
                    'mime_type' => $a->mime_type,
                    'url' => route('chat.attachment', ['conversation' => $m->conversation_id, 'attachment' => $a->id], false),
                ])->values()->all()
                : [],
        ];
    }
}
