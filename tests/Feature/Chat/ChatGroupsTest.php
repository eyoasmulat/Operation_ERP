<?php

namespace Tests\Feature\Chat;

use App\Models\Conversation;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\InteractsWithAccessControl;
use Tests\Feature\Chat\Concerns\CreatesChats;
use Tests\TestCase;

class ChatGroupsTest extends TestCase
{
    use CreatesChats;
    use InteractsWithAccessControl;
    use RefreshDatabase;

    public function test_a_group_can_be_created_and_its_members_can_chat(): void
    {
        $a = $this->chatUser('Alice Group');
        $b = $this->chatUser('Bob Group');
        $c = $this->chatUser('Carol Group');
        $outsider = $this->chatUser('Olga Outsider');

        $id = $this->group($a, [$b, $c]);

        $this->say($a, $id, 'Hello team');
        $this->say($c, $id, 'Hi all');

        $this->actingAs($b)->getJson("/chat/{$id}/messages")
            ->assertOk()
            ->assertJsonCount(2, 'data')
            ->assertJsonPath('data.0.body', 'Hello team');

        $this->actingAs($outsider)->getJson("/chat/{$id}/messages")->assertForbidden();
        $this->actingAs($outsider)->postJson("/chat/{$id}/messages", ['body' => 'let me in'])->assertForbidden();
        $this->actingAs($outsider)->getJson("/chat/groups/{$id}")->assertForbidden();
    }

    public function test_the_group_shows_in_the_list_with_its_name_and_member_count(): void
    {
        $a = $this->chatUser('Alice Group');
        $b = $this->chatUser('Bob Group');
        $id = $this->group($a, [$b], 'Budget review');

        $row = collect($this->actingAs($b)->getJson('/chat/conversations')->assertOk()->json('data'))->firstWhere('id', $id);

        $this->assertSame('Budget review', $row['title']);
        $this->assertSame('group', $row['type']);
        $this->assertSame(2, $row['member_count']);
        $this->assertFalse($row['can_manage_members']);

        $mine = collect($this->actingAs($a)->getJson('/chat/conversations')->json('data'))->firstWhere('id', $id);
        $this->assertTrue($mine['can_manage_members']);
    }

    public function test_view_only_users_cannot_create_groups(): void
    {
        $viewer = $this->userWithPermissions(['chat.view']);
        $b = $this->chatUser('Bob Group');

        $this->actingAs($viewer)
            ->postJson('/chat/groups', ['name' => 'Nope', 'member_ids' => [$b->id]])
            ->assertForbidden();
    }

    public function test_people_who_cannot_use_chat_cannot_be_added(): void
    {
        $a = $this->chatUser('Alice Group');
        $noChat = User::factory()->create();

        $this->actingAs($a)
            ->postJson('/chat/groups', ['name' => 'Nope', 'member_ids' => [$noChat->id]])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('member_ids');

        $this->assertSame(0, Conversation::query()->where('type', 'group')->count());
    }

    public function test_a_group_needs_a_name_and_at_least_one_other_person(): void
    {
        $a = $this->chatUser('Alice Group');

        $this->actingAs($a)->postJson('/chat/groups', ['name' => '', 'member_ids' => []])
            ->assertUnprocessable()->assertJsonValidationErrors(['name', 'member_ids']);

        // Adding only yourself is not a group.
        $this->actingAs($a)->postJson('/chat/groups', ['name' => 'Solo', 'member_ids' => [$a->id]])
            ->assertUnprocessable()->assertJsonValidationErrors('member_ids');
    }

    public function test_the_member_limit_counts_the_creator_and_applies_when_adding(): void
    {
        config(['chat.groups.max_members' => 3]);
        $a = $this->chatUser('Alice Group');
        [$b, $c, $d, $e] = [$this->chatUser('Bob G'), $this->chatUser('Carol G'), $this->chatUser('Dan G'), $this->chatUser('Eve G')];

        $this->actingAs($a)->postJson('/chat/groups', ['name' => 'Too big', 'member_ids' => [$b->id, $c->id, $d->id]])
            ->assertUnprocessable();

        $id = $this->group($a, [$b, $c]);

        $this->actingAs($a)->postJson("/chat/groups/{$id}/members", ['user_ids' => [$d->id]])
            ->assertUnprocessable()->assertJsonValidationErrors('user_ids');

        // Making room lets someone else in.
        $this->actingAs($a)->deleteJson("/chat/groups/{$id}/members/{$b->id}")->assertOk();
        $this->actingAs($a)->postJson("/chat/groups/{$id}/members", ['user_ids' => [$e->id]])
            ->assertOk()->assertJsonPath('member_count', 3);
    }

