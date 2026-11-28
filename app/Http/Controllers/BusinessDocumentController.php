<?php

namespace App\Http\Controllers;

use App\Http\Requests\Documents\DocumentTableFilterRequest;
use App\Models\BusinessDocument;
use App\Models\BusinessDocumentLink;
use App\Models\DocumentCategory;
use App\Models\DocumentType;
use App\Models\EmployeeProfile;
use App\Models\OrganizationalUnit;
use App\Models\ResourceShare;
use App\Models\User;
use App\Services\Access\AccessGrantService;
use App\Services\Audit\AuditAccessLogger;
use App\Services\Documents\DocumentAccess;
use App\Services\Documents\DocumentLinker;
use App\Services\Documents\DocumentNumbering;
use App\Services\Documents\DocumentService;
use App\Services\Documents\DocumentTableQuery;
use App\Services\StatusTransitions;
use App\Support\DataTableHtml;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Throwable;
use Yajra\DataTables\Facades\DataTables;

class BusinessDocumentController extends Controller
{
    public function __construct(
        private readonly DocumentService $documents,
        private readonly DocumentAccess $access,
        private readonly DocumentLinker $linker,
        private readonly StatusTransitions $statuses,
        private readonly DocumentNumbering $numbering,
    ) {}

    public function index(Request $request): Response
    {
        $actor = $request->user();
        abort_unless($actor->can('documents.view'), 403);

        $linkFilters = [];
        foreach ($this->linker->types() as $linkType) {
            $linkFilters[$linkType] = $request->integer($linkType) ?: null;
        }

        return Inertia::render('documents/index', [
            'types' => DocumentType::query()->where('is_active', true)->orderBy('name')->get(['id', 'name', 'slug']),
            'categories' => DocumentCategory::query()->where('is_active', true)->orderBy('name')->get(['id', 'name', 'slug']),
            'statuses' => $this->statuses->labels('document'),
            'units' => OrganizationalUnit::query()->orderBy('name')->get(['id', 'name']),
            'owners' => User::query()->activeWithAnyPermission(['documents.view', 'documents.upload', 'documents.update'])->orderBy('name')->limit(500)->get(['id', 'name']),
            'filters' => [
                'type' => (string) $request->query('type', ''),
                'category' => (string) $request->query('category', ''),
                'status' => (string) $request->query('status', ''),
                'unit' => $request->integer('unit') ?: null,
                'owner' => (string) $request->query('owner', ''),
                'mine' => $request->boolean('mine'),
                'awaiting' => $request->boolean('awaiting'),
                'expiring' => $request->boolean('expiring'),
                'review_due' => $request->boolean('review_due'),
                'archived_only' => $request->boolean('archived_only'),
                ...$linkFilters,
            ],
            'can' => [
                'upload' => $actor->can('documents.upload'),
                'manageTypes' => $actor->can('documents.update'),
            ],
        ]);
    }

