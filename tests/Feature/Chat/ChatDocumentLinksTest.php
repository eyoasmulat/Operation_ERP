<?php

namespace Tests\Feature\Chat;

use App\Models\Project;
use App\Models\ProjectDocument;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Route;
use Illuminate\Testing\TestResponse;
use Tests\Concerns\InteractsWithAccessControl;
use Tests\Feature\Chat\Concerns\CreatesChats;
use Tests\TestCase;

/**
 * Document links follow the project's own rule: a person may link or see a document only if they may
 * view that project's documents (ProjectPolicy::viewDocuments). Everyone else gets the same placeholder
 * as for any other record they cannot open.
 *
 * Projects are built with Project::factory(); if your factory needs different attributes, adjust project() below.
 */
class ChatDocumentLinksTest extends TestCase
{
    use CreatesChats;
    use InteractsWithAccessControl;
    use RefreshDatabase;

    private function project(User $owner, User $lead): Project
    {
        // Owner and lead are "involved", so they can open the project whatever its visibility is.
        return Project::factory()->create(['owner_user_id' => $owner->id, 'lead_user_id' => $lead->id]);
    }

    private function document(Project $project, User $uploader, string $title = 'Site plan'): ProjectDocument
    {
        return ProjectDocument::query()->create([
            'project_id' => $project->id,
            'title' => $title,
            'path' => 'project-documents/'.uniqid().'.pdf',
            'original_name' => 'site-plan.pdf',
            'size' => 1024,
            'uploaded_by' => $uploader->id,
        ]);
    }

    private function link(User $from, int $conversation, int $documentId): TestResponse
    {
        return $this->actingAs($from)->postJson("/chat/{$conversation}/messages", [
            'body' => 'see this file',
            'links' => [['type' => 'document', 'id' => $documentId]],
        ]);
    }

    public function test_a_document_can_be_linked_by_someone_who_may_view_it(): void
    {
        $a = $this->chatUser('Alice Docs', ['projects.view_documents']);
        $b = $this->chatUser('Bob Docs', ['projects.view_documents']);
        $document = $this->document($this->project($a, $b), $a);
        $id = $this->direct($a, $b);

        $this->link($a, $id, $document->id)
            ->assertCreated()
            ->assertJsonPath('data.links.0.available', true)
            ->assertJsonPath('data.links.0.type', 'document')
            ->assertJsonPath('data.links.0.title', 'Site plan');

        $this->actingAs($b)->getJson("/chat/{$id}/messages")
            ->assertJsonPath('data.0.links.0.available', true)
            ->assertJsonPath('data.0.links.0.title', 'Site plan');
    }

    public function test_the_card_never_exposes_the_storage_path(): void
    {
        $a = $this->chatUser('Alice Docs', ['projects.view_documents']);
        $b = $this->chatUser('Bob Docs', ['projects.view_documents']);
        $document = $this->document($this->project($a, $b), $a);
        $id = $this->direct($a, $b);

        $response = $this->link($a, $id, $document->id)->assertCreated();

        $this->assertStringNotContainsString($document->path, $response->getContent());
        $this->assertStringNotContainsString('project-documents', $response->getContent());
    }

    public function test_someone_without_document_access_cannot_link_it(): void
    {
        $a = $this->chatUser('Alice Docs', ['projects.view_documents']);
        $b = $this->chatUser('Bob Docs', ['projects.view_documents']);
        $noDocs = $this->chatUser('Nina NoDocs'); // no projects.view_documents
        $document = $this->document($this->project($a, $b), $a);
        $id = $this->direct($noDocs, $b);

        $this->link($noDocs, $id, $document->id)
            ->assertUnprocessable()
            ->assertJsonValidationErrors('links');

        // A document that does not exist gives the same answer, so ids cannot be probed.
        $this->link($noDocs, $id, 999999)->assertUnprocessable()->assertJsonValidationErrors('links');
        $this->assertDatabaseCount('message_links', 0);
    }

    public function test_a_viewer_without_access_sees_a_placeholder_and_nothing_else(): void
    {
        $a = $this->chatUser('Alice Docs', ['projects.view_documents']);
        $b = $this->chatUser('Bob Docs', ['projects.view_documents']);
        $viewer = $this->chatUser('Vera Viewer'); // may chat, may NOT open documents
        $document = $this->document($this->project($a, $b), $a, 'Confidential tender');
        $id = $this->direct($a, $viewer);

        $this->link($a, $id, $document->id)->assertCreated();

        $response = $this->actingAs($viewer)->getJson("/chat/{$id}/messages")
            ->assertOk()
            ->assertJsonPath('data.0.links.0.available', false)
            ->assertJsonMissingPath('data.0.links.0.title')
            ->assertJsonMissingPath('data.0.links.0.url')
            ->assertJsonMissingPath('data.0.links.0.number');

        $this->assertStringNotContainsString('Confidential tender', $response->getContent());
        $this->assertStringNotContainsString('site-plan.pdf', $response->getContent());
    }

    public function test_a_removed_document_turns_into_a_placeholder_and_cannot_be_linked_again(): void
    {
        $a = $this->chatUser('Alice Docs', ['projects.view_documents']);
        $b = $this->chatUser('Bob Docs', ['projects.view_documents']);
        $document = $this->document($this->project($a, $b), $a);
        $id = $this->direct($a, $b);

        $this->link($a, $id, $document->id)->assertCreated();
        $document->delete();

        $this->actingAs($b)->getJson("/chat/{$id}/messages")
            ->assertJsonPath('data.0.links.0.available', false);

        $this->link($a, $id, $document->id)->assertUnprocessable();
    }

    public function test_the_card_points_to_the_projects_own_download_route(): void
    {
        $a = $this->chatUser('Alice Docs', ['projects.view_documents']);
        $b = $this->chatUser('Bob Docs', ['projects.view_documents']);
        $project = $this->project($a, $b);
        $document = $this->document($project, $a);
        $id = $this->direct($a, $b);

        $url = $this->link($a, $id, $document->id)->assertCreated()->json('data.links.0.url');

        $expected = Route::has('projects.documents.download')
            ? route('projects.documents.download', ['project' => $project->id, 'document' => $document->id], false)
            : route('projects.show', $project->id, false);

        $this->assertSame($expected, $url);
    }

    public function test_the_picker_only_offers_documents_the_person_may_open(): void
    {
        $a = $this->chatUser('Alice Docs', ['projects.view_documents']);
        $b = $this->chatUser('Bob Docs', ['projects.view_documents']);
        $noDocs = $this->chatUser('Nina NoDocs');
        $this->document($this->project($a, $b), $a, 'Foundation drawings');

        $uri = collect(Route::getRoutes()->getRoutes())
            ->first(fn ($route) => str_contains($route->getActionName(), 'RecordLinkSearchController'))
            ->uri();

        $this->actingAs($a)->getJson('/'.$uri.'?type=document&q=foundation')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.title', 'Foundation drawings')
            ->assertJsonPath('data.0.type', 'document');

        $this->actingAs($noDocs)->getJson('/'.$uri.'?type=document&q=foundation')
            ->assertOk()
            ->assertJsonCount(0, 'data');
    }
}
