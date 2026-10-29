<?php

namespace Tests\Feature\Chat;

use App\Models\Message;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\Concerns\InteractsWithAccessControl;
use Tests\Feature\Chat\Concerns\CreatesChats;
use Tests\TestCase;

class ChatSearchTest extends TestCase
{
    use CreatesChats;
    use InteractsWithAccessControl;
    use RefreshDatabase;

    public function test_search_finds_messages_in_your_own_conversations_ignoring_case(): void
    {
        $a = $this->chatUser('Alice Search');
        $b = $this->chatUser('Bob Search');
        $id = $this->direct($a, $b);
        $this->say($a, $id, 'The Foundation drawings are ready');
        $this->say($b, $id, 'Unrelated message');

        $this->actingAs($b)->getJson('/chat/search?q=foundation')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.conversation_id', $id)
            ->assertJsonPath('data.0.conversation_title', 'Alice Search')
            ->assertJsonPath('data.0.author', 'Alice Search');
    }

    public function test_search_never_returns_other_peoples_conversations(): void
    {
        $a = $this->chatUser('Alice Search');
        $b = $this->chatUser('Bob Search');
        $stranger = $this->chatUser('Sam Stranger');

        $this->say($a, $this->direct($a, $b), 'secret budget numbers');
        $this->say($a, $this->group($a, [$b]), 'secret group budget');

        $this->actingAs($stranger)->getJson('/chat/search?q=budget')->assertOk()->assertJsonCount(0, 'data');
    }

    public function test_a_removed_group_member_stops_finding_the_groups_messages(): void
    {
        $a = $this->chatUser('Alice Search');
        $b = $this->chatUser('Bob Search');
        $id = $this->group($a, [$b]);
        $this->say($a, $id, 'tender documents attached');

        $this->actingAs($b)->getJson('/chat/search?q=tender')->assertJsonCount(1, 'data');

        $this->actingAs($a)->deleteJson("/chat/groups/{$id}/members/{$b->id}")->assertOk();

        $this->actingAs($b)->getJson('/chat/search?q=tender')->assertJsonCount(0, 'data');
    }

    public function test_a_new_group_member_cannot_search_what_was_said_before_they_joined(): void
    {
        $a = $this->chatUser('Alice Search');
        $b = $this->chatUser('Bob Search');
        $c = $this->chatUser('Carol Search');
        $id = $this->group($a, [$b]);
        $this->say($a, $id, 'old pricing discussion');

        $this->actingAs($a)->postJson("/chat/groups/{$id}/members", ['user_ids' => [$c->id]])->assertOk();
        $this->say($a, $id, 'new pricing discussion');

        $this->actingAs($c)->getJson('/chat/search?q=pricing')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.snippet', 'new pricing discussion');

        $this->actingAs($b)->getJson('/chat/search?q=pricing')->assertJsonCount(2, 'data');
    }

    public function test_deleted_messages_are_not_found(): void
    {
        $a = $this->chatUser('Alice Search');
        $b = $this->chatUser('Bob Search');
        $id = $this->direct($a, $b);
        $messageId = $this->say($a, $id, 'remove this invoice note');

        Message::query()->whereKey($messageId)->delete();

        $this->actingAs($a)->getJson('/chat/search?q=invoice')->assertJsonCount(0, 'data');
    }

    public function test_file_names_are_searchable(): void
    {
        Storage::fake('local');
        $a = $this->chatUser('Alice Search');
        $b = $this->chatUser('Bob Search');
        $id = $this->direct($a, $b);

        $this->actingAs($a)->withHeader('Accept', 'application/json')
            ->post("/chat/{$id}/messages", [
                'body' => 'please review',
                'files' => [UploadedFile::fake()->create('budget-2026.pdf', 20, 'application/pdf')],
            ])->assertCreated();

        $this->actingAs($b)->getJson('/chat/search?q=budget-2026')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.matched_file', 'budget-2026.pdf');
    }

    public function test_wildcards_in_the_search_text_are_not_wildcards(): void
    {
        $a = $this->chatUser('Alice Search');
        $b = $this->chatUser('Bob Search');
        $id = $this->direct($a, $b);
        $this->say($a, $id, 'about 50 apples');

        $this->actingAs($a)->getJson('/chat/search?q=5%25')->assertOk()->assertJsonCount(0, 'data');
        $this->actingAs($a)->getJson('/chat/search?q=50')->assertOk()->assertJsonCount(1, 'data');
    }

    public function test_the_search_text_must_have_at_least_two_characters(): void
    {
        $a = $this->chatUser('Alice Search');

        $this->actingAs($a)->getJson('/chat/search?q=a')->assertUnprocessable()->assertJsonValidationErrors('q');
        $this->actingAs($a)->getJson('/chat/search')->assertUnprocessable();
    }

    public function test_people_without_chat_access_cannot_search(): void
    {
        $noChat = $this->userWithPermissions(['projects.view']);

        $this->actingAs($noChat)->getJson('/chat/search?q=anything')->assertForbidden();
    }

    public function test_search_finds_groups_by_partial_name_ignoring_case(): void
    {
        $a = $this->chatUser('Alice Search');
        $b = $this->chatUser('Bob Search');
        $id = $this->group($a, [$b], 'Foundation Site Team');

        $this->actingAs($b)->getJson('/chat/search?q=FOUNDATION')
            ->assertOk()
            ->assertJsonPath('conversations.0.conversation_id', $id)
            ->assertJsonPath('conversations.0.conversation_title', 'Foundation Site Team');
    }
}