    public function data(DocumentTableFilterRequest $request, DocumentTableQuery $tableQuery): JsonResponse
    {
        $actor = $request->user();
        abort_unless($actor->can('documents.view'), 403);

        $query = $tableQuery->baseQuery($actor);
        $query = $tableQuery->applyFilters($query, $request->filters(), $actor);

        $statusLabels = $this->statuses->labels('document');
        $typeNames = DocumentType::query()->pluck('name', 'slug');
        $today = now()->toDateString();

        return DataTables::eloquent($query)
            ->filter(function ($q) use ($tableQuery, $request): void {
                $keyword = is_array($request->input('search'))
                    ? ($request->input('search.value') ?: null)
                    : ($request->input('search') ?: null);

                // Full DataTables requests send columns and route search via filterColumn(). Simple requests omit columns; apply here to avoid double-searching.
                if ($keyword && ! $request->has('columns')) {
                    $tableQuery->applySearch($q, $keyword);
                }
            }, true)
            ->editColumn('title', function (BusinessDocument $d): string {
                $archived = $d->trashed() ? '<span class="ml-2 rounded bg-slate-100 px-2 py-0.5 text-xs">Archived</span>' : '';
                $lock = $d->isConfidential() ? '<span class="ml-2 rounded bg-amber-100 px-2 py-0.5 text-xs text-amber-800">Confidential</span>' : '';
                $link = filled($d->url) ? '<span class="ml-2 rounded bg-emerald-100 px-2 py-0.5 text-xs text-emerald-800">Link</span>' : '';
                $version = $d->current_version > 0 ? ' · v'.(int) $d->current_version : '';

                return '<a href="'.e(route('documents.show', $d, false)).'" class="font-semibold text-primary hover:underline">'.e($d->title).'</a>'.$archived.$lock.$link
                    .'<span class="block font-mono text-xs text-muted-foreground">'.e((string) $d->document_number).$version.'</span>';
            })
            ->filterColumn('title', function ($q, string $keyword): void {
                $like = '%'.mb_strtolower($keyword).'%';
                $q->where(fn ($w) => $w
                    ->whereRaw('LOWER(business_documents.title) LIKE ?', [$like])
                    ->orWhereRaw('LOWER(business_documents.document_number) LIKE ?', [$like])
                    ->orWhereRaw('LOWER(business_documents.original_name) LIKE ?', [$like])
                    ->orWhereRaw('LOWER(business_documents.url) LIKE ?', [$like])
                    ->orWhereRaw('LOWER(business_documents.description) LIKE ?', [$like]));
            })
            ->addColumn('kind', fn (BusinessDocument $d) => e($typeNames->get($d->document_type) ?? ucwords(str_replace(['_', '-'], ' ', (string) $d->document_type))).'<span class="block text-xs text-muted-foreground">'.e((string) $d->category).'</span>')
            ->addColumn('owner', fn (BusinessDocument $d) => e($d->owner?->name ?? '—').($d->unit ? '<span class="block text-xs text-muted-foreground">'.e($d->unit->name).'</span>' : ''))
            ->addColumn('state', function (BusinessDocument $d) use ($statusLabels): string {
                return '<span class="font-medium">'.e($statusLabels[$d->status] ?? $d->status).'</span>';
            })
            ->addColumn('dates', function (BusinessDocument $d) use ($today): string {
                $parts = [];

                if ($d->expires_on) {
                    $late = $d->expires_on->toDateString() < $today;
                    $parts[] = '<span class="'.($late ? 'font-semibold text-red-700' : '').'">'.($late ? 'Expired ' : 'Expires ').e($d->expires_on->toDateString()).'</span>';
                }

                if ($d->review_due_on) {
                    $late = $d->review_due_on->toDateString() < $today;
                    $parts[] = '<span class="'.($late ? 'font-semibold text-amber-700' : '').'">Review '.e($d->review_due_on->toDateString()).'</span>';
                }

                return $parts === [] ? '—' : implode('<span class="block"></span>', $parts);
            })
            ->addColumn('actions', function (BusinessDocument $d) use ($actor): string {
                $buttons = [];
                $buttons[] = DataTableHtml::eyeLink(route('documents.show', $d, false), 'View document');

                if ($this->access->allows($actor, $d, 'download')) {
                    $buttons[] = DataTableHtml::downloadLink(route('documents.download', $d, false), 'Download');
                }

                return DataTableHtml::actions($buttons);
            })
            ->rawColumns(['title', 'kind', 'owner', 'state', 'dates', 'actions'])
            ->only(['title', 'kind', 'owner', 'state', 'dates', 'actions'])
            ->toJson();
    }

