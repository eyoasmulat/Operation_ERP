<?php
namespace App\Http\Controllers;
use App\Models\BusinessDocument;
use App\Models\DocumentCategory;
use App\Models\DocumentType;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Yajra\DataTables\Facades\DataTables;

class BusinessDocumentController extends Controller
{
    public function index(Request $request): Response
    {
        $actor = $request->user();

        abort_unless($actor->can('documents.view'), 403);

        return Inertia::render('documents/index', [
            'types' => DocumentType::query()
                ->where('is_active', true)
                ->orderBy('name')
                ->get(['id', 'name', 'slug']),

            'categories' => DocumentCategory::query()
                ->where('is_active', true)
                ->orderBy('name')
                ->get(['id', 'name', 'slug']),

            'owners' => $actor->can('documents.update')
                ? User::query()->orderBy('name')->get(['id', 'name'])
                : [],

            'filters' => [
                'type' => (string) $request->query('type', ''),
                'category' => (string) $request->query('category', ''),
                'owner' => (string) $request->query('owner', ''),
                'archived_only' => $request->boolean('archived_only'),
            ],

            'can' => [
                'upload' => $actor->can('documents.upload'),
                'update' => $actor->can('documents.update'),
                'delete' => $actor->can('documents.delete'),
                'download' => $actor->can('documents.download'),
            ],
        ]);
    }

    public function data(Request $request): JsonResponse
    {
        $actor = $request->user();

        abort_unless($actor->can('documents.view'), 403);

        $archivedOnly = $request->boolean('archived_only');

        /*
         * This implementation requires BusinessDocument to use Laravel's
         * SoftDeletes trait and the table to have a deleted_at column.
         */
        $query = $archivedOnly
            ? BusinessDocument::withTrashed()
                ->whereNotNull('deleted_at')
                ->with(['owner:id,name', 'uploader:id,name'])
            : BusinessDocument::query()
                ->with(['owner:id,name', 'uploader:id,name']);

        if (! $actor->can('documents.view_all')) {
            $query->where('owner_id', $actor->id);
        }

        $query
            ->when(
                $request->filled('type'),
                fn (Builder $q) => $q->where(
                    'document_type',
                    $request->string('type')->toString()
                )
            )
            ->when(
                $request->filled('category'),
                fn (Builder $q) => $q->where(
                    'category',
                    $request->string('category')->toString()
                )
            )
            ->when(
                $request->filled('owner') && $actor->can('documents.view_all'),
                fn (Builder $q) => $q->where(
                    'owner_id',
                    $request->integer('owner')
                )
            );

        $typeNames = DocumentType::query()
            ->where('is_active', true)
            ->pluck('name', 'slug');

        return DataTables::eloquent($query)
            ->editColumn('title', function (BusinessDocument $document): string {
                $details = $document->description
                    ? '<span class="block text-xs text-muted-foreground">'
                        . e($document->description)
                        . '</span>'
                    : '';

                $tags = is_array($document->tags) && count($document->tags)
                    ? '<span class="block text-xs text-muted-foreground">'
                        . e(implode(', ', $document->tags))
                        . '</span>'
                    : '';

                $archived = $document->trashed()
                    ? '<span class="ml-2 rounded bg-slate-100 px-2 py-0.5 text-xs">Archived</span>'
                    : '';

                return '<span class="font-semibold">'
                    . e($document->title)
                    . '</span>'
                    . $archived
                    . $details
                    . $tags;
            })
            ->filterColumn('title', function ($q, string $keyword): void {
                $like = '%' . mb_strtolower($keyword) . '%';

                $q->where(function ($nested) use ($like): void {
                    $nested
                        ->whereRaw('LOWER(title) LIKE ?', [$like])
                        ->orWhereRaw('LOWER(original_name) LIKE ?', [$like]);
                });
            })
            ->addColumn(
                'owner',
                fn (BusinessDocument $document): string =>
                    e($document->owner?->name ?? 'Unknown')
            )
            ->addColumn('file', function (BusinessDocument $document): string {
                return '<span class="font-medium">'
                    . e($document->original_name)
                    . '</span>'
                    . '<span class="block text-xs text-muted-foreground">'
                    . number_format(($document->size ?? 0) / 1024, 1)
                    . ' KB</span>';
            })
            ->addColumn(
                'actions',
                function (BusinessDocument $document) use ($actor): string {
                    $html = '<div class="flex justify-end gap-2">';

                    $canAccessDocument =
                        $actor->can('documents.view_all')
                        || (int) $document->owner_id === (int) $actor->id;

                    if (
                        $actor->can('documents.download')
                        && $canAccessDocument
                    ) {
                        $html .= '<a class="text-sm font-semibold text-primary underline" href="'
                            . e(route('documents.download', $document))
                            . '">Download</a>';
                    }

                    // Do not offer edit or archive actions on archived records.
                    if (! $document->trashed()) {
                        if (
                            $actor->can('documents.update')
                            && $canAccessDocument
                        ) {
                            $html .= '<button type="button"'
                                . ' class="text-sm font-semibold text-primary underline"'
                                . ' data-action="edit"'
                                . ' data-id="' . e((string) $document->id) . '"'
                                . ' data-title="' . e($document->title) . '"'
                                . ' data-description="' . e($document->description ?? '') . '"'
                                . ' data-category="' . e($document->category) . '"'
                                . ' data-type="' . e($document->document_type) . '"'
                                . ' data-owner="' . e((string) $document->owner_id) . '"'
                                . '>Edit</button>';
                        }

                        if (
                            $actor->can('documents.delete')
                            && $canAccessDocument
                        ) {
                            $html .= '<button type="button"'
                                . ' class="text-sm font-semibold text-destructive underline"'
                                . ' data-action="delete"'
                                . ' data-id="' . e((string) $document->id) . '"'
                                . '>Archive</button>';
                        }
                    }

                    return $html . '</div>';
                }
            )
            ->editColumn(
                'document_type',
                fn (BusinessDocument $document): string =>
                    $typeNames->get($document->document_type)
                    ?? ucwords(str_replace('_', ' ', $document->document_type))
            )
            ->editColumn(
                'created_at',
                fn (BusinessDocument $document): string =>
                    $document->created_at?->format('Y-m-d') ?? '—'
            )
            ->rawColumns(['title', 'file', 'actions'])
            ->only([
                'title',
                'file',
                'document_type',
                'category',
                'owner',
                'created_at',
                'actions',
            ])
            ->toJson();
    }

