<?php

namespace App\Services\Documents;

use App\Models\BusinessDocument;
use App\Models\BusinessDocumentLink;
use App\Models\EmployeeProfile;
use App\Models\Project;
use App\Models\Task;
use App\Models\Ticket;
use App\Models\User;
use App\Services\Audit\AuditTrail;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Validation\ValidationException;

final class DocumentLinker
{
    public function __construct(private readonly AuditTrail $audit) {}

    /** @return list<string> */
    public function types(): array
    {
        return array_keys((array) config('documents.linkable', []));
    }

    public function find(string $type, int $id): Model
    {
        $class = config("documents.linkable.{$type}.0");

        if ($class === null) {
            throw ValidationException::withMessages(['linkable_type' => 'That kind of record cannot be linked.']);
        }

        return $class::query()->findOrFail($id);
    }

    /**
     * Records the actor may link a document to (already visible to them).
     *
     * @return list<array{id: int, label: string}>
     */
    public function search(User $actor, string $type, string $term): array
    {
        if (! in_array($type, $this->types(), true)) {
            return [];
        }

        $permission = (string) config("documents.linkable.{$type}.1");
        $term = mb_strtolower(trim($term));
        $like = '%'.addcslashes($term, '%_\\').'%';

        $query = match ($type) {
            'project' => Project::query()->visibleTo($actor, $permission)
                ->when($term !== '', fn ($q) => $q->where(fn ($w) => $w
                    ->whereRaw('LOWER(name) LIKE ? ESCAPE \'\\\'', [$like])
                    ->orWhereRaw('LOWER(project_number) LIKE ? ESCAPE \'\\\'', [$like]))),
            'task' => Task::query()->visibleTo($actor, $permission)
                ->when($term !== '', fn ($q) => $q->where(fn ($w) => $w
                    ->whereRaw('LOWER(title) LIKE ? ESCAPE \'\\\'', [$like])
                    ->orWhereRaw('LOWER(task_number) LIKE ? ESCAPE \'\\\'', [$like]))),
            'ticket' => Ticket::query()->visibleTo($actor, $permission)
                ->when($term !== '', fn ($q) => $q->where(fn ($w) => $w
                    ->whereRaw('LOWER(title) LIKE ? ESCAPE \'\\\'', [$like])
                    ->orWhereRaw('LOWER(ticket_number) LIKE ? ESCAPE \'\\\'', [$like]))),
            'employee' => EmployeeProfile::query()->accessibleBy($actor, $permission)
                ->when($term !== '', fn ($q) => $q->where(fn ($w) => $w
                    ->whereRaw('LOWER(full_name) LIKE ? ESCAPE \'\\\'', [$like])
                    ->orWhereRaw('LOWER(COALESCE(employee_number, \'\')) LIKE ? ESCAPE \'\\\'', [$like]))),
            default => null,
        };

        if ($query === null) {
            return [];
        }

        return $query->orderByDesc('id')->limit(40)->get()
            ->filter(fn (Model $record) => $actor->can($permission, $record))
            ->take(12)
            ->map(fn (Model $record) => [
                'id' => (int) $record->getKey(),
                'label' => $this->label($type, $record),
            ])
            ->values()
            ->all();
    }

    public function link(User $actor, BusinessDocument $document, string $type, int $id): BusinessDocumentLink
    {
        $record = $this->find($type, $id);

        if (! $actor->can((string) config("documents.linkable.{$type}.1"), $record)) {
            throw ValidationException::withMessages(['linkable_id' => 'You cannot link to a record you are not allowed to view.']);
        }

        $link = BusinessDocumentLink::query()->firstOrCreate(
            ['business_document_id' => $document->getKey(), 'linkable_type' => $type, 'linkable_id' => $id],
            ['linked_by' => $actor->getKey()],
        );

        if ($link->wasRecentlyCreated) {
            $this->audit->record('business_document.link_added', $document, null, ['type' => $type, 'record' => $this->label($type, $record)], null, $actor);
        }

        return $link;
    }

    public function unlink(User $actor, BusinessDocument $document, BusinessDocumentLink $link): void
    {
        abort_unless((int) $link->business_document_id === (int) $document->getKey(), 404);

        $record = config("documents.linkable.{$link->linkable_type}.0")::query()->find($link->linkable_id);
        $label = $record === null ? "#{$link->linkable_id}" : $this->label($link->linkable_type, $record);

        $link->delete();

        $this->audit->record('business_document.link_removed', $document, ['type' => $link->linkable_type, 'record' => $label], null, null, $actor);
    }

    public function label(string $type, Model $record): string
    {
        return match (true) {
            $record instanceof Project => trim($record->project_number.' · '.$record->name, ' ·'),
            $record instanceof Task => trim($record->task_number.' · '.$record->title, ' ·'),
            $record instanceof Ticket => trim($record->ticket_number.' · '.$record->title, ' ·'),
            $record instanceof EmployeeProfile => trim($record->full_name.($record->employee_number ? " ({$record->employee_number})" : '')),
            default => ucfirst($type).' #'.$record->getKey(),
        };
    }

    public function url(string $type, int $id): string
    {
        return match ($type) {
            'project' => "/projects/{$id}",
            'task' => "/tasks/{$id}",
            'ticket' => "/tickets/{$id}",
            'employee' => "/employees/{$id}",
            default => '/documents',
        };
    }
}
