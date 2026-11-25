<?php

namespace Tests\Feature\Documents;

use App\Authorization\DataScope;
use App\Models\BusinessDocument;
use App\Models\DocumentCategory;
use App\Models\DocumentType;
use App\Models\ResourceShare;
use App\Models\Task;
use App\Models\User;
use App\Services\Documents\DocumentNumbering;
use App\Services\Notifications\ReminderScanner;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Spatie\Activitylog\Models\Activity;
use Tests\Concerns\InteractsWithAccessControl;
use Tests\TestCase;

class ControlledDocumentsTest extends TestCase
{
    use InteractsWithAccessControl, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('local');
        $this->syncPermissions();
        config(['app.name' => 'AIT Technology', 'documents.numbering.company_code' => 'AUTO']);
    }

    private function member(array $extra = [], DataScope $scope = DataScope::Own): User
    {
        return $this->userWithPermissions(['documents.view', 'documents.upload', 'documents.download', 'documents.update', ...$extra], $scope);
    }

    private function payload(array $overrides = []): array
    {
        return $overrides + [
            'title' => 'Leave policy',
            'document_type' => DocumentType::query()->where('is_active', true)->value('slug'),
            'category' => DocumentCategory::query()->where('is_active', true)->value('name'),
            'file' => UploadedFile::fake()->create('leave policy.pdf', 100, 'application/pdf'),
        ];
    }

    public function test_the_number_uses_the_company_code_type_code_month_and_a_sequence(): void
    {
        $numbering = app(DocumentNumbering::class);
        $slug = DocumentType::query()->where('is_active', true)->value('slug');
        $code = $numbering->typeCode($slug);
        $stamp = now()->format('Ym');

        $this->assertSame('AIT', $numbering->companyCode());
        $this->assertSame("AIT-{$code}-{$stamp}-0001", $numbering->issue($slug));
        $this->assertSame("AIT-{$code}-{$stamp}-0002", $numbering->issue($slug));
        $this->assertSame("AIT-{$code}-{$stamp}-0003", $numbering->preview($slug));
    }

    public function test_the_pattern_company_code_and_padding_come_from_settings(): void
    {
        config(['documents.numbering.pattern' => '{COMPANY}/{YY}/{SEQ}', 'documents.numbering.company_code' => 'acme', 'documents.numbering.padding' => 3]);

        // Slashes are not allowed in numbers because the number becomes a file name.
        $this->assertSame('ACME'.now()->format('y').'001', app(DocumentNumbering::class)->issue('other'));
    }

    public function test_a_pattern_without_a_sequence_still_produces_unique_numbers(): void
    {
        config(['documents.numbering.pattern' => '{COMPANY}-{TYPE}']);
        $numbering = app(DocumentNumbering::class);

        $this->assertNotSame($numbering->issue('other'), $numbering->issue('other'));
    }

    public function test_downloaded_file_name_carries_the_number_and_version_not_the_uploaded_name(): void
    {
        $this->assertSame('AIT-SOP-202610-0007_v3.pdf', app(DocumentNumbering::class)->downloadName('AIT-SOP-202610-0007', 3, 'Final FINAL (copy).PDF'));
    }

    public function test_uploading_creates_a_numbered_private_document_with_a_first_version(): void
    {
        $user = $this->member();

        $this->actingAs($user)->post('/documents', $this->payload())->assertRedirect();

        $doc = BusinessDocument::query()->firstOrFail();
        $this->assertStringStartsWith('AIT-', $doc->document_number);
        $this->assertSame('draft', $doc->status);
        $this->assertSame($user->id, $doc->owner_id);
        $this->assertSame(1, $doc->versions()->count());
        $this->assertTrue(Storage::disk('local')->exists($doc->path));
        $this->assertStringNotContainsString('leave policy', $doc->path);
        $this->assertFalse(Storage::disk('public')->exists($doc->path));
    }

    public function test_dangerous_file_types_are_refused(): void
    {
        $user = $this->member();

        $this->actingAs($user)->post('/documents', $this->payload(['file' => UploadedFile::fake()->create('x.svg', 5, 'image/svg+xml')]))->assertSessionHasErrors('file');
        $this->actingAs($user)->post('/documents', $this->payload(['file' => UploadedFile::fake()->create('x.php', 5, 'text/x-php')]))->assertSessionHasErrors('file');
        $this->assertSame(0, BusinessDocument::query()->count());
    }

    public function test_people_see_only_documents_their_data_scope_allows(): void
    {
        $mine = $this->member();
        $other = $this->member();
        BusinessDocument::factory()->create(['owner_id' => $mine->id, 'title' => 'Mine']);
        $theirs = BusinessDocument::factory()->create(['owner_id' => $other->id, 'title' => 'Theirs']);

        $this->actingAs($mine)->getJson('/documents/data?draw=1&start=0&length=50')->assertOk()->assertJsonPath('recordsTotal', 1);
        $this->actingAs($mine)->get("/documents/{$theirs->id}")->assertForbidden();
        $this->actingAs($mine)->get("/documents/{$theirs->id}/download")->assertForbidden();
    }

    public function test_a_refused_download_is_written_to_the_audit_log(): void
    {
        $viewer = $this->member();
        $doc = BusinessDocument::factory()->create();

        $this->actingAs($viewer)->get("/documents/{$doc->id}/download")->assertForbidden();

        $this->assertTrue(Activity::query()->where('event', 'business_document.download_denied')->where('subject_id', $doc->id)->exists());
    }

    public function test_download_streams_the_requested_version_under_a_numbered_name_and_is_audited(): void
    {
        $owner = $this->member();
        $this->actingAs($owner)->post('/documents', $this->payload())->assertRedirect();
        $doc = BusinessDocument::query()->firstOrFail();

        $response = $this->actingAs($owner)->get("/documents/{$doc->id}/download")->assertOk();

        $this->assertStringContainsString($doc->document_number.'_v1.pdf', $response->headers->get('content-disposition'));
        $this->assertSame('nosniff', $response->headers->get('x-content-type-options'));
        $this->assertTrue(Activity::query()->where('event', 'business_document.downloaded')->where('subject_id', $doc->id)->exists());
    }

    public function test_confidential_documents_need_the_confidential_permission_except_for_their_owner(): void
    {
        $owner = $this->member();
        $reader = $this->member([], DataScope::All);
        $cleared = $this->member(['documents.view_confidential'], DataScope::All);
        $doc = BusinessDocument::factory()->create(['owner_id' => $owner->id, 'confidentiality' => 'confidential']);

        $this->actingAs($reader)->get("/documents/{$doc->id}")->assertForbidden();
        $this->actingAs($reader)->getJson('/documents/data?draw=1&start=0&length=50')->assertJsonPath('recordsTotal', 0);
        $this->actingAs($cleared)->get("/documents/{$doc->id}")->assertOk();
        $this->actingAs($owner)->get("/documents/{$doc->id}")->assertOk();
    }

    public function test_a_new_version_keeps_history_and_sends_an_approved_document_back_to_draft(): void
    {
        $owner = $this->member();
        $doc = BusinessDocument::factory()->create(['owner_id' => $owner->id, 'status' => 'approved']);
        $doc->versions()->create(['version_number' => 1, 'path' => $doc->path, 'original_name' => 'file.pdf', 'size' => 13]);

        $this->actingAs($owner)->post("/documents/{$doc->id}/versions", [
            'file' => UploadedFile::fake()->create('v2.pdf', 50, 'application/pdf'),
            'change_note' => 'Updated section 3',
        ])->assertRedirect();

        $doc->refresh();
        $this->assertSame(2, $doc->current_version);
        $this->assertSame('draft', $doc->status);
        $this->assertSame([2, 1], $doc->versions()->pluck('version_number')->all());
        $this->assertTrue(Activity::query()->where('event', 'business_document.version_added')->exists());
    }

    public function test_a_document_in_review_cannot_be_changed(): void
    {
        $owner = $this->member();
        $doc = BusinessDocument::factory()->create(['owner_id' => $owner->id, 'status' => 'in_review']);

        $this->actingAs($owner)->post("/documents/{$doc->id}/versions", ['file' => UploadedFile::fake()->create('v2.pdf', 5, 'application/pdf')])->assertSessionHasErrors('file');
        $this->assertSame(1, $doc->refresh()->current_version);
    }

    public function test_review_and_approval_follow_the_rules(): void
    {
        $owner = $this->member();
        $approver = $this->userWithPermissions(['documents.view', 'documents.download', 'documents.approve'], DataScope::All);
        $doc = BusinessDocument::factory()->create(['owner_id' => $owner->id, 'uploaded_by' => $owner->id]);

        // A reviewer is required to send for review, and must be able to approve.
        $this->actingAs($owner)->post("/documents/{$doc->id}/status", ['status' => 'in_review'])->assertSessionHasErrors('reviewer_user_id');
        $this->actingAs($owner)->post("/documents/{$doc->id}/status", ['status' => 'in_review', 'reviewer_user_id' => $owner->id])->assertSessionHasErrors('reviewer_user_id');

        $this->actingAs($owner)->post("/documents/{$doc->id}/status", ['status' => 'in_review', 'reviewer_user_id' => $approver->id])->assertSessionHasNoErrors();
        $this->assertSame('in_review', $doc->refresh()->status);

        // Only people with the approval permission can decide.
        $this->actingAs($owner)->post("/documents/{$doc->id}/status", ['status' => 'approved'])->assertForbidden();

        // The person who uploaded this version cannot approve it, even with the permission.
        $doc->update(['uploaded_by' => $approver->id]);
        $this->actingAs($approver)->post("/documents/{$doc->id}/status", ['status' => 'approved'])->assertSessionHasErrors('status');
        $doc->update(['uploaded_by' => $owner->id]);

        // Rejecting needs a reason.
        $this->actingAs($approver)->post("/documents/{$doc->id}/status", ['status' => 'rejected'])->assertSessionHasErrors('note');

        $this->actingAs($approver)->post("/documents/{$doc->id}/status", ['status' => 'approved'])->assertSessionHasNoErrors();
        $doc->refresh();
        $this->assertSame('approved', $doc->status);
        $this->assertSame($approver->id, $doc->decided_by);
        $this->assertNotNull($doc->decided_at);
        $this->assertSame(1, $owner->notifications()->count());
        $this->assertSame(1, $approver->notifications()->count());
    }

    public function test_linking_needs_permission_on_the_record_and_never_widens_document_access(): void
    {
        $owner = $this->member(['tasks.view']);
        $outsider = $this->member(['tasks.view']);
        $assignee = $this->member(['tasks.view']);
        $task = Task::factory()->create(['assignee_user_id' => $assignee->id]);
        $doc = BusinessDocument::factory()->create(['owner_id' => $owner->id]);

        // The owner may only link to records they can view; give them the task through a second task they own.
        $ownTask = Task::factory()->create(['assignee_user_id' => $owner->id, 'title' => 'Owner visible task']);
        $options = $this->actingAs($owner)->getJson('/documents/linkable-search?type=task&q=Owner')->assertOk()->json('data');
        $this->assertTrue(collect($options)->contains(fn (array $row) => $row['id'] === $ownTask->id));
        $this->assertFalse(collect($options)->contains(fn (array $row) => $row['id'] === $task->id));

        $this->actingAs($owner)->post("/documents/{$doc->id}/links", ['linkable_type' => 'task', 'linkable_id' => $ownTask->id])->assertSessionHasNoErrors();
        $this->assertSame(1, $doc->links()->count());
        $this->actingAs($owner)->getJson("/documents/linked/task/{$ownTask->id}")->assertOk()->assertJsonCount(1, 'documents');

        // A task assignee sees the task but not a document they could not open anyway.
        $doc->links()->create(['linkable_type' => 'task', 'linkable_id' => $task->id]);
        $this->actingAs($assignee)->getJson("/documents/linked/task/{$task->id}")->assertOk()->assertJsonCount(0, 'documents');

        // Someone who cannot view the task cannot list its documents either.
        $this->actingAs($outsider)->getJson("/documents/linked/task/{$task->id}")->assertForbidden();

        $noTask = $this->member();
        $this->actingAs($noTask)->post('/documents', $this->payload())->assertRedirect();
        $mine = BusinessDocument::query()->where('owner_id', $noTask->id)->firstOrFail();
        $this->actingAs($noTask)->post("/documents/{$mine->id}/links", ['linkable_type' => 'task', 'linkable_id' => $task->id])->assertSessionHasErrors('linkable_id');
    }

    public function test_sharing_one_document_gives_access_to_that_document_only(): void
    {
        $owner = $this->member(['documents.share']);
        $colleague = $this->member();
        $shared = BusinessDocument::factory()->create(['owner_id' => $owner->id]);
        $private = BusinessDocument::factory()->create(['owner_id' => $owner->id]);

        $this->actingAs($colleague)->get("/documents/{$shared->id}")->assertForbidden();

        $this->actingAs($owner)->post("/documents/{$shared->id}/shares", ['grantee_type' => 'user', 'grantee_id' => $colleague->id, 'permission' => 'documents.view'])->assertSessionHasNoErrors();
        $this->flushAccess();

        $this->actingAs($colleague)->get("/documents/{$shared->id}")->assertOk();
        $this->actingAs($colleague)->get("/documents/{$private->id}")->assertForbidden();
    }

    public function test_sharing_with_download_permission_grants_both_view_and_download_and_supports_revoke_and_reshare(): void
    {
        $owner = $this->member(['documents.share']);
        $colleague = $this->member();

        $this->actingAs($owner)->post('/documents', $this->payload())->assertRedirect();
        $doc = BusinessDocument::query()->where('owner_id', $owner->id)->firstOrFail();

        $this->actingAs($colleague)->get("/documents/{$doc->id}")->assertForbidden();
        $this->actingAs($colleague)->get("/documents/{$doc->id}/download")->assertForbidden();

        // Share with "View and download" (documents.download)
        $this->actingAs($owner)->post("/documents/{$doc->id}/shares", [
            'grantee_type' => 'user',
            'grantee_id' => $colleague->id,
            'permission' => 'documents.download',
        ])->assertSessionHasNoErrors();
        $this->flushAccess();

        $this->actingAs($colleague)->get("/documents/{$doc->id}")->assertOk();
        $this->actingAs($colleague)->get("/documents/{$doc->id}/download")->assertOk();

        // Revoke share — access removed
        $share = ResourceShare::query()->where('shareable_id', $doc->id)->firstOrFail();
        $this->actingAs($owner)->post("/documents/{$doc->id}/shares/{$share->id}/revoke")->assertRedirect();
        $this->flushAccess();

        $this->actingAs($colleague)->get("/documents/{$doc->id}")->assertForbidden();
        $this->actingAs($colleague)->get("/documents/{$doc->id}/download")->assertForbidden();

        // Re-share with "View and download" + 5-minute expiry — access restored
        $this->actingAs($owner)->post("/documents/{$doc->id}/shares", [
            'grantee_type' => 'user',
            'grantee_id' => $colleague->id,
            'permission' => 'documents.download',
            'expires_at' => now()->addMinutes(5)->format('Y-m-d\TH:i'),
        ])->assertSessionHasNoErrors();
        $this->flushAccess();

        $this->actingAs($colleague)->get("/documents/{$doc->id}")->assertOk();
        $this->actingAs($colleague)->get("/documents/{$doc->id}/download")->assertOk();
    }

    public function test_confidential_documents_cannot_be_shared_individually(): void
    {
        $owner = $this->member(['documents.share']);
        $colleague = $this->member();
        $doc = BusinessDocument::factory()->create(['owner_id' => $owner->id, 'confidentiality' => 'confidential']);

        $this->actingAs($owner)->post("/documents/{$doc->id}/shares", ['grantee_type' => 'user', 'grantee_id' => $colleague->id, 'permission' => 'documents.view'])->assertSessionHasErrors('share');
    }

    public function test_archiving_keeps_every_version_and_file_and_can_be_undone(): void
    {
        $user = $this->member(['documents.delete']);
        $this->actingAs($user)->post('/documents', $this->payload())->assertRedirect();
        $doc = BusinessDocument::query()->firstOrFail();

        $this->actingAs($user)->delete("/documents/{$doc->id}")->assertRedirect('/documents');

        $this->assertSoftDeleted($doc);
        $this->assertTrue(Storage::disk('local')->exists($doc->path));
        $this->assertSame(1, $doc->versions()->count());

        $this->actingAs($user)->post("/documents/{$doc->id}/restore")->assertRedirect();
        $this->assertNotSoftDeleted($doc);
    }

    public function test_expiry_and_review_reminders_go_to_the_owner_once_a_day(): void
    {
        $owner = $this->member();
        BusinessDocument::factory()->create(['owner_id' => $owner->id, 'expires_on' => now()->addDays(5)->toDateString(), 'review_due_on' => now()->addDays(3)->toDateString()]);
        BusinessDocument::factory()->create(['owner_id' => $owner->id, 'expires_on' => now()->addDays(200)->toDateString()]);

        app(ReminderScanner::class)->run();
        app(ReminderScanner::class)->run();

        // One expiry and one review reminder for the first document; nothing for the one expiring in 200 days.
        $this->assertSame(2, $owner->notifications()->count());
    }

    public function test_dashboard_document_counts_match_the_document_list(): void
    {
        $reviewer = $this->userWithPermissions(['documents.view', 'documents.approve'], DataScope::All);
        BusinessDocument::factory()->count(2)->create(['status' => 'in_review', 'reviewer_user_id' => $reviewer->id]);
        BusinessDocument::factory()->create(['status' => 'in_review']);

        $metric = collect($this->actingAs($reviewer)->get('/dashboard')->viewData('page')['props']['dashboard']['metrics'])->firstWhere('key', 'documents.awaiting_review');
        $this->assertSame(2, $metric['value']);

        $rows = $this->actingAs($reviewer)->getJson('/documents/data?draw=1&start=0&length=50&'.parse_url($metric['href'], PHP_URL_QUERY))->json('recordsTotal');
        $this->assertSame(2, $rows);
    }
}
