<?php

namespace Tests\Feature\Chat;

use App\Models\Conversation;
use App\Models\EmployeeProfile;
use App\Models\Message;
use App\Models\OrganizationalUnit;
use App\Models\Project;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\InteractsWithAccessControl;
use Tests\Feature\Chat\Concerns\CreatesChats;
use Tests\TestCase;

class ChatLifecycleTest extends TestCase
{
    use CreatesChats;
    use InteractsWithAccessControl;
    use RefreshDatabase;

    public function test_the_author_can_edit_and_delete_their_own_message(): void
    {
        $a = $this->chatUser('Alice Life');
        $b = $this->chatUser('Bob Life');
        $id = $this->direct($a, $b);
        $messageId = $this->say($a, $id, 'draft');

        $this->actingAs($b)->putJson("/chat/{$id}/messages/{$messageId}", ['body' => 'hijack'])->assertForbidden();

        $this->actingAs($a)->putJson("/chat/{$id}/messages/{$messageId}", ['body' => 'final'])
            ->assertOk()
            ->assertJsonPath('data.body', 'final');

        $this->assertNotNull(Message::query()->findOrFail($messageId)->edited_at);
        $this->assertSame(1, DB::table('activity_log')->where('event', 'chat.message_edited')->count());

        $this->actingAs($a)->deleteJson("/chat/{$id}/messages/{$messageId}")->assertOk();
        $this->assertSoftDeleted('messages', ['id' => $messageId]);
        $this->assertSame(1, DB::table('activity_log')->where('event', 'chat.message_deleted')->count());
        $this->actingAs($b)->getJson("/chat/{$id}/messages")->assertOk()->assertJsonCount(0, 'data');
    }

    public function test_a_member_can_mute_and_unmute_a_conversation(): void
    {
        $a = $this->chatUser('Alice Mute');
        $b = $this->chatUser('Bob Mute');
        $id = $this->direct($a, $b);

        $this->actingAs($b)->postJson("/chat/{$id}/mute")->assertOk()->assertJsonPath('muted', true);
        $this->assertNotNull(
            DB::table('conversation_participants')->where('conversation_id', $id)->where('user_id', $b->id)->value('muted_at')
        );

        $row = collect($this->actingAs($b)->getJson('/chat/conversations')->assertOk()->json('data'))
            ->firstWhere('id', $id);
        $this->assertTrue($row['muted']);

        $this->actingAs($b)->deleteJson("/chat/{$id}/mute")->assertOk()->assertJsonPath('muted', false);
        $this->assertNull(
            DB::table('conversation_participants')->where('conversation_id', $id)->where('user_id', $b->id)->value('muted_at')
        );
    }

    public function test_group_create_and_membership_are_audited(): void
    {
        $a = $this->chatUser('Alice Audit');
        $b = $this->chatUser('Bob Audit');
        $c = $this->chatUser('Carol Audit');
        $id = $this->group($a, [$b], 'Audit team');

        $this->assertSame(1, DB::table('activity_log')->where('event', 'chat.group_created')->count());
        $this->assertSame(1, DB::table('activity_log')->where('event', 'chat.member_added')->count());

        $this->actingAs($a)->postJson("/chat/groups/{$id}/members", ['user_ids' => [$c->id]])->assertOk();
        $this->assertSame(2, DB::table('activity_log')->where('event', 'chat.member_added')->count());

        $this->actingAs($a)->deleteJson("/chat/groups/{$id}/members/{$c->id}")->assertOk();
        $this->assertSame(1, DB::table('activity_log')->where('event', 'chat.member_removed')->count());
    }

    public function test_the_creator_can_archive_and_restore_a_group(): void
    {
        $a = $this->chatUser('Alice Restore');
        $b = $this->chatUser('Bob Restore');
        $id = $this->group($a, [$b], 'Restore me');

        $this->actingAs($a)->postJson("/chat/groups/{$id}/archive")->assertOk();
        $this->assertNotNull(Conversation::query()->findOrFail($id)->archived_at);
        $this->assertSame(1, DB::table('activity_log')->where('event', 'chat.group_archived')->count());

        $this->assertNull(
            collect($this->actingAs($a)->getJson('/chat/conversations')->json('data'))->firstWhere('id', $id)
        );

        $archived = collect($this->actingAs($a)->getJson('/chat/conversations?archived=1')->assertOk()->json('data'))
            ->firstWhere('id', $id);
        $this->assertNotNull($archived);
        $this->assertTrue($archived['can_restore']);

        $this->actingAs($b)->postJson("/chat/groups/{$id}/restore")->assertForbidden();
        $this->actingAs($a)->postJson("/chat/groups/{$id}/restore")->assertOk();
        $this->assertNull(Conversation::query()->findOrFail($id)->archived_at);
        $this->assertSame(1, DB::table('activity_log')->where('event', 'chat.conversation_restored')->count());

        $this->assertNotNull(
            collect($this->actingAs($a)->getJson('/chat/conversations')->json('data'))->firstWhere('id', $id)
        );
    }

    public function test_chat_manage_can_create_a_channel_by_hand(): void
    {
        $unit = OrganizationalUnit::factory()->create(['name' => 'Works']);
        $manager = $this->chatUser('Manager Channel', ['chat.manage']);
        EmployeeProfile::factory()->create(['user_id' => $manager->id, 'organizational_unit_id' => $unit->id]);
        $this->flushAccess();

        $outsider = $this->chatUser('No Manage');

        $this->actingAs($outsider)->getJson('/chat/channels/options')->assertForbidden();
        $this->actingAs($outsider)->postJson('/chat/channels', [
            'name' => 'Ops',
            'organizational_unit_id' => $unit->id,
        ])->assertForbidden();

        $options = $this->actingAs($manager)->getJson('/chat/channels/options')->assertOk()->json('data');
        $this->assertTrue(collect($options['units'])->contains(fn (array $row) => $row['id'] === $unit->id));

        $id = $this->actingAs($manager)->postJson('/chat/channels', [
            'name' => 'Ops desk',
            'organizational_unit_id' => $unit->id,
        ])->assertCreated()->json('id');

        $this->assertDatabaseHas('conversations', [
            'id' => $id,
            'type' => 'channel',
            'name' => 'Ops desk',
            'organizational_unit_id' => $unit->id,
        ]);
        $this->assertSame(1, DB::table('activity_log')->where('event', 'chat.channel_created')->count());

        // Unit already has an active channel — it leaves the options list.
        $after = $this->actingAs($manager)->getJson('/chat/channels/options')->assertOk()->json('data');
        $this->assertFalse(collect($after['units'])->contains(fn (array $row) => $row['id'] === $unit->id));

        $this->actingAs($manager)->postJson('/chat/channels', [
            'organizational_unit_id' => $unit->id,
        ])->assertUnprocessable();

        $project = Project::factory()->create([
            'organizational_unit_id' => $unit->id,
            'owner_user_id' => $manager->id,
            'name' => 'Site A',
            'archived_at' => null,
        ]);

        $this->actingAs($manager)->postJson('/chat/channels', [
            'project_id' => $project->id,
        ])->assertCreated()->assertJsonPath('name', 'Site A');

        // Picking a project you do not work on is a validation error, not a bare 403.
        $strangerProject = Project::factory()->create([
            'organizational_unit_id' => OrganizationalUnit::factory()->create()->id,
            'owner_user_id' => $outsider->id,
            'name' => 'Secret',
            'archived_at' => null,
        ]);
        $this->actingAs($manager)->postJson('/chat/channels', [
            'project_id' => $strangerProject->id,
        ])->assertUnprocessable()->assertJsonValidationErrors('project_id');
    }
}
