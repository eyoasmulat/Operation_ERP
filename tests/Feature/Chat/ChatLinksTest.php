<?php

namespace Tests\Feature\Chat;

use App\Models\OrganizationalUnit;
use App\Models\Project;
use App\Models\ProjectMember;
use App\Models\Task;
use App\Models\Ticket;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\InteractsWithAccessControl;
use Tests\TestCase;

class ChatLinksTest extends TestCase
{
    use InteractsWithAccessControl;
    use RefreshDatabase;

    private function chatUser(string $name): User
    {
        $user = $this->userWithPermissions(['chat.view', 'chat.send', 'projects.view', 'tasks.view', 'tickets.view']);
        $user->update(['name' => $name]);

        return $user;
    }

    private function direct(User $from, User $to): int
    {
        return $this->actingAs($from)->postJson("/chat/direct/{$to->id}")->assertSuccessful()->json('id');
    }

    private function restrictedProject(User $owner, string $name = 'Secret Merger Plan'): Project
    {
        return Project::factory()->create([
            'name' => $name,
            'organizational_unit_id' => OrganizationalUnit::factory()->create()->id,
            'owner_user_id' => $owner->id,
            'visibility' => Project::VISIBILITY_RESTRICTED,
            'archived_at' => null,
        ]);
    }

    private function send(User $from, int $conversation, Project|Task|Ticket $record, string $type)
    {
        return $this->actingAs($from)->postJson("/chat/{$conversation}/messages", [
            'body' => 'Please look at this',
            'links' => [['type' => $type, 'id' => $record->id]],
        ]);
    }

    public function test_a_viewer_with_access_sees_the_card(): void
    {
        $alice = $this->chatUser('Alice Links');
        $bob = $this->chatUser('Bob Links');
        $project = $this->restrictedProject($alice);
        ProjectMember::create(['project_id' => $project->id, 'user_id' => $bob->id, 'added_by' => $alice->id]);
        $id = $this->direct($alice, $bob);

        $this->send($alice, $id, $project, 'project')
            ->assertCreated()
            ->assertJsonPath('data.links.0.available', true)
            ->assertJsonPath('data.links.0.type', 'project')
            ->assertJsonPath('data.links.0.title', 'Secret Merger Plan');

        $this->actingAs($bob)->getJson("/chat/{$id}/messages")
            ->assertOk()
            ->assertJsonPath('data.0.links.0.available', true)
            ->assertJsonPath('data.0.links.0.title', 'Secret Merger Plan');
    }

    public function test_a_channel_member_without_access_sees_only_a_placeholder(): void
    {
        $alice = $this->chatUser('Alice Links');
        $bob = $this->chatUser('Bob Links');
        $project = $this->restrictedProject($alice);
        $id = $this->direct($alice, $bob);

        $this->send($alice, $id, $project, 'project')->assertCreated();

        $response = $this->actingAs($bob)->getJson("/chat/{$id}/messages")->assertOk();

        $response->assertJsonPath('data.0.links.0.available', false);
        $this->assertSame(['id', 'available', 'label'], array_keys($response->json('data.0.links.0')));

        $raw = $response->getContent();
        $this->assertStringNotContainsString('Secret Merger Plan', $raw);
        $this->assertStringNotContainsString($project->project_number, $raw);
        $this->assertStringNotContainsString('/projects/'.$project->id, $raw);
    }

    public function test_access_is_checked_again_when_someone_is_removed(): void
    {
        $alice = $this->chatUser('Alice Links');
        $bob = $this->chatUser('Bob Links');
        $project = $this->restrictedProject($alice);
        $member = ProjectMember::create(['project_id' => $project->id, 'user_id' => $bob->id, 'added_by' => $alice->id]);
        $id = $this->direct($alice, $bob);
        $this->send($alice, $id, $project, 'project')->assertCreated();

        $this->actingAs($bob)->getJson("/chat/{$id}/messages")->assertJsonPath('data.0.links.0.available', true);

        $member->delete();

        $this->actingAs($bob)->getJson("/chat/{$id}/messages")->assertJsonPath('data.0.links.0.available', false);
    }

