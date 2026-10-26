<?php

namespace App\Http\Controllers\Projects;

use App\Http\Controllers\Access\AccessController;
use App\Models\Project;
use App\Models\ProjectDocument;
use App\Services\Audit\AuditAccessLogger;
use App\Services\Projects\ProjectService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Throwable;

class ProjectDocumentController extends AccessController
{
    public function __construct(private readonly ProjectService $projects) {}

    public function store(Request $request, Project $project): RedirectResponse
    {
        $data = $request->validate([
            'title' => ['required', 'string', 'max:255'],
            'file' => ['required', 'file', 'max:'.(int) config('projects.documents.max_kb'), 'mimes:'.implode(',', (array) config('projects.documents.mimes'))],
        ]);

        try {
            $this->projects->addDocument($project, $request->file('file'), $data['title'], $request->user());
        } catch (Throwable $e) {
            return $this->failure($e);
        }

        return back()->with('status', 'Document uploaded.');
    }

    public function download(Project $project, ProjectDocument $document): StreamedResponse
    {
        abort_if($document->trashed() || ! Storage::disk('local')->exists($document->path), 404);

        app(AuditAccessLogger::class)->downloaded('project.document_downloaded', $document, request()->user(), [
            'filename' => $document->original_name,
            'project_id' => $project->id,
        ]);

        return Storage::disk('local')->download($document->path, $document->original_name);
    }

    public function destroy(Request $request, Project $project, ProjectDocument $document): RedirectResponse
    {
        try {
            $this->projects->removeDocument($project, $document, $request->user());
        } catch (Throwable $e) {
            return $this->failure($e);
        }

        return back()->with('status', 'Document removed. The file is retained.');
    }
}
