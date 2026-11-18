<?php

namespace Tests\Feature\Documents;

use App\Models\BusinessDocument;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class BusinessDocumentLinkTest extends TestCase
{
    use RefreshDatabase;

    protected User $user;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('local');

        Permission::findOrCreate('documents.view', 'web');
        Permission::findOrCreate('documents.upload', 'web');
        Permission::findOrCreate('documents.update', 'web');
        Permission::findOrCreate('documents.delete', 'web');
        Permission::findOrCreate('documents.download', 'web');

        $role = Role::findOrCreate('document-link-tester', 'web');

        $role->syncPermissions([
            'documents.view',
            'documents.upload',
            'documents.update',
            'documents.delete',
            'documents.download',
        ]);

        $this->user = User::factory()->create();
        $this->user->assignRole($role);
    }

    /** @return array<string, mixed> */
    private function linkPayload(array $overrides = []): array
    {
        return array_merge([
            'title' => 'Vendor Portal',
            'document_type' => 'other',
            'category' => 'General',
            'url' => 'https://vendor.example.com/portal',
        ], $overrides);
    }

    private function createLinkDocument(): BusinessDocument
    {
        $this->actingAs($this->user)
            ->post('/documents', $this->linkPayload())
            ->assertSessionHasNoErrors();

        return BusinessDocument::query()->firstOrFail();
    }

    public function test_authorized_user_can_store_a_link_as_a_document(): void
    {
        $response = $this->actingAs($this->user)->post('/documents', $this->linkPayload());

        $response->assertSessionHasNoErrors();

        $document = BusinessDocument::query()->firstOrFail();

        $response->assertRedirect(route('documents.show', $document));
        $this->assertSame('https://vendor.example.com/portal', $document->url);
        $this->assertNull($document->path);
        $this->assertNull($document->original_name);
        $this->assertSame(0, $document->current_version);
        $this->assertSame(0, $document->versions()->count());
    }

    public function test_file_upload_keeps_the_document_without_a_link(): void
    {
        $file = UploadedFile::fake()->create('policy.pdf', 100, 'application/pdf');

        $this->actingAs($this->user)
            ->post('/documents', $this->linkPayload(['file' => $file, 'url' => null]))
            ->assertSessionHasNoErrors();

        $document = BusinessDocument::query()->firstOrFail();

        $this->assertNull($document->url);
        $this->assertNotNull($document->path);
        $this->assertSame(1, $document->current_version);
        $this->assertSame(1, $document->versions()->count());
    }

    public function test_downloading_a_link_document_redirects_to_the_stored_url(): void
    {
        $document = $this->createLinkDocument();

        $response = $this->actingAs($this->user)->get("/documents/{$document->id}/download");

        $response->assertRedirect('https://vendor.example.com/portal');
    }

    public function test_user_without_download_permission_cannot_open_a_link_document(): void
    {
        $document = $this->createLinkDocument();

        $viewer = User::factory()->create();
        $viewerRole = Role::findOrCreate('document-link-viewer', 'web');
        $viewerRole->syncPermissions(['documents.view']);
        $viewer->assignRole($viewerRole);

        $this->actingAs($viewer)->get("/documents/{$document->id}/download")->assertForbidden();
    }

    public function test_creating_a_document_without_a_file_or_a_link_reports_a_file_error(): void
    {
        $response = $this->actingAs($this->user)->post('/documents', [
            'title' => 'Nothing attached',
            'document_type' => 'other',
            'category' => 'General',
        ]);

        $response->assertSessionHasErrors('file');
        $this->assertSame(0, BusinessDocument::query()->count());
    }

    public function test_creating_a_document_with_both_a_file_and_a_link_reports_a_link_error(): void
    {
        $file = UploadedFile::fake()->create('policy.pdf', 100, 'application/pdf');

        $response = $this->actingAs($this->user)
            ->post('/documents', $this->linkPayload(['file' => $file]));

        $response->assertSessionHasErrors('url');
        $this->assertSame(0, BusinessDocument::query()->count());
    }

    public function test_storing_a_link_rejects_a_non_http_address(): void
    {
        $response = $this->actingAs($this->user)
            ->post('/documents', $this->linkPayload(['url' => 'javascript:alert(1)']));

        $response->assertSessionHasErrors('url');
        $this->assertSame(0, BusinessDocument::query()->count());
    }

    public function test_link_document_rejects_a_file_version_upload(): void
    {
        $document = $this->createLinkDocument();

        $response = $this->actingAs($this->user)->post("/documents/{$document->id}/versions", [
            'file' => UploadedFile::fake()->create('later.pdf', 100, 'application/pdf'),
        ]);

        $response->assertSessionHasErrors('file');
        $this->assertSame(0, $document->versions()->count());
        $this->assertSame('https://vendor.example.com/portal', $document->refresh()->url);
    }

    public function test_editing_details_can_replace_the_link_address(): void
    {
        $document = $this->createLinkDocument();

        $response = $this->actingAs($this->user)->put("/documents/{$document->id}", [
            'title' => 'Vendor Portal',
            'document_type' => 'other',
            'category' => 'General',
            'url' => 'https://vendor.example.com/new-portal',
        ]);

        $response->assertSessionHasNoErrors();
        $this->assertSame('https://vendor.example.com/new-portal', $document->refresh()->url);
    }

    public function test_unauthenticated_request_cannot_store_a_link(): void
    {
        $response = $this->post('/documents', $this->linkPayload());

        $response->assertRedirect();
        $this->assertSame(0, BusinessDocument::query()->count());
    }
}
