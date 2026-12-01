<?php

namespace App\Services\Documents;

use App\Models\BusinessDocument;
use App\Models\BusinessDocumentLink;
use App\Models\User;
use App\Services\Audit\AuditTrail;
use Illuminate\Database\Eloquent\Builder;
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

    /**
     * Map of linkable alias => human-readable label for dynamic UI dropdowns.
     *
     * @return array<string, string>
     */
    public function labelsMap(): array
    {
        $map = [];
        foreach ($this->types() as $type) {
            $map[$type] = $this->typeLabel($type);
        }

        return $map;
    }

    public function typeLabel(string $type): string
    {
        $def = $this->definition($type);

        return $def['label'] ?? ucfirst(str_replace('_', ' ', $type));
    }

    /**
     * @return class-string<Model>|null
     */
    public function modelClass(string $type): ?string
    {
        $def = $this->definition($type);

        return $def['model'] ?? null;
    }

    public function permission(string $type): string
    {
        $def = $this->definition($type);

        return (string) ($def['permission'] ?? '');
    }

    public function canAccess(User $actor, string $type, Model $record): bool
    {
        $permission = $this->permission($type);
        if ($permission === '') {
            return false;
        }

        return $actor->can($permission, $record) || $actor->can('view', $record);
    }

    public function find(string $type, int $id): Model
    {
        $class = $this->modelClass($type);

        if ($class === null) {
            throw ValidationException::withMessages(['linkable_type' => 'That kind of record cannot be linked.']);
        }

        return $class::query()->findOrFail($id);
    }

    /**
     * Records the actor may link a document to (dynamically queried from config/documents.php).
     *
     * @return list<array{id: int, label: string}>
     */
    public function search(User $actor, string $type, string $term): array
    {
        $def = $this->definition($type);
        if ($def === null) {
            return [];
        }

        /** @var class-string<Model> $class */
        $class = $def['model'];
        $permission = (string) $def['permission'];
        $scope = $def['scope'] ?? null;
        $searchColumns = (array) ($def['search_columns'] ?? []);

        $term = mb_strtolower(trim($term));
        $like = '%'.addcslashes($term, '%_\\').'%';

        /** @var Builder<Model> $query */
        $query = $class::query();

        if ($scope === 'visibleTo' && method_exists($class, 'scopeVisibleTo')) {
            $query->visibleTo($actor, $permission);
        } elseif ($scope === 'accessibleBy' && method_exists($class, 'scopeAccessibleBy')) {
            $query->accessibleBy($actor, $permission);
        } elseif (! $actor->can($permission)) {
            return [];
        }

        if ($term !== '' && $searchColumns !== []) {
            $query->where(function (Builder $w) use ($searchColumns, $like): void {
                foreach ($searchColumns as $index => $col) {
                    $safeCol = preg_replace('/[^a-zA-Z0-9_]/', '', (string) $col);
                    if ($safeCol === '') {
                        continue;
                    }
                    $sql = "LOWER(COALESCE({$safeCol}, '')) LIKE ? ESCAPE '\\'";
                    if ($index === 0) {
                        $w->whereRaw($sql, [$like]);
                    } else {
                        $w->orWhereRaw($sql, [$like]);
                    }
                }
            });
        }

        return $query->orderByDesc('id')->limit(40)->get()
            ->filter(fn (Model $record): bool => $this->canAccess($actor, $type, $record))
            ->take(12)
            ->map(fn (Model $record): array => [
                'id' => (int) $record->getKey(),
                'label' => $this->label($type, $record),
            ])
            ->values()
            ->all();
    }

    public function link(User $actor, BusinessDocument $document, string $type, int $id): BusinessDocumentLink
    {
        $record = $this->find($type, $id);

        if (! $this->canAccess($actor, $type, $record)) {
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

        $class = $this->modelClass($link->linkable_type);
        $record = $class !== null ? $class::query()->find($link->linkable_id) : null;
        $label = $record === null ? "#{$link->linkable_id}" : $this->label($link->linkable_type, $record);

        $link->delete();

        $this->audit->record('business_document.link_removed', $document, ['type' => $link->linkable_type, 'record' => $label], null, null, $actor);
    }

    public function label(string $type, Model $record): string
    {
        $def = $this->definition($type);
        $columns = (array) ($def['label_columns'] ?? []);

        $parts = [];
        foreach ($columns as $col) {
            $value = trim((string) ($record->getAttribute((string) $col) ?? ''));
            if ($value !== '') {
                $parts[] = $value;
            }
        }

        if ($parts !== []) {
            return implode(' · ', $parts);
        }

        return $this->typeLabel($type).' #'.$record->getKey();
    }

    public function url(string $type, int $id): string
    {
        $def = $this->definition($type);
        $template = (string) ($def['url'] ?? '/documents');

        return str_replace('{id}', (string) $id, $template);
    }

    /**
     * Normalize both associative config definitions and legacy [Model::class, 'permission'] tuples.
     *
     * @return array{
     *     model: class-string<Model>,
     *     permission: string,
     *     label: string,
     *     url: string,
     *     scope: ?string,
     *     search_columns: list<string>,
     *     label_columns: list<string>
     * }|null
     */
    private function definition(string $type): ?array
    {
        $raw = config("documents.linkable.{$type}");
        if (! is_array($raw)) {
            return null;
        }

        // Legacy 2-tuple fallback: [Model::class, 'permission']
        if (isset($raw[0]) && is_string($raw[0])) {
            return [
                'model' => $raw[0],
                'permission' => (string) ($raw[1] ?? ''),
                'label' => ucfirst(str_replace('_', ' ', $type)),
                'url' => '/documents',
                'scope' => null,
                'search_columns' => [],
                'label_columns' => [],
            ];
        }

        if (! isset($raw['model']) || ! is_string($raw['model'])) {
            return null;
        }

        return [
            'model' => $raw['model'],
            'permission' => (string) ($raw['permission'] ?? ''),
            'label' => (string) ($raw['label'] ?? ucfirst(str_replace('_', ' ', $type))),
            'url' => (string) ($raw['url'] ?? '/documents'),
            'scope' => isset($raw['scope']) ? (string) $raw['scope'] : null,
            'search_columns' => array_values((array) ($raw['search_columns'] ?? [])),
            'label_columns' => array_values((array) ($raw['label_columns'] ?? [])),
        ];
    }
}
