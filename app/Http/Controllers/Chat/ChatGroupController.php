<?php

namespace App\Http\Controllers\Chat;

use App\Http\Controllers\Controller;
use App\Models\Conversation;
use App\Models\User;
use App\Services\Chat\ChannelProvisioner;
use App\Services\Chat\GroupChats;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * Group conversations and channel management. Anyone with chat.send can create a group; only the
 * creator adds or removes people. Channel create/archive needs chat.manage.
 */
class ChatGroupController extends Controller
{
    public function __construct(
        private readonly GroupChats $groups,
        private readonly ChannelProvisioner $channels,
    ) {}

    public function store(Request $request): JsonResponse
    {
        $this->authorize('create', Conversation::class);

        $data = $request->validate([
            'name' => ['required', 'string', 'min:2', 'max:'.(int) config('chat.groups.name_max', 120)],
            'member_ids' => ['required', 'array', 'min:1', 'max:'.(GroupChats::maxMembers() - 1)],
            'member_ids.*' => ['integer', 'min:1', 'distinct'],
        ]);

        $group = $this->groups->create($request->user(), trim($data['name']), $data['member_ids']);

        return response()->json($this->present($group, $request->user()), 201);
    }

    public function channelOptions(Request $request): JsonResponse
    {
        $this->authorize('createChannel', Conversation::class);

        return response()->json(['data' => $this->channels->optionsForCreate($request->user())]);
    }

    public function storeChannel(Request $request): JsonResponse
    {
        $this->authorize('createChannel', Conversation::class);

        $data = $request->validate([
            'name' => ['nullable', 'string', 'min:2', 'max:120'],
            'project_id' => ['nullable', 'integer', 'min:1', 'required_without:organizational_unit_id', 'prohibits:organizational_unit_id'],
            'organizational_unit_id' => ['nullable', 'integer', 'min:1', 'required_without:project_id', 'prohibits:project_id'],
        ]);

        $channel = $this->channels->createManual(
            $request->user(),
            (string) ($data['name'] ?? ''),
            isset($data['project_id']) ? (int) $data['project_id'] : null,
            isset($data['organizational_unit_id']) ? (int) $data['organizational_unit_id'] : null,
        );

        return response()->json([
            'id' => $channel->id,
            'name' => $channel->name,
            'type' => $channel->type,
            'project_id' => $channel->project_id,
            'organizational_unit_id' => $channel->organizational_unit_id,
        ], 201);
    }

    /** The members of a group, for people who are in it. */
    public function show(Request $request, Conversation $conversation): JsonResponse
    {
        $this->authorizeGroup($conversation, 'view');

        $members = DB::table('conversation_participants as cp')
            ->join('users', 'users.id', '=', 'cp.user_id')
            ->where('cp.conversation_id', $conversation->id)
            ->whereNull('cp.left_at')
            ->orderBy('users.name')
            ->get(['users.id', 'users.name'])
            ->map(fn ($row) => [
                'id' => (int) $row->id,
                'name' => (string) $row->name,
                'is_creator' => (int) $row->id === (int) $conversation->created_by,
            ])
            ->values();

        return response()->json($this->present($conversation, $request->user()) + ['members' => $members]);
    }

    public function addMembers(Request $request, Conversation $conversation): JsonResponse
    {
        $this->authorizeGroup($conversation, 'manageMembers');

        $data = $request->validate([
            'user_ids' => ['required', 'array', 'min:1', 'max:'.(GroupChats::maxMembers() - 1)],
            'user_ids.*' => ['integer', 'min:1', 'distinct'],
        ]);

        $added = $this->groups->addMembers($conversation, $request->user(), $data['user_ids']);

        return response()->json($this->present($conversation, $request->user()) + [
            'added_user_ids' => $added->pluck('id')->map(fn ($id) => (int) $id)->values(),
        ]);
    }

    /** The creator removes someone, or a member removes themselves (leaves). */
    public function removeMember(Request $request, Conversation $conversation, User $user): JsonResponse
    {
        $this->authorizeGroup($conversation, $user->is($request->user()) ? 'leave' : 'manageMembers');

        $this->groups->removeMember($conversation, $user, $request->user());

        return response()->json(['member_count' => $this->groups->memberCount($conversation)]);
    }

    public function rename(Request $request, Conversation $conversation): JsonResponse
    {
        $this->authorize('rename', $conversation);

        $data = $request->validate([
            'name' => ['required', 'string', 'min:2', 'max:'.(int) config('chat.groups.name_max', 120)],
        ]);

        $group = $this->groups->rename($conversation, trim($data['name']));

        return response()->json($this->present($group, $request->user()));
    }

    public function archive(Request $request, Conversation $conversation): JsonResponse
    {
        $this->authorize('archive', $conversation);

        $archived = $this->groups->archive($conversation, $request->user());

        return response()->json([
            'id' => $archived->id,
            'archived_at' => $archived->archived_at?->toIso8601String(),
        ]);
    }

    public function restore(Request $request, Conversation $conversation): JsonResponse
    {
        $this->authorize('restore', $conversation);

        $restored = $this->groups->restore($conversation, $request->user());

        return response()->json([
            'id' => $restored->id,
            'archived_at' => null,
            'type' => $restored->type,
            'name' => $restored->name,
        ]);
    }

    /**
     * Strangers and removed members get 403 for every group; only a real member of a non-group
     * conversation gets 404 here, so the type of a conversation is never revealed to outsiders.
     */
    private function authorizeGroup(Conversation $conversation, string $ability): void
    {
        $this->authorize('view', $conversation);
        abort_unless($conversation->isGroup(), 404);

        if ($ability !== 'view') {
            $this->authorize($ability, $conversation);
        }
    }

    /** @return array<string, mixed> */
    private function present(Conversation $group, User $viewer): array
    {
        $isCreator = (int) $group->created_by === (int) $viewer->id;
        $active = $group->archived_at === null;

        return [
            'id' => $group->id,
            'name' => $group->name,
            'type' => $group->type,
            'member_count' => $this->groups->memberCount($group),
            'can_manage_members' => $isCreator && $active,
            'can_rename' => $isCreator && $active,
            'can_archive' => $isCreator && $active,
            'can_restore' => $isCreator && ! $active,
        ];
    }
}
