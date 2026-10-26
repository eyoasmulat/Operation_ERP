<?php

namespace Tests\Feature\Chat;

use App\Models\Conversation;
use App\Models\ConversationParticipant;
use App\Models\Message;
use App\Models\MessageAttachment;
use App\Models\User;
use App\Services\Chat\ChatAttachmentService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\Concerns\InteractsWithAccessControl;
use Tests\TestCase;

class ChatAttachmentsTest extends TestCase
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
        return $this->userWithPermissions(['chat.view', 'chat.send']);
    }

    private function viewOnlyUser(): User
    {
        return $this->userWithPermissions(['chat.view']);
    }

    private function openDirect(User $from, User $to): int
    {
        return $this->actingAs($from)->postJson("/chat/direct/{$to->id}")->assertSuccessful()->json('id');
    }

    /** @param  list<UploadedFile>  $files */
    private function upload(User $as, int $conversation, array $files, ?string $body = 'See attached')
    {
        return $this->actingAs($as)->post(
            "/chat/{$conversation}/messages",
            array_filter(['body' => $body, 'files' => $files], fn ($v) => $v !== null),
            ['Accept' => 'application/json'],
        );
    }

    private function pdf(string $name = 'report.pdf', int $kb = 100): UploadedFile
    {
        return UploadedFile::fake()->create($name, $kb, 'application/pdf');
    }

    /** A direct chat between two chat users that already holds one uploaded file. */
    private function chatWithFile(): array
    {
        $a = $this->chatUser();
        $b = $this->chatUser();
        $conversation = $this->openDirect($a, $b);

        $this->upload($a, $conversation, [UploadedFile::fake()->createWithContent('notes.txt', 'hello')])->assertCreated();

        return [$a, $b, $conversation, MessageAttachment::query()->firstOrFail()];
    }

    public function test_a_member_can_upload_and_the_other_member_can_download(): void
    {
        [$a, $b, $conversation, $attachment] = $this->chatWithFile();

        Storage::disk('local')->assertExists($attachment->path);
        $this->assertSame('notes.txt', $attachment->original_name);

        $response = $this->actingAs($b)->get("/chat/{$conversation}/attachments/{$attachment->id}")->assertOk();

        $this->assertSame('hello', $response->streamedContent());
        $this->assertStringContainsString('attachment', $response->headers->get('Content-Disposition'));
        $this->assertStringContainsString('notes.txt', $response->headers->get('Content-Disposition'));
        $this->assertSame('nosniff', $response->headers->get('X-Content-Type-Options'));
        $this->assertSame('application/octet-stream', $response->headers->get('Content-Type'));
        $this->assertStringContainsString('sandbox', $response->headers->get('Content-Security-Policy'));

        // The sender can fetch their own file too.
        $this->actingAs($a)->get("/chat/{$conversation}/attachments/{$attachment->id}")->assertOk();
    }

    public function test_the_stored_name_is_random_and_never_the_original_name(): void
    {
        [, , , $attachment] = $this->chatWithFile();

        $this->assertStringStartsWith('chat-attachments/', $attachment->path);
        $this->assertStringNotContainsString('notes', $attachment->path);
    }

    public function test_a_file_only_message_is_allowed(): void
    {
        $a = $this->chatUser();
        $b = $this->chatUser();
        $conversation = $this->openDirect($a, $b);

        $this->upload($a, $conversation, [$this->pdf()], null)
            ->assertCreated()
            ->assertJsonPath('data.body', '')
            ->assertJsonCount(1, 'data.attachments');
    }

    public function test_a_message_with_neither_text_nor_file_is_rejected(): void
    {
        $a = $this->chatUser();
        $b = $this->chatUser();
        $conversation = $this->openDirect($a, $b);

        $this->actingAs($a)->postJson("/chat/{$conversation}/messages", [])->assertStatus(422)->assertJsonValidationErrors('body');
    }

    public function test_guests_cannot_download(): void
    {
        [, , $conversation, $attachment] = $this->chatWithFile();

        // Drop the signed-in user left over from setting up the file.
        $this->app['auth']->forgetGuards();

        $this->getJson("/chat/{$conversation}/attachments/{$attachment->id}")->assertUnauthorized();
    }

    public function test_a_stranger_gets_403_even_with_the_exact_url(): void
    {
        [, , $conversation, $attachment] = $this->chatWithFile();
        $stranger = $this->chatUser();

        $this->actingAs($stranger)->get("/chat/{$conversation}/attachments/{$attachment->id}")->assertForbidden();
        // Same answer for an id that does not exist, so ids cannot be probed.
        $this->actingAs($stranger)->get("/chat/{$conversation}/attachments/999999")->assertForbidden();
    }

    public function test_someone_who_left_the_conversation_gets_403(): void
    {
        [, $b, $conversation, $attachment] = $this->chatWithFile();

        $this->actingAs($b)->get("/chat/{$conversation}/attachments/{$attachment->id}")->assertOk();

        ConversationParticipant::query()
            ->where('conversation_id', $conversation)
            ->where('user_id', $b->id)
            ->update(['left_at' => now()]);

        $this->actingAs($b)->get("/chat/{$conversation}/attachments/{$attachment->id}")->assertForbidden();
    }

    public function test_someone_who_loses_chat_access_gets_403(): void
    {
        [, $b, $conversation, $attachment] = $this->chatWithFile();

        $this->actingAs($b)->get("/chat/{$conversation}/attachments/{$attachment->id}")->assertOk();

        $b->syncRoles([]);
        $this->flushAccess();

        $this->actingAs($b->fresh())->get("/chat/{$conversation}/attachments/{$attachment->id}")->assertForbidden();
    }

    public function test_an_id_from_another_conversation_is_a_404(): void
    {
        [$a, , , $attachment] = $this->chatWithFile();
        $c = $this->chatUser();
        $other = $this->openDirect($a, $c);

        // $a belongs to both chats, but the file belongs to the first one only.
        $this->actingAs($a)->get("/chat/{$other}/attachments/{$attachment->id}")->assertNotFound();
    }

    public function test_a_deleted_message_takes_its_files_out_of_reach(): void
    {
        [$a, , $conversation, $attachment] = $this->chatWithFile();

        Message::query()->whereKey($attachment->message_id)->firstOrFail()->delete();

        $this->actingAs($a)->get("/chat/{$conversation}/attachments/{$attachment->id}")->assertNotFound();
    }

    public function test_a_missing_file_on_disk_is_a_404(): void
    {
        [$a, , $conversation, $attachment] = $this->chatWithFile();

        Storage::disk('local')->delete($attachment->path);

        $this->actingAs($a)->get("/chat/{$conversation}/attachments/{$attachment->id}")->assertNotFound();
    }

    public function test_disallowed_types_are_rejected_and_nothing_is_stored(): void
    {
        $a = $this->chatUser();
        $b = $this->chatUser();
        $conversation = $this->openDirect($a, $b);

        foreach (['evil.html', 'logo.svg', 'run.exe', 'page.php', 'script.js'] as $name) {
            $this->upload($a, $conversation, [UploadedFile::fake()->create($name, 10)])
                ->assertStatus(422)
                ->assertJsonValidationErrors('files.0');
        }

        $this->assertSame(0, Message::query()->count());
        $this->assertSame(0, MessageAttachment::query()->count());
        $this->assertSame([], Storage::disk('local')->allFiles());
    }

    public function test_an_oversized_file_is_rejected(): void
    {
        $a = $this->chatUser();
        $b = $this->chatUser();
        $conversation = $this->openDirect($a, $b);

        $limit = (int) config('chat.attachments.max_kb');

        $this->upload($a, $conversation, [$this->pdf('big.pdf', $limit + 1)])->assertStatus(422)->assertJsonValidationErrors('files.0');
        $this->upload($a, $conversation, [$this->pdf('ok.pdf', $limit)])->assertCreated();
    }

    public function test_too_many_files_are_rejected(): void
    {
        $a = $this->chatUser();
        $b = $this->chatUser();
        $conversation = $this->openDirect($a, $b);

        $max = (int) config('chat.attachments.max_files');
        $files = array_map(fn ($i) => $this->pdf("f{$i}.pdf", 10), range(1, $max + 1));

        $this->upload($a, $conversation, $files)->assertStatus(422)->assertJsonValidationErrors('files');
        $this->assertSame(0, Message::query()->count());
        $this->assertSame([], Storage::disk('local')->allFiles());
    }

    public function test_a_view_only_user_cannot_upload(): void
    {
        $a = $this->chatUser();
        $viewer = $this->viewOnlyUser();
        $conversation = $this->openDirect($a, $viewer);

        $this->upload($viewer, $conversation, [$this->pdf()])->assertForbidden();

        $this->assertSame(0, MessageAttachment::query()->count());
        $this->assertSame([], Storage::disk('local')->allFiles());
    }

    public function test_an_archived_chat_is_read_only_but_its_files_stay_readable(): void
    {
        [$a, $b, $conversation, $attachment] = $this->chatWithFile();

        Conversation::query()->whereKey($conversation)->update(['archived_at' => now()]);

        $this->upload($a, $conversation, [$this->pdf()])->assertForbidden();
        $this->assertSame(1, MessageAttachment::query()->count());

        // History is kept: members can still open what was sent.
        $this->actingAs($b)->get("/chat/{$conversation}/attachments/{$attachment->id}")->assertOk();
    }

    public function test_responses_never_expose_the_storage_path(): void
    {
        $a = $this->chatUser();
        $b = $this->chatUser();
        $conversation = $this->openDirect($a, $b);

        $sent = $this->upload($a, $conversation, [$this->pdf('plan.pdf')])->assertCreated();
        $attachment = MessageAttachment::query()->firstOrFail();

        $listed = $this->actingAs($b)->getJson("/chat/{$conversation}/messages")->assertOk();

        foreach ([$sent->getContent(), $listed->getContent()] as $json) {
            $this->assertStringNotContainsString('chat-attachments', $json);
            $this->assertStringNotContainsString(basename($attachment->path), $json);
            $this->assertStringNotContainsString('"path"', $json);
            $this->assertStringNotContainsString('"disk"', $json);
        }

        $listed->assertJsonPath('data.0.attachments.0.name', 'plan.pdf')
            ->assertJsonPath('data.0.attachments.0.url', "/chat/{$conversation}/attachments/{$attachment->id}");
    }

    public function test_the_url_in_the_message_list_downloads_the_file(): void
    {
        [, $b, $conversation] = $this->chatWithFile();

        $url = $this->actingAs($b)->getJson("/chat/{$conversation}/messages")->json('data.0.attachments.0.url');

        $this->actingAs($b)->get($url)->assertOk();
    }

    public function test_file_names_are_cleaned(): void
    {
        $this->assertSame('c.pdf', ChatAttachmentService::cleanName("a/b\\c\u{202E}.pdf"));
        $this->assertSame('passwd.pdf', ChatAttachmentService::cleanName('../../etc/passwd.pdf'));
        $this->assertSame('file', ChatAttachmentService::cleanName('   '));
        $this->assertSame('file', ChatAttachmentService::cleanName('..'));
        $this->assertSame('a b.txt', ChatAttachmentService::cleanName("a\x00 \t b.txt"));
        $this->assertLessThanOrEqual(150, mb_strlen(ChatAttachmentService::cleanName(str_repeat('a', 400).'.pdf')));
        $this->assertStringEndsWith('.pdf', ChatAttachmentService::cleanName(str_repeat('a', 400).'.pdf'));
    }
}