    public function test_the_sender_cannot_link_a_record_they_cannot_see(): void
    {
        $alice = $this->chatUser('Alice Links');
        $bob = $this->chatUser('Bob Links');
        $someoneElse = $this->chatUser('Olga Owner');
        $hidden = $this->restrictedProject($someoneElse);
        $id = $this->direct($alice, $bob);

        $forbidden = $this->send($alice, $id, $hidden, 'project');
        $forbidden->assertUnprocessable()->assertJsonValidationErrors('links');

        $missing = $this->actingAs($alice)->postJson("/chat/{$id}/messages", [
            'body' => 'x', 'links' => [['type' => 'project', 'id' => 999999]],
        ]);
        $missing->assertUnprocessable()->assertJsonValidationErrors('links');

        // Same answer for "exists but forbidden" and "does not exist", so ids cannot be probed.
        $this->assertSame($forbidden->json('errors.links'), $missing->json('errors.links'));
        $this->assertSame(0, DB::table('messages')->count());
        $this->assertSame(0, DB::table('message_links')->count());
    }

    public function test_unknown_types_and_malformed_links_are_rejected(): void
    {
        $alice = $this->chatUser('Alice Links');
        $bob = $this->chatUser('Bob Links');
        $id = $this->direct($alice, $bob);

        foreach ([
            [['type' => 'user', 'id' => 1]],
            [['type' => 'document', 'id' => 1]],
            [['type' => 'App\\Models\\User', 'id' => 1]],
            [['type' => 'project']],
            [['id' => 1]],
        ] as $links) {
            $this->actingAs($alice)->postJson("/chat/{$id}/messages", ['body' => 'x', 'links' => $links])
                ->assertUnprocessable();
        }

        $this->assertSame(0, DB::table('messages')->count());
    }

    public function test_only_a_few_links_fit_in_one_message(): void
    {
        $alice = $this->chatUser('Alice Links');
        $bob = $this->chatUser('Bob Links');
        $id = $this->direct($alice, $bob);

        $links = array_fill(0, 6, ['type' => 'project', 'id' => 1]);

        $this->actingAs($alice)->postJson("/chat/{$id}/messages", ['body' => 'x', 'links' => $links])
            ->assertUnprocessable()->assertJsonValidationErrors('links');
    }

    public function test_the_same_record_is_linked_once_and_nothing_but_a_pointer_is_stored(): void
    {
        $alice = $this->chatUser('Alice Links');
        $bob = $this->chatUser('Bob Links');
        $project = $this->restrictedProject($alice);
        $id = $this->direct($alice, $bob);

        $this->actingAs($alice)->postJson("/chat/{$id}/messages", [
            'body' => 'twice',
            'links' => [['type' => 'project', 'id' => $project->id], ['type' => 'project', 'id' => $project->id]],
        ])->assertCreated();

        $rows = DB::table('message_links')->get();
        $this->assertCount(1, $rows);
        $this->assertSame(['id', 'message_id', 'linkable_type', 'linkable_id', 'created_at'], array_keys((array) $rows->first()));
        $this->assertSame('project', $rows->first()->linkable_type);
    }

    public function test_tasks_and_tickets_can_be_linked_by_people_who_can_see_them(): void
    {
        $alice = $this->chatUser('Alice Links');
        $bob = $this->chatUser('Bob Links');
        $id = $this->direct($alice, $bob);

        $task = Task::factory()->create(['owner_user_id' => $alice->id, 'assignee_user_id' => $alice->id]);
        $ticket = Ticket::factory()->create(['owner_user_id' => $alice->id, 'reporter_user_id' => $alice->id]);

        $this->send($alice, $id, $task, 'task')
            ->assertCreated()
            ->assertJsonPath('data.links.0.type', 'task')
            ->assertJsonPath('data.links.0.title', $task->title);

        $this->send($alice, $id, $ticket, 'ticket')
            ->assertCreated()
            ->assertJsonPath('data.links.0.type', 'ticket')
            ->assertJsonPath('data.links.0.title', $ticket->title);
    }

    public function test_messages_without_links_still_work(): void
    {
        $alice = $this->chatUser('Alice Links');
        $bob = $this->chatUser('Bob Links');
        $id = $this->direct($alice, $bob);

        $this->actingAs($alice)->postJson("/chat/{$id}/messages", ['body' => 'plain'])
            ->assertCreated()->assertJsonPath('data.links', []);
    }
}