    public function create(Request $request): Response
    {
        $actor = $request->user();
        abort_unless($actor->can('documents.upload'), 403);

        $link = null;

        if ($request->filled('link_type') && $request->filled('link_id') && in_array($request->query('link_type'), $this->linker->types(), true)) {
            try {
                $linkType = (string) $request->query('link_type');
                $record = $this->linker->find($linkType, $request->integer('link_id'));
                $link = $this->linker->canAccess($actor, $linkType, $record)
                    ? ['type' => $linkType, 'id' => (int) $record->getKey(), 'label' => $this->linker->label($linkType, $record)]
                    : null;
            } catch (Throwable) {
                $link = null;
            }
        }

        return Inertia::render('documents/create', $this->formOptions($actor) + [
            'defaults' => [
                'organizational_unit_id' => EmployeeProfile::query()->where('user_id', $actor->getKey())->value('organizational_unit_id'),
                'document_date' => now()->toDateString(),
            ],
            'link' => $link,
            'numberPreview' => $this->numbering->preview((string) (DocumentType::query()->where('is_active', true)->orderBy('name')->value('slug') ?? 'other')),
        ]);
    }

    public function numberPreview(Request $request): JsonResponse
    {
        abort_unless($request->user()->can('documents.upload'), 403);

        return response()->json(['number' => $this->numbering->preview((string) $request->query('type', 'other'))]);
    }

    public function store(Request $request): RedirectResponse
    {
        $actor = $request->user();
        abort_unless($actor->can('documents.upload'), 403);

        $data = $request->validate($this->rules($actor) + [
            'file' => ['nullable', 'file', 'max:'.(int) config('documents.upload.max_kb'), 'mimes:'.implode(',', (array) config('documents.upload.mimes'))],
            'links' => ['nullable', 'array', 'max:20'],
            'links.*.type' => ['required', Rule::in($this->linker->types())],
            'links.*.id' => ['required', 'integer'],
        ]);

        $hasFile = $request->hasFile('file');
        $hasUrl = $request->filled('url');

        if ($hasFile && $hasUrl) {
            return back()->withErrors(['url' => 'A document carries either a file or a link, not both. Remove one.'])->withInput();
        }

        if (! $hasFile && ! $hasUrl) {
            return back()->withErrors(['file' => 'Upload a file or paste a link.'])->withInput();
        }

        if (! $actor->can('documents.update')) {
            $data['owner_id'] = $actor->getKey();
        }

        $document = $this->documents->create($actor, $data, $hasFile ? $request->file('file') : null, $data['links'] ?? []);

        return redirect()->route('documents.show', $document)->with('status', "Document {$document->document_number} created.");
    }

