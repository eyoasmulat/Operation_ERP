<?php

namespace Tests\Feature\Chat;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\Concerns\InteractsWithAccessControl;
use Tests\Feature\Chat\Concerns\CreatesChats;
use Tests\TestCase;

/**
 * Files in groups follow the same rules as the messages they belong to.
 *
 * test_a_member_added_later_cannot_download_files_sent_before_they_joined needs the one-line change in
 * ChatAttachmentController described in INSTALL.md (step 3). Until it is applied, that single test fails
 * on purpose: it is the check that proves the old files are really closed to new members.
 */
class ChatGroupAttachmentsTest extends TestCase
{
    use CreatesChats;
    use InteractsWithAccessControl;
    use RefreshDatabase;

    private function sendFile(User $from, int $conversation): string
    {
        return $this->actingAs($from)->withHeader('Accept', 'application/json')
            ->post("/chat/{$conversation}/messages", [
                'body' => 'the drawing',
                'files' => [UploadedFile::fake()->create('drawing.pdf', 20, 'application/pdf')],
            ])->assertCreated()->json('data.attachments.0.url');
    }

    public function test_group_members_can_download_a_file_and_outsiders_cannot(): void
    {
        Storage::fake('local');
        $a = $this->chatUser('Alice Files');
        $b = $this->chatUser('Bob Files');
        $outsider = $this->chatUser('Olga Outsider');
        $id = $this->group($a, [$b]);

        $url = $this->sendFile($a, $id);

        $this->actingAs($b)->get($url)->assertOk();
        $this->actingAs($outsider)->get($url)->assertForbidden();
    }

    public function test_a_removed_member_cannot_download_even_with_the_exact_url(): void
    {
        Storage::fake('local');
        $a = $this->chatUser('Alice Files');
        $b = $this->chatUser('Bob Files');
        $id = $this->group($a, [$b]);
        $url = $this->sendFile($a, $id);

        $this->actingAs($b)->get($url)->assertOk();

        $this->actingAs($a)->deleteJson("/chat/groups/{$id}/members/{$b->id}")->assertOk();

        $this->actingAs($b)->get($url)->assertForbidden();
    }

    public function test_a_member_added_later_cannot_download_files_sent_before_they_joined(): void
    {
        Storage::fake('local');
        $a = $this->chatUser('Alice Files');
        $b = $this->chatUser('Bob Files');
        $c = $this->chatUser('Carol Files');
        $id = $this->group($a, [$b]);
        $oldUrl = $this->sendFile($a, $id);

        $this->actingAs($a)->postJson("/chat/groups/{$id}/members", ['user_ids' => [$c->id]])->assertOk();
        $newUrl = $this->sendFile($a, $id);

        $this->actingAs($c)->get($newUrl)->assertOk();
        $this->actingAs($c)->get($oldUrl)->assertNotFound();
    }
}