    public function test_only_the_creator_adds_and_removes_people(): void
    {
        $a = $this->chatUser('Alice Group');
        $b = $this->chatUser('Bob Group');
        $c = $this->chatUser('Carol Group');
        $d = $this->chatUser('Dan Group');
        $id = $this->group($a, [$b, $c]);

        $this->actingAs($b)->postJson("/chat/groups/{$id}/members", ['user_ids' => [$d->id]])->assertForbidden();
        $this->actingAs($b)->deleteJson("/chat/groups/{$id}/members/{$c->id}")->assertForbidden();

        $this->actingAs($a)->postJson("/chat/groups/{$id}/members", ['user_ids' => [$d->id]])
            ->assertOk()->assertJsonPath('added_user_ids', [$d->id]);

        // Adding someone who is already in does nothing and does not fail.
        $this->actingAs($a)->postJson("/chat/groups/{$id}/members", ['user_ids' => [$d->id]])
            ->assertOk()->assertJsonPath('added_user_ids', []);
    }

    public function test_a_new_member_only_sees_messages_sent_after_they_joined(): void
    {
        $a = $this->chatUser('Alice Group');
        $b = $this->chatUser('Bob Group');
        $c = $this->chatUser('Carol Group');
        $id = $this->group($a, [$b]);

        $this->say($a, $id, 'before one');
        $this->say($b, $id, 'before two');

        $this->actingAs($a)->postJson("/chat/groups/{$id}/members", ['user_ids' => [$c->id]])->assertOk();

        $this->say($a, $id, 'after');

        $this->actingAs($c)->getJson("/chat/{$id}/messages")
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.body', 'after');

        $this->actingAs($b)->getJson("/chat/{$id}/messages")->assertJsonCount(3, 'data');

        // Old messages never count as unread for the new member.
        $row = collect($this->actingAs($c)->getJson('/chat/conversations')->json('data'))->firstWhere('id', $id);
        $this->assertSame(1, $row['unread']);
    }

    public function test_a_removed_member_loses_access_but_the_history_stays(): void
    {
        $a = $this->chatUser('Alice Group');
        $b = $this->chatUser('Bob Group');
        $id = $this->group($a, [$b]);
        $this->say($b, $id, 'my message');

        $this->actingAs($a)->deleteJson("/chat/groups/{$id}/members/{$b->id}")->assertOk()->assertJsonPath('member_count', 1);

        $this->actingAs($b)->getJson("/chat/{$id}/messages")->assertForbidden();
        $this->actingAs($b)->postJson("/chat/{$id}/messages", ['body' => 'still here?'])->assertForbidden();
        $this->assertNull(collect($this->actingAs($b)->getJson('/chat/conversations')->json('data'))->firstWhere('id', $id));

        $this->assertDatabaseHas('messages', ['conversation_id' => $id, 'body' => 'my message']);
        $this->actingAs($a)->getJson("/chat/{$id}/messages")->assertJsonPath('data.0.body', 'my message');
    }

    public function test_a_member_can_leave_but_the_creator_cannot(): void
    {
        $a = $this->chatUser('Alice Group');
        $b = $this->chatUser('Bob Group');
        $id = $this->group($a, [$b]);

        $this->actingAs($a)->deleteJson("/chat/groups/{$id}/members/{$a->id}")->assertForbidden();

        $this->actingAs($b)->deleteJson("/chat/groups/{$id}/members/{$b->id}")->assertOk();
        $this->actingAs($b)->getJson("/chat/{$id}/messages")->assertForbidden();
    }