    public function show(Request $request, BusinessDocument $document): Response
    {
        $actor = $request->user();
        abort_unless($this->access->allows($actor, $document, 'view'), 403);

        app(AuditAccessLogger::class)->viewed('business_document.viewed', $document, $actor, ['number' => $document->document_number]);

        $document->load(['owner:id,name', 'uploader:id,name', 'reviewer:id,name', 'decider:id,name', 'unit:id,name']);

        $canUpdate = $this->access->allows($actor, $document, 'update') && ! $document->trashed();
        $canApprove = $this->access->allows($actor, $document, 'approve');
        $requirements = $this->statuses->requirementsFrom('document', (string) $document->status);

        $transitions = $document->trashed() ? [] : $this->statuses->allowedFrom('document', (string) $document->status)
            ->map(fn ($s) => [
                'key' => $s->key,
                'label' => $s->label,
                'needs_approval' => filled($requirements[$s->key]['required_permission'] ?? null),
                'allowed' => ! filled($requirements[$s->key]['required_permission'] ?? null)
                    ? $this->access->allows($actor, $document, 'update') || $actor->can('documents.update')
                    : $canApprove,
                'needs_reviewer' => in_array('reviewer_user_id', $requirements[$s->key]['required_fields'] ?? [], true),
            ])->values()->all();

        $versions = $document->versions()->with('uploader:id,name')->get()->map(fn ($v) => [
            'number' => (int) $v->version_number,
            'filename' => $v->original_name,
            'size' => (int) $v->size,
            'checksum' => $v->checksum,
            'note' => $v->change_note,
            'by' => $v->uploader?->name,
            'at' => $v->created_at?->toIso8601String(),
            'current' => (int) $v->version_number === (int) $document->current_version,
        ])->all();

        $shares = $this->access->allows($actor, $document, 'share') ? $this->sharesOf($document) : [];

        return Inertia::render('documents/show', [
            'document' => [
                'id' => $document->id,
                'number' => $document->document_number,
                'title' => $document->title,
                'description' => $document->description,
                'type' => $document->document_type,
                'type_name' => DocumentType::query()->where('slug', $document->document_type)->value('name') ?? $document->document_type,
                'category' => $document->category,
                'tags' => $document->tags ?? [],
                'status' => $document->status,
                'status_label' => $this->statuses->labels('document')[$document->status] ?? $document->status,
                'confidentiality' => $document->confidentiality,
                'document_date' => $document->document_date?->toDateString(),
                'expires_on' => $document->expires_on?->toDateString(),
                'review_due_on' => $document->review_due_on?->toDateString(),
                'expired' => $document->isExpired(),
                'owner' => $document->owner ? ['id' => $document->owner->id, 'name' => $document->owner->name] : null,
                'uploader' => $document->uploader?->name,
                'unit' => $document->unit ? ['id' => $document->unit->id, 'name' => $document->unit->name] : null,
                'reviewer' => $document->reviewer ? ['id' => $document->reviewer->id, 'name' => $document->reviewer->name] : null,
                'decided_by' => $document->decider?->name,
                'decided_at' => $document->decided_at?->toIso8601String(),
                'decision_note' => $document->decision_note,
                'current_version' => (int) $document->current_version,
                'url' => $document->url,
                'filename' => $document->original_name,
                'size' => (int) $document->size,
                'archived' => $document->trashed(),
                'editable' => $document->isEditable(),
                'in_review' => $document->status === config('documents.statuses.in_review'),
            ],
            'versions' => $versions,
            'links' => $this->linksOf($document, $actor),
            'transitions' => $transitions,
            'shares' => $shares,
            'linkTypes' => $this->linker->types(),
            'linkTypeLabels' => $this->linker->labelsMap(),
            'can' => [
                'update' => $canUpdate,
                'download' => $this->access->allows($actor, $document, 'download'),
                'approve' => $canApprove,
                'share' => $this->access->allows($actor, $document, 'share') && ! $document->isConfidential() && ! $document->trashed(),
                'delete' => $this->access->allows($actor, $document, 'delete'),
                'upload' => $actor->can('documents.upload'),
            ],
            'form' => $this->formOptions($actor),
            'maxKb' => (int) config('documents.upload.max_kb'),
            'mimes' => (array) config('documents.upload.mimes'),
        ]);
    }

    public function update(Request $request, BusinessDocument $document): RedirectResponse
    {
        $actor = $request->user();
        abort_unless($this->access->allows($actor, $document, 'update') && ! $document->trashed(), 403);

        $data = $request->validate($this->rules($actor));

        if (! $actor->can('documents.update')) {
            unset($data['owner_id']);
        }

        $this->documents->update($actor, $document, $data);

        return back()->with('status', 'Document details updated.');
    }

    public function storeVersion(Request $request, BusinessDocument $document): RedirectResponse
    {
        $actor = $request->user();
        abort_unless($this->access->allows($actor, $document, 'update') && ! $document->trashed(), 403);

        $data = $request->validate([
            'file' => ['required', 'file', 'max:'.(int) config('documents.upload.max_kb'), 'mimes:'.implode(',', (array) config('documents.upload.mimes'))],
            'change_note' => ['nullable', 'string', 'max:1000'],
        ]);

        $this->documents->addVersion($actor, $document, $request->file('file'), $data['change_note'] ?? null);

        return back()->with('status', 'New version uploaded.');
    }