    public function store(Request $request): RedirectResponse
    {
        $actor = $request->user();

        abort_unless($actor->can('documents.upload'), 403);

        $data = $request->validate([
            'title' => ['required', 'string', 'max:255'],
            'description' => ['nullable', 'string', 'max:5000'],
            'document_type' => [
                'required',
                'string',
                Rule::exists('document_types', 'slug')->where('is_active', true),
            ],
            'category' => [
                'required',
                'string',
                Rule::exists('document_categories', 'name')->where('is_active', true),
            ],
            'owner_id' => ['nullable', 'integer', 'exists:users,id'],
            'tags' => ['nullable', 'string', 'max:500'],
            'file' => [
                'required',
                'file',
                'max:20480',
                'mimes:pdf,doc,docx,xls,xlsx,csv,ppt,pptx,txt,rtf,odt,ods,odp,jpg,jpeg,png,gif,webp,svg',
            ],
        ]);

        $ownerId = $actor->can('documents.update') && ! empty($data['owner_id'])
            ? (int) $data['owner_id']
            : $actor->id;

        $file = $request->file('file');
        $path = $file->store('business-documents', 'local');

        try {
            BusinessDocument::create([
                'title' => $data['title'],
                'description' => $data['description'] ?? null,
                'document_type' => $data['document_type'],
                'category' => $data['category'],
                'tags' => isset($data['tags'])
                    ? array_values(array_filter(array_map(
                        'trim',
                        explode(',', $data['tags'])
                    )))
                    : [],
                'path' => $path,
                'original_name' => $file->getClientOriginalName(),
                'mime_type' => $file->getMimeType(),
                'size' => $file->getSize(),
                'owner_id' => $ownerId,
                'uploaded_by' => $actor->id,
            ]);
        } catch (\Throwable $exception) {
            Storage::disk('local')->delete($path);
            throw $exception;
        }

        return back()->with('status', 'Document uploaded successfully.');
    }

    public function update(
        Request $request,
        BusinessDocument $document
    ): RedirectResponse {
        $actor = $request->user();

        abort_unless($actor->can('documents.update'), 403);

        abort_unless(
            $actor->can('documents.view_all')
                || (int) $document->owner_id === (int) $actor->id,
            403
        );

        $data = $request->validate([
            'title' => ['required', 'string', 'max:255'],
            'description' => ['nullable', 'string', 'max:5000'],
            'document_type' => [
                'required',
                'string',
                Rule::exists('document_types', 'slug')->where('is_active', true),
            ],
            'category' => [
                'required',
                'string',
                Rule::exists('document_categories', 'name')->where('is_active', true),
            ],
            'owner_id' => ['required', 'integer', 'exists:users,id'],
        ]);

        if (! $actor->can('documents.view_all')) {
            unset($data['owner_id']);
        }

        $document->update($data);

        return back()->with('status', 'Document details updated.');
    }

    public function download(
        Request $request,
        BusinessDocument $document
    ): StreamedResponse {
        $actor = $request->user();

        abort_unless($actor->can('documents.download'), 403);

        abort_unless(
            $actor->can('documents.view_all')
                || (int) $document->owner_id === (int) $actor->id,
            403
        );

        abort_unless(Storage::disk('local')->exists($document->path), 404);

        return Storage::disk('local')->download(
            $document->path,
            $document->original_name
        );
    }

    public function destroy(
        Request $request,
        BusinessDocument $document
    ): RedirectResponse {
        $actor = $request->user();

        abort_unless($actor->can('documents.delete'), 403);

        abort_unless(
            $actor->can('documents.view_all')
                || (int) $document->owner_id === (int) $actor->id,
            403
        );

        // Requires SoftDeletes on BusinessDocument.
        // The actual file in private storage is deliberately retained.
        $document->delete();

        return back()->with(
            'status',
            'Document archived. The stored file is retained.'
        );
    }
}
