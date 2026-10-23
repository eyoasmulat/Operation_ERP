<?php

namespace App\Http\Controllers\Chat;

use App\Http\Controllers\Controller;
use App\Models\Conversation;
use App\Models\Project;
use App\Models\ProjectDocument;
use App\Models\Task;
use App\Models\Ticket;
use App\Models\User;
use App\Services\Chat\RecordLinkService;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

/**
 * Feeds the "link a record" picker. It only ever returns records the person can already view:
 * the list is narrowed with each model's own visibleTo() scope and every row is re-checked by its policy.
 * Documents are narrowed to projects the person may view documents of, then re-checked with viewDocuments.
 */
class RecordLinkSearchController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $this->authorize('viewAny', Conversation::class);

        $data = $request->validate([
            'type' => ['required', 'string', 'in:'.implode(',', array_keys(RecordLinkService::TYPES))],
            'q' => ['nullable', 'string', 'max:60'],
        ]);

        $user = $request->user();
        $term = mb_strtolower(trim((string) ($data['q'] ?? '')));
        $like = '%'.addcslashes($term, '%_\\').'%';

        if ($data['type'] === 'document') {
            return response()->json(['data' => $this->documents($user, $term, $like)]);
        }

        [$class, $numberColumn, $titleColumn] = match ($data['type']) {
            'task' => [Task::class, 'task_number', 'title'],
            'ticket' => [Ticket::class, 'ticket_number', 'title'],
            default => [Project::class, 'project_number', 'name'],
        };

        $query = $class::query()->visibleTo($user);

        if ($term !== '') {
            $query->where(fn ($w) => $w
                ->whereRaw("LOWER({$titleColumn}) LIKE ?", [$like])
                ->orWhereRaw("LOWER({$numberColumn}) LIKE ?", [$like]));
        }

        $gate = Gate::forUser($user);

        $rows = $query->orderByDesc('id')->limit(30)->get()
            ->filter(fn (Model $record) => $gate->allows('view', $record))
            ->take(8)
            ->map(fn (Model $record) => [
                'type' => $data['type'],
                'id' => (int) $record->getKey(),
                'number' => $record->{$numberColumn},
                'title' => (string) $record->{$titleColumn},
                'status' => $record->status,
            ])
            ->values();

        return response()->json(['data' => $rows]);
    }

    /** @return list<array<string, mixed>> */
    private function documents(User $user, string $term, string $like): array
    {
        $projects = Project::query()->accessibleBy($user, 'projects.view_documents')->select('projects.id');

        $query = ProjectDocument::query()->whereIn('project_id', $projects)->with('project');

        if ($term !== '') {
            $query->where(fn ($w) => $w
                ->whereRaw("LOWER(title) LIKE ? ESCAPE '\\'", [$like])
                ->orWhereRaw("LOWER(original_name) LIKE ? ESCAPE '\\'", [$like]));
        }

        $gate = Gate::forUser($user);

        return $query->orderByDesc('id')->limit(30)->get()
            ->filter(fn (ProjectDocument $document) => $document->project !== null
                && $gate->allows('viewDocuments', $document->project))
            ->take(8)
            ->map(fn (ProjectDocument $document) => [
                'type' => 'document',
                'id' => (int) $document->getKey(),
                'number' => $document->project->project_number,
                'title' => (string) $document->title,
                'status' => null,
            ])
            ->values()
            ->all();
    }
}
