<?php

namespace Tests\Feature\Chat;

use App\Models\Conversation;
use App\Models\EmployeeProfile;
use App\Models\OrganizationalUnit;
use App\Models\Project;
use App\Models\ProjectMember;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\InteractsWithAccessControl;
use Tests\TestCase;

class ChatChannelsTest extends TestCase
{
    use InteractsWithAccessControl;
    use RefreshDatabase;

    private function chatUser(?OrganizationalUnit $unit = null): User
    {
        $user = $this->userWithPermissions(['chat.view', 'chat.send', 'projects.view']);

        if ($unit !== null) {
            EmployeeProfile::factory()->create(['user_id' => $user->id, 'organizational_unit_id' => $unit->id]);
            $this->flushAccess();
        }

        return $user;
    }

    /** @return array<int, array<string, mixed>> */
    private function channelsOf(User $user): array
    {
        return $this->actingAs($user)->getJson('/chat/conversations?sync=1')->assertOk()->json('data');
    }

    private function channelId(User $user, string $title): ?int
    {
        foreach ($this->channelsOf($user) as $row) {
            if ($row['title'] === $title) {
                return $row['id'];
            }
        }

        return null;
    }

    private function project(User $owner, string $visibility = Project::VISIBILITY_UNIT): Project
    {
        return Project::factory()->create([
            'organizational_unit_id' => OrganizationalUnit::factory()->create()->id,
            'owner_user_id' => $owner->id,
            'visibility' => $visibility,
            'archived_at' => null,
        ]);
    }

    public function test_project_members_get_the_project_channel_and_outsiders_do_not(): void
    {
        $owner = $this->chatUser();
        $member = $this->chatUser();
        $outsider = $this->chatUser();
        $project = $this->project($owner);
        ProjectMember::create(['project_id' => $project->id, 'user_id' => $member->id, 'added_by' => $owner->id]);

        $this->assertNotNull($this->channelId($owner, $project->name));
        $id = $this->channelId($member, $project->name);
        $this->assertNotNull($id);
        $this->assertNull($this->channelId($outsider, $project->name));

        $this->actingAs($outsider)->getJson("/chat/{$id}/messages")->assertForbidden();
        $this->actingAs($outsider)->postJson("/chat/{$id}/messages", ['body' => 'let me in'])->assertForbidden();
    }

    public function test_removing_someone_from_the_project_removes_the_channel_but_keeps_history(): void
    {
        $owner = $this->chatUser();
        $member = $this->chatUser();
        $project = $this->project($owner);
        ProjectMember::create(['project_id' => $project->id, 'user_id' => $member->id, 'added_by' => $owner->id]);

        $id = $this->channelId($member, $project->name);
        $this->actingAs($member)->postJson("/chat/{$id}/messages", ['body' => 'I was here'])->assertCreated();

        ProjectMember::query()->where('project_id', $project->id)->where('user_id', $member->id)->delete();
        $this->flushAccess();

        $this->actingAs($member)->getJson("/chat/{$id}/messages")->assertForbidden();
        $this->assertNull($this->channelId($member, $project->name));
        $this->actingAs($owner)->getJson("/chat/{$id}/messages")->assertOk()->assertJsonPath('data.0.body', 'I was here');
    }

    public function test_members_talk_to_each_other_and_unread_counts_work_in_channels(): void
    {
        $owner = $this->chatUser();
        $member = $this->chatUser();
        $project = $this->project($owner);
        ProjectMember::create(['project_id' => $project->id, 'user_id' => $member->id, 'added_by' => $owner->id]);

        $id = $this->channelId($member, $project->name);
        $this->actingAs($member)->postJson("/chat/{$id}/messages", ['body' => 'Status?'])->assertCreated();

        $row = collect($this->channelsOf($owner))->firstWhere('id', $id);
        $this->assertSame(1, $row['unread']);

        $this->actingAs($owner)->postJson("/chat/{$id}/read")->assertOk();
        $row = collect($this->channelsOf($owner))->firstWhere('id', $id);
        $this->assertSame(0, $row['unread']);
    }

    public function test_a_restricted_project_channel_stays_closed_to_outsiders_even_with_wide_access(): void
    {
        $owner = $this->chatUser();
        $outsider = $this->chatUser();
        $project = $this->project($owner, Project::VISIBILITY_RESTRICTED);

        $id = $this->channelId($owner, $project->name);
        $this->assertNotNull($id);
        $this->assertNull($this->channelId($outsider, $project->name));
        $this->actingAs($outsider)->getJson("/chat/{$id}/messages")->assertForbidden();
    }

    public function test_unit_channels_follow_unit_membership(): void
    {
        $unitA = OrganizationalUnit::factory()->create();
        $unitB = OrganizationalUnit::factory()->create();
        $inA = $this->chatUser($unitA);
        $inB = $this->chatUser($unitB);

        $id = $this->channelId($inA, $unitA->name);
        $this->assertNotNull($id);
        $this->assertNull($this->channelId($inB, $unitA->name));
        $this->actingAs($inB)->getJson("/chat/{$id}/messages")->assertForbidden();

        $this->actingAs($inA)->postJson("/chat/{$id}/messages", ['body' => 'Team update'])->assertCreated();
        $colleague = $this->chatUser($unitA);
        $this->actingAs($colleague)->getJson("/chat/{$id}/messages")->assertOk()->assertJsonPath('data.0.body', 'Team update');
    }

    public function test_one_channel_per_unit_and_project_even_when_synced_repeatedly(): void
    {
        $owner = $this->chatUser();
        $project = $this->project($owner);

        $this->channelsOf($owner);
        $this->channelsOf($owner);
        $other = $this->chatUser();
        ProjectMember::create(['project_id' => $project->id, 'user_id' => $other->id, 'added_by' => $owner->id]);
        $this->channelsOf($other);

        $this->assertSame(1, Conversation::query()->where('project_id', $project->id)->count());
    }

    public function test_people_without_chat_get_no_channels(): void
    {
        $owner = $this->chatUser();
        $project = $this->project($owner);
        $noChat = $this->userWithPermissions(['projects.view']);
        ProjectMember::create(['project_id' => $project->id, 'user_id' => $noChat->id, 'added_by' => $owner->id]);

        $this->actingAs($noChat)->getJson('/chat/conversations?sync=1')->assertForbidden();
    }
}
