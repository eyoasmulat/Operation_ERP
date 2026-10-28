<?php

namespace App\Http\Controllers\Chat;

use App\Events\ChatMessageSent;
use App\Http\Controllers\Controller;
use App\Models\Conversation;
use App\Models\ConversationParticipant;
use App\Models\Message;
use App\Models\User;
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
    ) {}

    /** The conversations the person may open, newest activity first, with unread counts. */
    public function conversations(Request $request): JsonResponse
    {
        $this->authorize('viewAny', Conversation::class);
        $user = $request->user();

        // Created on page load and every minute (?sync=1), not on every poll.
        if ($request->boolean('sync')) {
            $this->channels->ensureFor($user);
        }

        $rows = $this->access->constrain(Conversation::query(), $user)
            ->whereNull('conversations.archived_at')
            ->with(['project:id,name', 'organizationalUnit:id,name'])
            ->orderByDesc('conversations.last_message_at')
            ->orderByDesc('conversations.id')
            ->limit(200)
            ->get();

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

        return response()->json([
            'data' => $rows->map(function (Conversation $c) use ($participants, $titles, $memberCounts, $user): array {
                $participant = $participants->get($c->id);
                $read = (int) ($participant?->last_read_message_id ?? 0);
                // In a group, messages from before the person joined never count as unread.
                $floor = $c->isGroup() ? (int) ($participant?->visible_from_message_id ?? 0) : 0;

                return [
                    'id' => $c->id,
                    'type' => $c->type,
                    'title' => $titles[$c->id] ?? 'Conversation',
                    'last_message_at' => $c->last_message_at?->toIso8601String(),
                    'unread' => Message::query()
                        ->where('conversation_id', $c->id)
                        ->where('user_id', '!=', $user->id)
                        ->where('id', '>', max($read, $floor))
                        ->count(),
                    'member_count' => $c->isGroup() ? (int) ($memberCounts[$c->id] ?? 0) : null,
                    'can_manage_members' => $c->isGroup() && (int) $c->created_by === (int) $user->id,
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

    /** Polling: ?after={id} returns only newer messages; without it, the latest 50. */
    public function messages(Request $request, Conversation $conversation): JsonResponse
    {
        $this->authorize('view', $conversation);

        $after = $request->integer('after');
        // Groups: people added later never see what was said before they joined.
        $floor = $this->access->firstVisibleMessageId($request->user(), $conversation);

        $query = Message::query()
            ->where('conversation_id', $conversation->id)
            ->where('id', '>', $floor)
            ->with(['author:id,name', 'mentions:id,message_id,user_id', 'links', 'attachments']);

        $messages = $after > 0
            ? $query->where('id', '>', $after)->orderBy('id')->limit(100)->get()
            : $query->orderByDesc('id')->limit(50)->get()->reverse()->values();

        // Every link is checked against the VIEWER's own access to that record, on every read.
        $cards = $this->links->resolveFor($messages, $request->user());

        return response()->json(['data' => $messages->map(fn (Message $m) => $this->present($m, $cards[$m->id] ?? []))->values()]);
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