    public function download(Request $request, BusinessDocument $document): StreamedResponse|RedirectResponse
    {
        $actor = $request->user();
        $logger = app(AuditAccessLogger::class);

        if (! $this->access->allows($actor, $document, 'download')) {
            $logger->downloaded('business_document.download_denied', $document, $actor, ['number' => $document->document_number], 'denied');

            abort(403);
        }

        if (filled($document->url)) {
            $logger->downloaded('business_document.downloaded', $document, $actor, [
                'number' => $document->document_number,
                'url' => (string) $document->url,
            ]);

            return redirect()->away((string) $document->url);
        }

        $version = $this->documents->versionFor($document, $request->filled('version') ? $request->integer('version') : null);
        $disk = Storage::disk($this->documents->disk());

        abort_unless($disk->exists($version->path), 404);

        $logger->downloaded('business_document.downloaded', $document, $actor, [
            'number' => $document->document_number,
            'version' => (int) $version->version_number,
            'filename' => $version->original_name,
            'checksum' => $version->checksum,
        ]);

        return $disk->download($version->path, $this->numbering->downloadName((string) $document->document_number, (int) $version->version_number, $version->original_name), [
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'private, no-store',
        ]);
    }

    public function transition(Request $request, BusinessDocument $document): RedirectResponse
    {
        $actor = $request->user();
        abort_unless($this->access->allows($actor, $document, 'view') && ! $document->trashed(), 403);

        $data = $request->validate([
            'status' => ['required', 'string', 'max:30'],
            'note' => ['nullable', 'string', 'max:2000'],
            'reviewer_user_id' => ['nullable', 'integer', 'exists:users,id', $this->reviewerRule()],
        ]);

        // Moving a document is an edit, unless it is the approval step, which has its own permission.
        $isDecision = in_array($data['status'], [config('documents.statuses.approved'), config('documents.statuses.rejected')], true);
        abort_unless($isDecision ? $this->access->allows($actor, $document, 'approve') : $this->access->allows($actor, $document, 'update'), 403);

        if (! empty($data['reviewer_user_id'])) {
            $document->update(['reviewer_user_id' => $data['reviewer_user_id']]);
        }

        $this->documents->transition($actor, $document->refresh(), $data['status'], $data['note'] ?? null);

        return back()->with('status', "Document status updated to \"{$data['status']}\".");
    }

    /** Feeds the link picker: only records the signed-in person may already view. */
    public function searchLinkable(Request $request): JsonResponse
    {
        abort_unless($request->user()->can('documents.view') || $request->user()->can('documents.update'), 403);

        $data = $request->validate([
            'type' => ['required', 'string', Rule::in($this->linker->types())],
            'q' => ['nullable', 'string', 'max:80'],
        ]);

        return response()->json([
            'data' => $this->linker->search($request->user(), $data['type'], (string) ($data['q'] ?? '')),
        ]);
    }

    public function storeLink(Request $request, BusinessDocument $document): RedirectResponse
    {
        $actor = $request->user();
        abort_unless($this->access->allows($actor, $document, 'update') && ! $document->trashed(), 403);

        $data = $request->validate([
            'linkable_type' => ['required', Rule::in($this->linker->types())],
            'linkable_id' => ['required', 'integer'],
        ]);

        $this->linker->link($actor, $document, $data['linkable_type'], (int) $data['linkable_id']);

        return back()->with('status', 'Document linked.');
    }

    public function destroyLink(Request $request, BusinessDocument $document, BusinessDocumentLink $link): RedirectResponse
    {
        $actor = $request->user();
        abort_unless($this->access->allows($actor, $document, 'update') && ! $document->trashed(), 403);

        $this->linker->unlink($actor, $document, $link);

        return back()->with('status', 'Link removed.');
    }

