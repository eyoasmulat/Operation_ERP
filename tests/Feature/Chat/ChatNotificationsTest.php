<?php

namespace Tests\Feature\Chat;

use App\Notifications\OperationalAlert;
use App\Services\Notifications\NotificationEventPolicy;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Tests\Concerns\InteractsWithAccessControl;
use Tests\Feature\Chat\Concerns\CreatesChats;
use Tests\TestCase;

class ChatNotificationsTest extends TestCase
{
    use CreatesChats;
    use InteractsWithAccessControl;
    use RefreshDatabase;

    public function test_a_direct_chat_only_notifies_when_it_goes_from_read_to_unread(): void
    {
        Notification::fake();
        $a = $this->chatUser('Alice Notify');
        $b = $this->chatUser('Bob Notify');
        $id = $this->direct($a, $b);

        $this->say($a, $id, 'one');
        $this->assertSame(1, $this->alerts($b, 'chat.message'));

        // Still unread: no second ping.
        $this->say($a, $id, 'two');
        $this->assertSame(1, $this->alerts($b, 'chat.message'));

        // After reading, the next message notifies again.
        $this->actingAs($b)->postJson("/chat/{$id}/read")->assertOk();
        $this->say($a, $id, 'three');
        $this->assertSame(2, $this->alerts($b, 'chat.message'));

        $this->assertSame(0, $this->alerts($a, 'chat.message'));
    }

    public function test_the_alert_links_to_the_conversation(): void
    {
        Notification::fake();
        $a = $this->chatUser('Alice Notify');
        $b = $this->chatUser('Bob Notify');
        $id = $this->direct($a, $b);
        $this->say($a, $id, 'hello');

        Notification::assertSentTo($b, OperationalAlert::class, function ($alert) use ($id) {
            return $alert->eventKey === 'chat.message' && str_contains((string) $alert->url, 'conversation='.$id);
        });
    }

    public function test_a_group_notifies_everyone_except_the_sender(): void
    {
        Notification::fake();
        $a = $this->chatUser('Alice Notify');
        $b = $this->chatUser('Bob Notify');
        $c = $this->chatUser('Carol Notify');
        $id = $this->group($a, [$b, $c]);

        $this->say($a, $id, 'team update');

        $this->assertSame(1, $this->alerts($b, 'chat.message'));
        $this->assertSame(1, $this->alerts($c, 'chat.message'));
        $this->assertSame(0, $this->alerts($a, 'chat.message'));
    }

    public function test_muted_and_removed_members_are_not_notified(): void
    {
        Notification::fake();
        $a = $this->chatUser('Alice Notify');
        $b = $this->chatUser('Bob Notify');
        $c = $this->chatUser('Carol Notify');
        $d = $this->chatUser('Dan Notify');
        $id = $this->group($a, [$b, $c, $d]);

        DB::table('conversation_participants')->where('conversation_id', $id)->where('user_id', $c->id)->update(['muted_at' => now()]);
        $this->actingAs($a)->deleteJson("/chat/groups/{$id}/members/{$d->id}")->assertOk();

        $this->say($a, $id, 'after changes');

        $this->assertSame(1, $this->alerts($b, 'chat.message'));
        $this->assertSame(0, $this->alerts($c, 'chat.message'));
        $this->assertSame(0, $this->alerts($d, 'chat.message'));
    }

    public function test_a_mentioned_person_gets_the_mention_alert_and_not_a_second_one(): void
    {
        Notification::fake();
        $a = $this->chatUser('Alice Notify');
        $b = $this->chatUser('Bob Mentioned');
        $c = $this->chatUser('Carol Notify');
        $id = $this->group($a, [$b, $c]);

        $this->actingAs($a)
            ->postJson("/chat/{$id}/messages", ['body' => 'Hi @Bob Mentioned please check', 'mentions' => [$b->id]])
            ->assertCreated();

        $this->assertSame(1, $this->alerts($b, 'chat.mention'));
        $this->assertSame(0, $this->alerts($b, 'chat.message'));
        $this->assertSame(1, $this->alerts($c, 'chat.message'));
    }

    public function test_a_message_with_only_a_file_still_notifies(): void
    {
        Notification::fake();
        Storage::fake('local');
        $a = $this->chatUser('Alice Notify');
        $b = $this->chatUser('Bob Notify');
        $id = $this->direct($a, $b);

        $this->actingAs($a)->withHeader('Accept', 'application/json')
            ->post("/chat/{$id}/messages", ['files' => [UploadedFile::fake()->create('plan.pdf', 10, 'application/pdf')]])
            ->assertCreated();

        $this->assertSame(1, $this->alerts($b, 'chat.message'));
    }

    public function test_the_notification_module_can_switch_new_message_alerts_off(): void
    {
        Notification::fake();
        app(NotificationEventPolicy::class)->sync([
            ['event_key' => 'chat.message', 'enabled' => false, 'recipients' => ['chat_members']],
        ]);

        $a = $this->chatUser('Alice Notify');
        $b = $this->chatUser('Bob Notify');
        $id = $this->direct($a, $b);
        $this->say($a, $id, 'quiet please');

        $this->assertSame(0, $this->alerts($b, 'chat.message'));
    }

    public function test_being_added_to_a_group_notifies_once(): void
    {
        Notification::fake();
        $a = $this->chatUser('Alice Notify');
        $b = $this->chatUser('Bob Notify');
        $c = $this->chatUser('Carol Notify');

        $id = $this->group($a, [$b]);
        $this->assertSame(1, $this->alerts($b, 'chat.group_added'));
        $this->assertSame(0, $this->alerts($a, 'chat.group_added'));

        $this->actingAs($a)->postJson("/chat/groups/{$id}/members", ['user_ids' => [$c->id]])->assertOk();
        $this->assertSame(1, $this->alerts($c, 'chat.group_added'));

        // Adding the same person again is a no-op, so nobody is pinged twice.
        $this->actingAs($a)->postJson("/chat/groups/{$id}/members", ['user_ids' => [$c->id]])->assertOk();
        $this->assertSame(1, $this->alerts($c, 'chat.group_added'));
        $this->assertSame(1, $this->alerts($b, 'chat.group_added'));
    }

    public function test_the_notification_module_can_switch_added_to_group_alerts_off(): void
    {
        Notification::fake();
        app(NotificationEventPolicy::class)->sync([
            ['event_key' => 'chat.group_added', 'enabled' => false, 'recipients' => ['added']],
        ]);

        $a = $this->chatUser('Alice Notify');
        $b = $this->chatUser('Bob Notify');
        $this->group($a, [$b]);

        $this->assertSame(0, $this->alerts($b, 'chat.group_added'));
    }
}
