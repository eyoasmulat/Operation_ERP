<?php

namespace Tests\Feature\Chat;

use App\Models\Conversation;
use App\Models\User;
use App\Services\Chat\ChatAccess;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\InteractsWithAccessControl;
use Tests\TestCase;

class ChatAccessTest extends TestCase
{
    use InteractsWithAccessControl;
    use RefreshDatabase;

    private function direct(User $a, User $b): Conversation
    {
        $c = Conversation::create([
            'type' => 'direct',
            'direct_key' => Conversation::directKey($a->id, $b->id),
        ]);
        $c->participants()->createMany([['user_id' => $a->id], ['user_id' => $b->id]]);

        return $c;
    }

    public function test_only_the_two_participants_can_open_a_direct_chat(): void
    {
        $a = $this->userWithPermissions(['chat.view', 'chat.send']);
        $b = $this->userWithPermissions(['chat.view', 'chat.send']);
        $outsider = $this->userWithPermissions(['chat.view', 'chat.send']);
        $c = $this->direct($a, $b);
        $access = app(ChatAccess::class);

        $this->assertTrue($access->canView($a, $c));
        $this->assertTrue($access->canView($b, $c));
        $this->assertFalse($access->canView($outsider, $c));
    }

    public function test_without_the_chat_permission_nothing_opens(): void
    {
        $a = $this->userWithPermissions(['chat.view', 'chat.send']);
        $b = $this->userWithPermissions(['chat.view']);
        $nobody = User::factory()->create();
        $c = $this->direct($a, $b);
        $access = app(ChatAccess::class);

        $this->assertFalse($access->canView($nobody, $c));
        $this->assertTrue($access->canView($b, $c));
        $this->assertFalse($access->canSend($b, $c), 'view-only users cannot send');
    }

    public function test_a_participant_who_left_loses_access_but_history_stays(): void
    {
        $a = $this->userWithPermissions(['chat.view', 'chat.send']);
        $b = $this->userWithPermissions(['chat.view', 'chat.send']);
        $c = $this->direct($a, $b);
        $c->participants()->where('user_id', $b->id)->update(['left_at' => now()]);

        $this->assertFalse(app(ChatAccess::class)->canView($b, $c));
        $this->assertSame(2, $c->participants()->count());
    }

    public function test_the_list_only_contains_reachable_conversations(): void
    {
        $a = $this->userWithPermissions(['chat.view']);
        $b = $this->userWithPermissions(['chat.view']);
        $c = $this->userWithPermissions(['chat.view']);
        $mine = $this->direct($a, $b);
        $this->direct($b, $c);

        $ids = app(ChatAccess::class)->constrain(Conversation::query(), $a)->pluck('id')->all();

        $this->assertSame([$mine->id], $ids);
    }

    public function test_an_archived_conversation_is_readable_but_not_writable(): void
    {
        $a = $this->userWithPermissions(['chat.view', 'chat.send']);
        $b = $this->userWithPermissions(['chat.view', 'chat.send']);
        $c = $this->direct($a, $b);
        $c->update(['archived_at' => now()]);
        $access = app(ChatAccess::class);

        $this->assertTrue($access->canView($a, $c));
        $this->assertFalse($access->canSend($a, $c));
    }
}
