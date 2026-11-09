<?php

namespace Tests\Feature\Chat;

use App\Models\MessageAttachment;
use App\Models\OrganizationalUnit;
use App\Models\Project;
use App\Models\ProjectMember;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\Concerns\InteractsWithAccessControl;
use Tests\TestCase;

/** Chat files in a project channel follow project membership, like the messages around them. */
class ChatAttachmentsProjectTest extends TestCase
{
    use InteractsWithAccessControl;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('local');
    }

    private function chatUser(): User
    {
        return $this->userWithPermissions(['chat.view', 'chat.send', 'projects.view']);
    }

    private function project(User $owner): Project
    {
        return Project::factory()->create([
            'organizational_unit_id' => OrganizationalUnit::factory()->create()->id,
            'owner_user_id' => $owner->id,
            'visibility' => Project::VISIBILITY_UNIT,
            'archived_at' => null,
        ]);
    }

    private function channelId(User $user, string $title): ?int
    {
        $rows = $this->actingAs($user)->getJson('/chat/conversations?sync=1')->assertOk()->json('data');

        foreach ($rows as $row) {
            if ($row['title'] === $title) {
                return $row['id'];
            }
        }

        return null;
    }

    public function test_a_removed_project_member_gets_403_after_removal_but_the_file_stays_for_the_others(): void
    {
        $owner = $this->chatUser();
        $member = $this->chatUser();
        $outsider = $this->chatUser();
        $project = $this->project($owner);
        ProjectMember::create(['project_id' => $project->id, 'user_id' => $member->id, 'added_by' => $owner->id]);

        $id = $this->channelId($member, $project->name);
        $this->assertNotNull($id);

        $this->actingAs($member)->post(
            "/chat/{$id}/messages",
            ['body' => 'The plan', 'files' => [UploadedFile::fake()->createWithContent('plan.txt', 'project plan')]],
            ['Accept' => 'application/json'],
        )->assertCreated();

        $attachment = MessageAttachment::query()->firstOrFail();
        $url = "/chat/{$id}/attachments/{$attachment->id}";

        // While they belong to the project, the member and the owner can open it. An outsider cannot.
        $this->actingAs($member)->get($url)->assertOk();
        $this->actingAs($owner)->get($url)->assertOk();
        $this->actingAs($outsider)->get($url)->assertForbidden();

        ProjectMember::query()->where('project_id', $project->id)->where('user_id', $member->id)->delete();
        $this->flushAccess();

        // Removed: the exact same URL now fails for them...
        $this->actingAs($member->fresh())->get($url)->assertForbidden();

        // ...while the history and the file are kept for the people who are still in the project.
        $this->actingAs($owner)->get($url)->assertOk();
        Storage::disk('local')->assertExists($attachment->path);
    }
}
