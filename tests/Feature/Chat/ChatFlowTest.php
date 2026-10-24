<?php

namespace Tests\Feature\Chat;

use App\Models\Conversation;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\InteractsWithAccessControl;
use Tests\TestCase;

class ChatFlowTest extends TestCase
{
    use InteractsWithAccessControl;
    use RefreshDatabase;

    private function chatUser(): User
    {
        return $this->userWithPermissions(['chat.view', 'chat.send']);
    }

    private function openDirect(User $from, User $to): int
    {
        return $this->actingAs($from)->postJson("/chat/direct/{$to->id}")->assertSuccessful()->json('id');
    }

    public function test_guests_are_sent_away(): void
    {
        $this->getJson('/chat/conversations')->assertUnauthorized();
    }

    public function test_a_direct_chat_is_never_duplicated(): void
    {
        $a = $this->chatUser();
        $b = $this->chatUser();

        $first = $this->openDirect($a, $b);
        $again = $this->openDirect($a, $b);
        $fromOtherSide = $this->openDirect($b, $a);

        $this->assertSame($first, $again);
        $this->assertSame($first, $fromOtherSide);
        $this->assertSame(1, Conversation::query()->count());
    }

    public function test_you_cannot_message_yourself_or_someone_without_chat(): void
    {
        $a = $this->chatUser();
        $nobody = User::factory()->create();

        $this->actingAs($a)->postJson("/chat/direct/{$a->id}")->assertStatus(422);
        $this->actingAs($a)->postJson("/chat/direct/{$nobody->id}")->assertForbidden();
        $this->actingAs($nobody)->postJson("/chat/direct/{$a->id}")->assertForbidden();
    }

    public function test_a_stranger_cannot_read_send_or_mark_read(): void
    {
        $a = $this->chatUser();
        $b = $this->chatUser();
        $stranger = $this->chatUser();
        $id = $this->openDirect($a, $b);

        $this->actingAs($stranger)->getJson("/chat/{$id}/messages")->assertForbidden();
        $this->actingAs($stranger)->postJson("/chat/{$id}/messages", ['body' => 'hi'])->assertForbidden();
        $this->actingAs($stranger)->postJson("/chat/{$id}/read")->assertForbidden();
        $this->assertSame([], $this->actingAs($stranger)->getJson('/chat/conversations')->json('data'));
    }

    public function test_messages_are_sent_and_fetched_with_polling(): void
    {
        $a = $this->chatUser();
        $b = $this->chatUser();
        $id = $this->openDirect($a, $b);

        $first = $this->actingAs($a)->postJson("/chat/{$id}/messages", ['body' => 'Hello'])
            ->assertCreated()->json('data.id');
        $this->actingAs($b)->postJson("/chat/{$id}/messages", ['body' => 'Hi back'])->assertCreated();

        $this->actingAs($a)->getJson("/chat/{$id}/messages")->assertOk()->assertJsonCount(2, 'data');
        $this->actingAs($a)->getJson("/chat/{$id}/messages?after={$first}")->assertOk()->assertJsonCount(1, 'data');
    }

    public function test_a_reply_must_point_at_a_message_in_the_same_conversation(): void
    {
        $a = $this->chatUser();
        $b = $this->chatUser();
        $c = $this->chatUser();
        $one = $this->openDirect($a, $b);
        $two = $this->openDirect($a, $c);

        $inTwo = $this->actingAs($a)->postJson("/chat/{$two}/messages", ['body' => 'private to c'])->json('data.id');
        $inOne = $this->actingAs($a)->postJson("/chat/{$one}/messages", ['body' => 'for b'])->json('data.id');

        $this->actingAs($b)->postJson("/chat/{$one}/messages", ['body' => 'x', 'parent_message_id' => $inTwo])
            ->assertStatus(422)->assertJsonValidationErrors('parent_message_id');
        $this->actingAs($b)->postJson("/chat/{$one}/messages", ['body' => 'ok', 'parent_message_id' => $inOne])
            ->assertCreated()->assertJsonPath('data.parent_message_id', $inOne);
    }

    public function test_view_only_users_cannot_send_and_empty_messages_are_rejected(): void
    {
        $a = $this->chatUser();
        $reader = $this->userWithPermissions(['chat.view']);
        $id = $this->openDirect($a, $reader);

        $this->actingAs($reader)->postJson("/chat/{$id}/messages", ['body' => 'hi'])->assertForbidden();
        $this->actingAs($a)->postJson("/chat/{$id}/messages", ['body' => ''])->assertStatus(422);
    }

    public function test_unread_counts_drop_after_marking_read(): void
    {
        $a = $this->chatUser();
        $b = $this->chatUser();
        $id = $this->openDirect($a, $b);

        $this->actingAs($a)->postJson("/chat/{$id}/messages", ['body' => 'one']);
        $this->actingAs($a)->postJson("/chat/{$id}/messages", ['body' => 'two']);

        $this->assertSame(0, $this->actingAs($a)->getJson('/chat/conversations')->json('data.0.unread'));
        $this->assertSame(2, $this->actingAs($b)->getJson('/chat/conversations')->json('data.0.unread'));

        $this->actingAs($b)->postJson("/chat/{$id}/read")->assertOk();

        $this->assertSame(0, $this->actingAs($b)->getJson('/chat/conversations')->json('data.0.unread'));
    }

    public function test_a_deactivated_user_loses_chat_but_history_stays(): void
    {
        $a = $this->chatUser();
        $b = $this->chatUser();
        $id = $this->openDirect($a, $b);
        $this->actingAs($b)->postJson("/chat/{$id}/messages", ['body' => 'keep me'])->assertCreated();

        $b->roles()->detach();
        $this->flushAccess();

        $this->actingAs($b)->getJson("/chat/{$id}/messages")->assertForbidden();
        $this->actingAs($a)->getJson("/chat/{$id}/messages")->assertOk()->assertJsonPath('data.0.body', 'keep me');
    }
}