    public function storeShare(Request $request, BusinessDocument $document, AccessGrantService $grants): RedirectResponse
    {
        $actor = $request->user();
        abort_unless($this->access->allows($actor, $document, 'share') && ! $document->trashed(), 403);

        // Confidential documents are never shared one by one: access to them is a permission, not an invitation.
        if ($document->isConfidential()) {
            return back()->withErrors(['share' => 'Confidential documents cannot be shared individually.']);
        }

        $type = $request->input('grantee_type');

        $data = $request->validate([
            'grantee_type' => ['required', Rule::in([ResourceShare::GRANTEE_USER, ResourceShare::GRANTEE_UNIT])],
            'grantee_id' => ['required', 'integer', Rule::exists($type === ResourceShare::GRANTEE_UNIT ? 'organizational_units' : 'users', 'id')],
            'permission' => ['required', Rule::in(['documents.view', 'documents.download'])],
            'expires_at' => ['nullable', 'date', 'after:now'],
        ]);

        $grantee = $data['grantee_type'] === ResourceShare::GRANTEE_UNIT
            ? OrganizationalUnit::query()->findOrFail($data['grantee_id'])
            : User::query()->findOrFail($data['grantee_id']);

        try {
            $grants->share($document, $grantee, $data['permission'], isset($data['expires_at']) ? Carbon::parse($data['expires_at']) : null, $actor);
        } catch (Throwable $e) {
            return back()->withErrors(['share' => $e->getMessage()]);
        }

        return back()->with('status', 'Document shared.');
    }

    public function revokeShare(Request $request, BusinessDocument $document, ResourceShare $share, AccessGrantService $grants): RedirectResponse
    {
        $actor = $request->user();
        abort_unless($this->access->allows($actor, $document, 'share'), 403);
        abort_unless($share->shareable_type === $document->getMorphClass() && (int) $share->shareable_id === (int) $document->getKey(), 404);

        if ($share->revoked_at === null) {
            $grants->revokeShare($share, $actor);
        }

        return back()->with('status', 'Share revoked.');
    }

    public function destroy(Request $request, BusinessDocument $document): RedirectResponse
    {
        $actor = $request->user();
        abort_unless($this->access->allows($actor, $document, 'delete'), 403);

        $this->documents->archive($actor, $document);

        return redirect()->route('documents.index')->with('status', 'Document archived. Every version and file is retained.');
    }

    public function restore(Request $request, BusinessDocument $document): RedirectResponse
    {
        $actor = $request->user();
        abort_unless($document->trashed() && $this->access->allows($actor, $document, 'delete'), 403);

        $this->documents->restore($actor, $document);

        return redirect()->route('documents.show', $document)->with('status', 'Document restored.');
    }

    /** Documents linked to any registered ERP record, for the dynamic <LinkedDocuments> section. */
    public function linked(Request $request, string $type, int $id): JsonResponse
    {
        $actor = $request->user();
        abort_unless(in_array($type, $this->linker->types(), true) && $actor->can('documents.view'), 403);

        $record = $this->linker->find($type, $id);
        abort_unless($this->linker->canAccess($actor, $type, $record), 403);

        $rows = $this->access->visibleTo($actor)
            ->whereIn('business_documents.id', BusinessDocumentLink::query()->where('linkable_type', $type)->where('linkable_id', $id)->select('business_document_id'))
            ->with('owner:id,name')
            ->orderByDesc('business_documents.id')
            ->limit(50)
            ->get();

        return response()->json([
            'type_label' => $this->linker->typeLabel($type),
            'documents' => $rows->map(fn (BusinessDocument $d) => [
                'id' => $d->id,
                'number' => $d->document_number,
                'title' => $d->title,
                'status' => $this->statuses->labels('document')[$d->status] ?? $d->status,
                'version' => (int) $d->current_version,
                'expires_on' => $d->expires_on?->toDateString(),
                'owner' => $d->owner?->name,
                'href' => route('documents.show', $d, false),
                'download' => $this->access->allows($actor, $d, 'download') ? route('documents.download', $d, false) : null,
            ])->all(),
            'can' => [
                'upload' => $actor->can('documents.upload'),
                'link' => $actor->can('documents.update'),
                'new_href' => '/documents/create?'.http_build_query(['link_type' => $type, 'link_id' => $id]),
            ],
        ]);
    }

