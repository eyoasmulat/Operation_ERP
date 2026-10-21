<?php

namespace Tests\Feature\Tasks;

use App\Authorization\DataScope;
use App\Models\OrganizationalUnit;
use App\Models\Task;
use App\Models\TaskAttachment;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\Concerns\InteractsWithAccessControl;
use Tests\TestCase;

class TaskAttachmentTest extends TestCase
{
    use InteractsWithAccessControl, RefreshDatabase;

    private const ALL = ['tasks.view', 'tasks.create', 'tasks.update', 'tasks.assign', 'tasks.change_status'];

    private OrganizationalUnit $unit;

    protected function setUp(): void
    {
        parent::setUp();

        $this->syncPermissions();
        $this->unit = OrganizationalUnit::factory()->create();
        Storage::fake('local');
    }

    private function admin(): User
    {
        return $this->userWithPermissions(self::ALL, DataScope::All);
    }

    private function task(array $overrides = []): Task
    {
        return Task::factory()->create(['organizational_unit_id' => $this->unit->id, ...$overrides]);
    }

    public function test_attachments_can_be_uploaded_downloaded_and_soft_deleted(): void
    {
        $admin = $this->admin();
        $task = $this->task();

        $this->actingAs($admin)->post("/tasks/{$task->id}/attachments", [
            'title' => 'Acceptance screenshot',
            'file' => UploadedFile::fake()->create('proof.pdf', 120, 'application/pdf'),
        ])->assertRedirect();

        $attachment = TaskAttachment::query()->firstOrFail();
        $this->assertSame('Acceptance screenshot', $attachment->title);
        $this->assertSame($admin->id, $attachment->uploaded_by);
        Storage::disk('local')->assertExists($attachment->path);

        $this->actingAs($admin)->get("/tasks/{$task->id}/attachments/{$attachment->id}/download")->assertOk();

        $other = $this->task();
        $this->actingAs($admin)->get("/tasks/{$other->id}/attachments/{$attachment->id}/download")->assertNotFound();

        $this->actingAs($admin)->delete("/tasks/{$task->id}/attachments/{$attachment->id}")->assertRedirect();
        Storage::disk('local')->assertExists($attachment->path);
        $this->actingAs($admin)->get("/tasks/{$task->id}/attachments/{$attachment->id}/download")->assertNotFound();
    }

    public function test_the_attachment_type_is_validated(): void
    {
        $admin = $this->admin();
        $task = $this->task();

        $this->actingAs($admin)->post("/tasks/{$task->id}/attachments", [
            'title' => 'Bad',
            'file' => UploadedFile::fake()->create('virus.exe', 10),
        ])->assertSessionHasErrors('file');
    }

    public function test_closed_tasks_reject_new_attachments(): void
    {
        $admin = $this->admin();
        $task = $this->task(['status' => 'completed']);

        $this->actingAs($admin)->post("/tasks/{$task->id}/attachments", [
            'title' => 'Late evidence',
            'file' => UploadedFile::fake()->create('proof.pdf', 20, 'application/pdf'),
        ])->assertSessionHasErrors('access');
    }

    public function test_viewers_can_download_but_cannot_upload(): void
    {
        $viewer = $this->userWithPermissions(['tasks.view'], DataScope::All);
        $task = $this->task();
        $attachment = $task->attachments()->create([
            'title' => 'Spec',
            'path' => 'task-attachments/spec.pdf',
            'original_name' => 'spec.pdf',
            'size' => 10,
            'uploaded_by' => $this->admin()->id,
        ]);
        Storage::disk('local')->put($attachment->path, 'pdf');

        $this->actingAs($viewer)->get("/tasks/{$task->id}/attachments/{$attachment->id}/download")->assertOk();
        $this->actingAs($viewer)->post("/tasks/{$task->id}/attachments", [
            'title' => 'Nope',
            'file' => UploadedFile::fake()->create('x.pdf', 10, 'application/pdf'),
        ])->assertForbidden();
    }
}
