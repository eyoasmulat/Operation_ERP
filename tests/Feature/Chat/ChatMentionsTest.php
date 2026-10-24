<?php

namespace Tests\Feature\Chat;

use App\Models\NotificationEventSetting;
use App\Models\OrganizationalUnit;
use App\Models\Project;
use App\Models\ProjectMember;
use App\Models\User;
use App\Notifications\OperationalAlert;
use App\Services\Notifications\NotificationDispatcher;
use App\Services\Notifications\NotificationEventPolicy;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Tests\Concerns\InteractsWithAccessControl;
use Tests\TestCase;

class ChatMentionsTest extends TestCase
{
    use InteractsWithAccessControl;
    use RefreshDatabase;

    private function chatUser(string $name): User
    {
        $user = $this->userWithPermissions(['chat.view', 'chat.send', 'projects.view']);
        $user->update(['name' => $name]);

        return $user;
    }

    private function direct(User $from, User $to): int
    {
        return $this->actingAs($from)->postJson("/chat/direct/{$to->id}")->assertSuccessful()->json('id');
    }

    private function mentionedAlerts(User $user): int
    {
        return Notification::sent($user, OperationalAlert::class)
            ->filter(fn (OperationalAlert $alert) => $alert->eventKey === 'chat.mention')
            ->count();
    }

    public function test_a_mention_is_saved_and_notifies_the_person_once(): void
    {
        Notification::fake();
        $alice = $this->chatUser('Alice Mention');
        $bob = $this->chatUser('Bob Mention');
        $id = $this->direct($alice, $bob);

        $this->actingAs($alice)
            ->postJson("/chat/{$id}/messages", ['body' => 'Hi @Bob Mention, please look', 'mentions' => [$bob->id]])
            ->assertCreated()
            ->assertJsonPath('data.mentioned_user_ids', [$bob->id]);

        $this->assertSame(1, $this->mentionedAlerts($bob));
        $this->assertSame(0, $this->mentionedAlerts($alice));
        $this->assertSame(1, DB::table('message_mentions')->where('user_id', $bob->id)->count());

        $this->actingAs($bob)->getJson("/chat/{$id}/messages")
            ->assertOk()->assertJsonPath('data.0.mentioned_user_ids', [$bob->id]);
    }

    public function test_the_alert_carries_a_link_to_the_conversation(): void
    {
        Notification::fake();
        $alice = $this->chatUser('Alice Mention');
        $bob = $this->chatUser('Bob Mention');
        $id = $this->direct($alice, $bob);

        $this->actingAs($alice)->postJson("/chat/{$id}/messages", ['body' => '@Bob Mention hello', 'mentions' => [$bob->id]]);

        Notification::assertSentTo($bob, OperationalAlert::class, fn (OperationalAlert $alert) => $alert->url === "/chat?conversation={$id}");
    }

    public function test_someone_who_cannot_open_the_conversation_is_never_mentioned(): void
    {
        Notification::fake();
        $alice = $this->chatUser('Alice Mention');
        $bob = $this->chatUser('Bob Mention');
        $outsider = $this->chatUser('Carl Outsider');
        $id = $this->direct($alice, $bob);

        $this->actingAs($alice)
            ->postJson("/chat/{$id}/messages", ['body' => 'Secret for @Carl Outsider', 'mentions' => [$outsider->id]])
            ->assertCreated()
            ->assertJsonPath('data.mentioned_user_ids', []);

        $this->assertSame(0, $this->mentionedAlerts($outsider));
        $this->assertSame(0, DB::table('message_mentions')->count());
    }

    public function test_self_mentions_and_ids_without_a_matching_name_are_ignored(): void
    {
        Notification::fake();
        $alice = $this->chatUser('Alice Mention');
        $bob = $this->chatUser('Bob Mention');
        $id = $this->direct($alice, $bob);

        $this->actingAs($alice)->postJson("/chat/{$id}/messages", ['body' => 'Note to @Alice Mention', 'mentions' => [$alice->id]])->assertCreated();
        $this->actingAs($alice)->postJson("/chat/{$id}/messages", ['body' => 'No name in this text', 'mentions' => [$bob->id]])->assertCreated();

        $this->assertSame(0, $this->mentionedAlerts($alice));
        $this->assertSame(0, $this->mentionedAlerts($bob));
        $this->assertSame(0, DB::table('message_mentions')->count());
    }

    public function test_the_notification_module_can_switch_the_event_off(): void
    {
        Notification::fake();
        $alice = $this->chatUser('Alice Mention');
        $bob = $this->chatUser('Bob Mention');
        $id = $this->direct($alice, $bob);

        $this->assertTrue(app(NotificationEventPolicy::class)->isEnabled('chat.mention'));
        $this->assertContains('chat.mention', app(NotificationDispatcher::class)->configurableEvents()->pluck('key')->all());

        app(NotificationEventPolicy::class)->sync([['event_key' => 'chat.mention', 'enabled' => false, 'recipients' => ['mentioned']]]);

        $this->actingAs($alice)->postJson("/chat/{$id}/messages", ['body' => '@Bob Mention hi', 'mentions' => [$bob->id]])->assertCreated();

        $this->assertSame(0, $this->mentionedAlerts($bob));
        $this->assertSame(1, NotificationEventSetting::query()->where('event_key', 'chat.mention')->count());
    }

    public function test_suggestions_only_list_people_who_can_open_the_conversation(): void
    {
        $alice = $this->chatUser('Alice Mention');
        $bob = $this->chatUser('Bob Mention');
        $stranger = $this->chatUser('Sam Stranger');
        $id = $this->direct($alice, $bob);

        $names = collect($this->actingAs($alice)->getJson("/chat/{$id}/members")->assertOk()->json('data'))->pluck('name')->all();

        $this->assertSame(['Bob Mention'], $names);
        $this->actingAs($stranger)->getJson("/chat/{$id}/members")->assertForbidden();
    }

    public function test_project_channel_suggestions_include_members_but_not_outsiders(): void
    {
        $owner = $this->chatUser('Olga Owner');
        $member = $this->chatUser('Mia Member');
        $outsider = $this->chatUser('Oscar Outsider');
        $project = Project::factory()->create([
            'organizational_unit_id' => OrganizationalUnit::factory()->create()->id,
            'owner_user_id' => $owner->id,
            'visibility' => Project::VISIBILITY_UNIT,
            'archived_at' => null,
        ]);
        ProjectMember::create(['project_id' => $project->id, 'user_id' => $member->id, 'added_by' => $owner->id]);

        $channel = collect($this->actingAs($owner)->getJson('/chat/conversations?sync=1')->json('data'))
            ->firstWhere('title', $project->name);
        $this->assertNotNull($channel);

        $names = collect($this->actingAs($owner)->getJson("/chat/{$channel['id']}/members")->json('data'))->pluck('name')->all();

        $this->assertContains('Mia Member', $names);
        $this->assertNotContains('Oscar Outsider', $names);
        $this->assertNotContains('Olga Owner', $names, 'you are never offered yourself');
    }
}