    /** Quick-search visible controlled documents for inline linking from any module page. */
    public function quickSearch(Request $request): JsonResponse
    {
        $actor = $request->user();
        abort_unless($actor->can('documents.view'), 403);

        $term = mb_strtolower(trim((string) $request->query('q', '')));
        $like = '%'.addcslashes($term, '%_\\').'%';

        $rows = $this->access->visibleTo($actor)
            ->when($term !== '', fn (Builder $q) => $q->where(fn (Builder $w) => $w
                ->whereRaw("LOWER(COALESCE(business_documents.title, '')) LIKE ? ESCAPE '\\'", [$like])
                ->orWhereRaw("LOWER(COALESCE(business_documents.document_number, '')) LIKE ? ESCAPE '\\'", [$like])))
            ->orderByDesc('business_documents.id')
            ->limit(15)
            ->get(['business_documents.id', 'business_documents.document_number', 'business_documents.title']);

        return response()->json([
            'data' => $rows->map(fn (BusinessDocument $d): array => [
                'id' => (int) $d->id,
                'label' => trim("{$d->document_number} · {$d->title}", ' ·'),
            ])->all(),
        ]);
    }

    /** @param  Builder<BusinessDocument>  $query */
    private function applyFilters(Builder $query, Request $request, User $actor): void
    {
        $days = (int) config('documents.reminders.expiry_days', 30);
        $reviewDays = (int) config('documents.reminders.review_days', 14);

        $query
            ->when($request->filled('type'), fn (Builder $q) => $q->where('business_documents.document_type', (string) $request->query('type')))
            ->when($request->filled('category'), fn (Builder $q) => $q->where('business_documents.category', (string) $request->query('category')))
            ->when($request->filled('status'), fn (Builder $q) => $q->where('business_documents.status', (string) $request->query('status')))
            ->when($request->integer('unit') > 0, fn (Builder $q) => $q->where('business_documents.organizational_unit_id', $request->integer('unit')))
            ->when($request->filled('owner'), fn (Builder $q) => $q->where('business_documents.owner_id', $request->integer('owner')))
            ->when($request->boolean('mine'), fn (Builder $q) => $q->where('business_documents.owner_id', $actor->getKey()))
            ->when($request->boolean('awaiting'), fn (Builder $q) => $q
                ->where('business_documents.status', config('documents.statuses.in_review'))
                ->where('business_documents.reviewer_user_id', $actor->getKey()))
            ->when($request->boolean('expiring'), fn (Builder $q) => $q
                ->whereNotNull('business_documents.expires_on')
                ->whereDate('business_documents.expires_on', '<=', now()->addDays($days)->toDateString()))
            ->when($request->boolean('review_due'), fn (Builder $q) => $q
                ->whereNotNull('business_documents.review_due_on')
                ->whereDate('business_documents.review_due_on', '<=', now()->addDays($reviewDays)->toDateString()));

        foreach (['project', 'task', 'ticket', 'employee'] as $type) {
            $query->when($request->integer($type) > 0, fn (Builder $q) => $q->whereIn(
                'business_documents.id',
                BusinessDocumentLink::query()->where('linkable_type', $type)->where('linkable_id', $request->integer($type))->select('business_document_id'),
            ));
        }
    }

    /** @return array<string, mixed> */
    private function rules(User $actor): array
    {
        return [
            'title' => ['required', 'string', 'max:255'],
            'description' => ['nullable', 'string', 'max:5000'],
            'document_type' => ['required', 'string', Rule::exists('document_types', 'slug')->where('is_active', true)],
            'category' => ['required', 'string', Rule::exists('document_categories', 'name')->where('is_active', true)],
            'tags' => ['nullable', 'string', 'max:500'],
            'document_date' => ['nullable', 'date'],
            'confidentiality' => ['nullable', Rule::in((array) config('documents.confidentiality'))],
            'owner_id' => ['nullable', 'integer', 'exists:users,id'],
            'organizational_unit_id' => ['nullable', 'integer', 'exists:organizational_units,id'],
            'reviewer_user_id' => ['nullable', 'integer', 'exists:users,id', $this->reviewerRule()],
            'expires_on' => ['nullable', 'date'],
            'review_due_on' => ['nullable', 'date'],
            // Link documents: only http(s) so a stored link can never become a javascript: URL.
            'url' => ['nullable', 'string', 'url:http,https', 'max:2000'],
        ];
    }