    public function test_an_archived_group_is_read_only(): void
    {
        $a = $this->chatUser('Alice Group');
        $b = $this->chatUser('Bob Group');
        $c = $this->chatUser('Carol Group');
        $id = $this->group($a, [$b]);
        $this->say($a, $id, 'last words');

        Conversation::query()->whereKey($id)->update(['archived_at' => now()]);

        $this->actingAs($b)->postJson("/chat/{$id}/messages", ['body' => 'too late'])->assertForbidden();
        $this->actingAs($b)->getJson("/chat/{$id}/messages")->assertOk()->assertJsonPath('data.0.body', 'last words');
        $this->actingAs($a)->postJson("/chat/groups/{$id}/members", ['user_ids' => [$c->id]])->assertForbidden();
    }

    public function test_the_creator_can_rename_a_group(): void
    {
        $a = $this->chatUser('Alice Group');
        $b = $this->chatUser('Bob Group');
        $id = $this->group($a, [$b], 'Old name');

        $this->actingAs($b)->putJson("/chat/groups/{$id}", ['name' => 'Hijacked'])->assertForbidden();

        $this->actingAs($a)->putJson("/chat/groups/{$id}", ['name' => 'New site team'])
            ->assertOk()
            ->assertJsonPath('name', 'New site team');

        $this->assertDatabaseHas('conversations', ['id' => $id, 'name' => 'New site team']);
    }

    public function test_the_creator_can_archive_a_group(): void
    {
        $a = $this->chatUser('Alice Group');
        $b = $this->chatUser('Bob Group');
        $id = $this->group($a, [$b]);

        $this->actingAs($b)->postJson("/chat/groups/{$id}/archive")->assertForbidden();

        $this->actingAs($a)->postJson("/chat/groups/{$id}/archive")->assertOk();
        $this->assertNotNull(Conversation::query()->findOrFail($id)->archived_at);

        $this->actingAs($a)->putJson("/chat/groups/{$id}", ['name' => 'Too late'])->assertForbidden();
        $this->actingAs($a)->postJson("/chat/{$id}/messages", ['body' => 'Too late'])->assertForbidden();
    }

    public function test_older_messages_can_be_loaded_with_before(): void
    {
        $a = $this->chatUser('Alice Group');
        $b = $this->chatUser('Bob Group');
        $id = $this->direct($a, $b);

        $ids = [];
        for ($i = 1; $i <= 3; $i++) {
            $ids[] = $this->say($a, $id, "message {$i}");
        }

        $page = $this->actingAs($b)->getJson("/chat/{$id}/messages?before={$ids[2]}")->assertOk();
        $page->assertJsonPath('data.0.body', 'message 1');
        $page->assertJsonPath('data.1.body', 'message 2');
        $this->assertFalse($page->json('has_more_before'));
    }

    public function test_group_endpoints_do_not_work_on_direct_chats(): void
    {
        $a = $this->chatUser('Alice Group');
        $b = $this->chatUser('Bob Group');
        $c = $this->chatUser('Carol Group');
        $direct = $this->direct($a, $b);

        $this->actingAs($a)->postJson("/chat/groups/{$direct}/members", ['user_ids' => [$c->id]])->assertNotFound();
        $this->actingAs($a)->getJson("/chat/groups/{$direct}")->assertNotFound();
    }

    public function test_the_member_list_is_visible_to_members_only(): void
    {
        $a = $this->chatUser('Alice Group');
        $b = $this->chatUser('Bob Group');
        $id = $this->group($a, [$b]);

        $this->actingAs($b)->getJson("/chat/groups/{$id}")
            ->assertOk()
            ->assertJsonCount(2, 'members')
            ->assertJsonPath('members.0.name', 'Alice Group')
            ->assertJsonPath('members.0.is_creator', true);
    }

    public function test_mentions_in_a_group_only_reach_its_members(): void
    {
        $a = $this->chatUser('Alice Group');
        $b = $this->chatUser('Bob Group');
        $outsider = $this->chatUser('Olga Outsider');
        $id = $this->group($a, [$b]);

        $this->actingAs($a)->getJson("/chat/{$id}/members?q=o")
            ->assertOk()
            ->assertJsonFragment(['name' => 'Bob Group'])
            ->assertJsonMissing(['name' => 'Olga Outsider']);

        $this->actingAs($a)
            ->postJson("/chat/{$id}/messages", ['body' => 'Hi @Olga Outsider', 'mentions' => [$outsider->id]])
            ->assertCreated()
            ->assertJsonPath('data.mentioned_user_ids', []);
    }
}
