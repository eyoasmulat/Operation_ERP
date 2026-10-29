<?php

namespace App\Services\Chat;

use App\Models\Conversation;
use App\Models\Message;
use App\Models\User;
use App\Services\Audit\AuditTrail;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Group conversations: a name, an explicit member list and one owner (the creator).
 * Leaving or being removed only sets left_at, so history stays for audit and the person simply loses access.
 * People added later only see messages sent after they joined (visible_from_message_id).
 */
final class GroupChats
{
    public function __construct(
        private readonly ChatAccess $access,
        private readonly ChatNotifier $notifier,
        private readonly AuditTrail $audit,
    ) {}

    public static function maxMembers(): int
    {
        return max(2, (int) config('chat.groups.max_members', 50));
    }

    /** @param  list<int|string>  $memberIds */
    public function create(User $creator, string $name, array $memberIds): Conversation
    {
        $others = $this->eligible($memberIds, $creator, 'member_ids');

        if ($others->isEmpty()) {
            throw ValidationException::withMessages(['member_ids' => 'Pick at least one other person.']);
        }

        if ($others->count() + 1 > self::maxMembers()) {
            throw ValidationException::withMessages(['member_ids' => 'A group can have at most '.self::maxMembers().' people.']);
        }

        $group = DB::transaction(function () use ($creator, $name, $others): Conversation {
            $now = now();

            $group = Conversation::query()->create([
                'type' => Conversation::TYPE_GROUP,
                'name' => $name,
                'created_by' => $creator->getKey(),
                'last_message_at' => $now,
            ]);

            DB::table('conversation_participants')->insert(
                collect([$creator->getKey()])->merge($others->pluck('id'))->map(fn ($id) => [
                    'conversation_id' => $group->id,
                    'user_id' => $id,
                    'joined_at' => $now,
                    'visible_from_message_id' => 0,
                    'created_at' => $now,
                    'updated_at' => $now,
                ])->all(),
            );

            return $group;
        });

        $this->audit->record('chat.group_created', $group, null, [
            'name' => $group->name,
            'member_ids' => collect([$creator->getKey()])->merge($others->pluck('id'))->values()->all(),
        ], null, $creator);

        foreach ($others as $member) {
            $this->audit->record('chat.member_added', $group, null, [
                'user_id' => $member->getKey(),
                'name' => $member->name,
            ], null, $creator);
        }

        $this->notifier->groupAdded($group, $creator, $others);

        return $group;
    }

    /**
     * @param  list<int|string>  $userIds
     * @return Collection<int, User> the people who were really added (not already members)
     */
    public function addMembers(Conversation $group, User $actor, array $userIds): Collection
    {
        $users = $this->eligible($userIds, $actor, 'user_ids');

        $added = DB::transaction(function () use ($group, $users): Collection {
            // Serialise concurrent adds so the member limit cannot be exceeded.
            Conversation::query()->whereKey($group->id)->lockForUpdate()->first();

            $existing = DB::table('conversation_participants')
                ->where('conversation_id', $group->id)
                ->whereIn('user_id', $users->pluck('id')->all())
                ->get()
                ->keyBy('user_id');

            $toAdd = $users->reject(function (User $user) use ($existing): bool {
                $row = $existing->get($user->getKey());

                return $row !== null && $row->left_at === null;
            })->values();

            if ($toAdd->isEmpty()) {
                return $toAdd;
            }

            $active = DB::table('conversation_participants')
                ->where('conversation_id', $group->id)
                ->whereNull('left_at')
                ->count();

            if ($active + $toAdd->count() > self::maxMembers()) {
                throw ValidationException::withMessages(['user_ids' => 'A group can have at most '.self::maxMembers().' people.']);
            }

            $latest = (int) Message::withTrashed()->where('conversation_id', $group->id)->max('id');
            $now = now();

            foreach ($toAdd as $user) {
                $values = [
                    'joined_at' => $now,
                    'left_at' => null,
                    'muted_at' => null,
                    'visible_from_message_id' => $latest,
                    'last_read_message_id' => $latest > 0 ? $latest : null,
                    'updated_at' => $now,
                ];

                if ($existing->has($user->getKey())) {
                    DB::table('conversation_participants')
                        ->where('conversation_id', $group->id)
                        ->where('user_id', $user->getKey())
                        ->update($values);
                } else {
                    DB::table('conversation_participants')->insert($values + [
                        'conversation_id' => $group->id,
                        'user_id' => $user->getKey(),
                        'created_at' => $now,
                    ]);
                }
            }

            return $toAdd;
        });

        foreach ($added as $member) {
            $this->audit->record('chat.member_added', $group, null, [
                'user_id' => $member->getKey(),
                'name' => $member->name,
            ], null, $actor);
        }

        if ($added->isNotEmpty()) {
            $this->notifier->groupAdded($group, $actor, $added);
        }

        return $added;
    }

    public function rename(Conversation $group, string $name): Conversation
    {
        abort_unless($group->isGroup(), 404);
        abort_unless($group->archived_at === null, 422, 'Archived groups cannot be renamed.');

        $group->forceFill(['name' => $name])->save();

        return $group->refresh();
    }

    public function archive(Conversation $conversation, User $actor): Conversation
    {
        abort_unless($conversation->archived_at === null, 422, 'Already archived.');

        $conversation->forceFill(['archived_at' => now()])->save();

        $action = $conversation->isGroup() ? 'chat.group_archived' : 'chat.channel_archived';
        $this->audit->record($action, $conversation, null, [
            'name' => $conversation->name,
            'type' => $conversation->type,
        ], null, $actor);

        return $conversation->refresh();
    }

    public function restore(Conversation $conversation, User $actor): Conversation
    {
        abort_unless($conversation->archived_at !== null, 422, 'This conversation is not archived.');

        $conversation->forceFill(['archived_at' => null])->save();

        $this->audit->record('chat.conversation_restored', $conversation, null, [
            'name' => $conversation->name,
            'type' => $conversation->type,
        ], null, $actor);

        return $conversation->refresh();
    }

    /** The person loses access at once. Their old messages stay in the history. */
    public function removeMember(Conversation $group, User $target, User $actor): void
    {
        $changed = DB::table('conversation_participants')
            ->where('conversation_id', $group->id)
            ->where('user_id', $target->getKey())
            ->whereNull('left_at')
            ->update(['left_at' => now(), 'updated_at' => now()]);

        abort_if($changed === 0, 404);

        $this->audit->record('chat.member_removed', $group, [
            'user_id' => $target->getKey(),
            'name' => $target->name,
        ], null, null, $actor);
    }

    public function memberCount(Conversation $group): int
    {
        return DB::table('conversation_participants')
            ->where('conversation_id', $group->id)
            ->whereNull('left_at')
            ->count();
    }

    /**
     * @param  list<int|string>  $ids
     * @return Collection<int, User>
     */
    private function eligible(array $ids, User $actor, string $field): Collection
    {
        $ids = collect($ids)
            ->map(fn ($id) => (int) $id)
            ->filter(fn (int $id) => $id > 0 && $id !== (int) $actor->getKey())
            ->unique()
            ->values();

        $users = User::query()->whereIn('id', $ids->all())->get()
            ->filter(fn (User $user) => $this->access->canUse($user))
            ->values();

        // One message for "missing" and "cannot use chat", so ids cannot be probed.
        if ($users->count() !== $ids->count()) {
            throw ValidationException::withMessages([$field => 'One or more of the people you picked cannot be added to a chat.']);
        }

        return $users;
    }
}
