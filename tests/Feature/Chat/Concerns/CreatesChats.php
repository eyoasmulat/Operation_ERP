<?php

namespace Tests\Feature\Chat\Concerns;

use App\Models\User;
use App\Notifications\OperationalAlert;
use Illuminate\Support\Facades\Notification;

/** Helpers shared by the group, search and notification tests. The test class must also use InteractsWithAccessControl. */
trait CreatesChats
{
    /** @param  list<string>  $extraPermissions */
    protected function chatUser(string $name, array $extraPermissions = []): User
    {
        $user = $this->userWithPermissions(array_merge(['chat.view', 'chat.send', 'projects.view'], $extraPermissions));
        $user->update(['name' => $name]);

        return $user;
    }

    protected function direct(User $from, User $to): int
    {
        return $this->actingAs($from)->postJson("/chat/direct/{$to->id}")->assertSuccessful()->json('id');
    }

    /** @param  list<User>  $members */
    protected function group(User $creator, array $members, string $name = 'Site team'): int
    {
        return $this->actingAs($creator)
            ->postJson('/chat/groups', ['name' => $name, 'member_ids' => array_map(fn (User $u) => $u->id, $members)])
            ->assertCreated()
            ->json('id');
    }

    /** @param  array<string, mixed>  $extra */
    protected function say(User $from, int $conversation, string $body, array $extra = []): int
    {
        return $this->actingAs($from)
            ->postJson("/chat/{$conversation}/messages", ['body' => $body] + $extra)
            ->assertCreated()
            ->json('data.id');
    }

    protected function alerts(User $user, string $eventKey): int
    {
        return Notification::sent($user, OperationalAlert::class)
            ->filter(fn (OperationalAlert $alert) => $alert->eventKey === $eventKey)
            ->count();
    }
}