    /** A reviewer who cannot approve would leave the document stuck. */
    private function reviewerRule(): \Closure
    {
        return function (string $attribute, mixed $value, \Closure $fail): void {
            if ($value !== null && ! (User::query()->find($value)?->can('documents.approve') ?? false)) {
                $fail('That person cannot approve documents. Choose someone who has the document approval permission.');
            }
        };
    }

    /** @return array<string, mixed> */
    private function formOptions(User $actor): array
    {
        return [
            'types' => DocumentType::query()->where('is_active', true)->orderBy('name')->get(['id', 'name', 'slug']),
            'categories' => DocumentCategory::query()->where('is_active', true)->orderBy('name')->get(['id', 'name', 'slug']),
            'units' => OrganizationalUnit::query()->orderBy('name')->get(['id', 'name']),
            'users' => User::query()->activeWithAnyPermission(['documents.view', 'documents.upload', 'documents.update', 'documents.approve'])->orderBy('name')->limit(500)->get(['id', 'name']),
            'reviewers' => User::query()->activeWithAnyPermission(['documents.approve'])->orderBy('name')->limit(500)->get(['id', 'name']),
            'confidentiality' => (array) config('documents.confidentiality'),
            'canAssignOwner' => $actor->can('documents.update'),
            'canMarkConfidential' => true,
            'maxKb' => (int) config('documents.upload.max_kb'),
            'mimes' => (array) config('documents.upload.mimes'),
            'linkTypes' => $this->linker->types(),
            'linkTypeLabels' => $this->linker->labelsMap(),
        ];
    }

    /** @return list<array<string, mixed>> */
    private function linksOf(BusinessDocument $document, User $actor): array
    {
        return $document->links()->get()->map(function (BusinessDocumentLink $link) use ($actor): array {
            $class = $this->linker->modelClass($link->linkable_type);
            $record = $class ? $class::query()->find($link->linkable_id) : null;
            $visible = $record !== null && $this->linker->canAccess($actor, $link->linkable_type, $record);

            return [
                'id' => $link->id,
                'type' => $link->linkable_type,
                'type_label' => $this->linker->typeLabel($link->linkable_type),
                'label' => $visible ? $this->linker->label($link->linkable_type, $record) : 'A record you cannot open',
                'href' => $visible ? $this->linker->url($link->linkable_type, (int) $link->linkable_id) : null,
            ];
        })->all();
    }

    /** @return list<array<string, mixed>> */
    private function sharesOf(BusinessDocument $document): array
    {
        return ResourceShare::query()
            ->active()
            ->where('shareable_type', $document->getMorphClass())
            ->where('shareable_id', $document->getKey())
            ->with('permission:id,name')
            ->get()
            ->map(function (ResourceShare $s): array {
                $name = $s->grantee_type === ResourceShare::GRANTEE_USER
                    ? User::query()->whereKey($s->grantee_id)->value('name')
                    : OrganizationalUnit::query()->whereKey($s->grantee_id)->value('name');

                return [
                    'id' => $s->id,
                    'grantee' => $name ?? 'Removed',
                    'grantee_type' => $s->grantee_type === ResourceShare::GRANTEE_USER ? 'Person' : 'Department',
                    'permission' => $s->permission?->name === 'documents.download' ? 'View and download' : 'View',
                    'expires_at' => $s->expires_at?->toIso8601String(),
                ];
            })->all();
    }
}
