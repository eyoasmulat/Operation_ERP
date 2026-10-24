<?php
namespace Tests\Feature;
use App\Models\BusinessDocument;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class BusinessDocumentTest extends TestCase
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

        $role = Role::findOrCreate('document-test-admin', 'web');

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

    public function test_authorized_user_can_open_documents_page(): void
    {
        $response = $this->actingAs($this->user)
            ->get('/documents');

        $response->assertOk();
    }

    public function test_authorized_user_can_upload_a_document(): void
    {
        $file = UploadedFile::fake()->create(
            'policy.pdf',
            100,
            'application/pdf'
        );

        $response = $this->actingAs($this->user)
            ->post('/documents', [
                'title' => 'Company Policy',
                'description' => 'Automated test document',
                'document_type' => 'other',
                'category' => 'General',
                'tags' => 'policy,test',
                'file' => $file,
            ]);

        $response->assertSessionHasNoErrors();

        $this->assertDatabaseHas('business_documents', [
            'title' => 'Company Policy',
            'uploaded_by' => $this->user->id,
        ]);
    }

    public function test_upload_requires_a_file(): void
    {
        $response = $this->actingAs($this->user)
            ->post('/documents', [
                'title' => 'Missing File',
                'description' => 'This upload has no file',
                'document_type' => 'other',
                'category' => 'General',
            ]);

        $response->assertSessionHasErrors('file');
    }

    public function test_unauthenticated_user_cannot_open_documents(): void
    {
        $response = $this->get('/documents');

        $response->assertRedirect();
    }

    public function test_user_without_upload_permission_cannot_upload(): void
    {
        $user = User::factory()->create();

        $file = UploadedFile::fake()->create(
            'restricted.pdf',
            100,
            'application/pdf'
        );

        $response = $this->actingAs($user)
            ->post('/documents', [
                'title' => 'Restricted document',
                'document_type' => 'other',
                'category' => 'General',
                'file' => $file,
            ]);

        $response->assertForbidden();
    }

    public function test_oversized_file_is_rejected(): void
    {
        $file = UploadedFile::fake()->create(
            'large.pdf',
            25000,
            'application/pdf'
        );

        $response = $this->actingAs($this->user)
            ->post('/documents', [
                'title' => 'Oversized document',
                'document_type' => 'other',
                'category' => 'General',
                'file' => $file,
            ]);

        $response->assertSessionHasErrors('file');
    }
}
