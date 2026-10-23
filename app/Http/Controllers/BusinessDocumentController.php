<?php

namespace App\Http\Controllers;

use App\Models\BusinessDocument;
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
    public const TYPES = ['project_plan', 'policy', 'sop', 'meeting_minutes', 'spreadsheet', 'pdf', 'image', 'report', 'contract', 'other'];
    public const CATEGORIES = ['General', 'Finance', 'Human Resources', 'Operations', 'Projects', 'Legal', 'Compliance', 'Administration', 'Technical'];

    public function index(Request $request): Response
    {
        abort_unless($request->user()->can('documents.view'), 403);
        return Inertia::render('documents/index', [
            'types' => self::TYPES,
            'categories' => self::CATEGORIES,
            'owners' => User::query()->orderBy('name')->get(['id', 'name']),
            'filters' => ['type' => (string) $request->query('type', ''), 'category' => (string) $request->query('category', ''), 'owner' => (string) $request->query('owner', '')],
            'can' => [
                'upload' => $request->user()->can('documents.upload'),
                'update' => $request->user()->can('documents.update'),
                'delete' => $request->user()->can('documents.delete'),
                'download' => $request->user()->can('documents.download'),
            ],
        ]);
    }

    public function data(Request $request): JsonResponse
    {
        $actor = $request->user();
        abort_unless($actor->can('documents.view'), 403);
        $query = BusinessDocument::query()->with(['owner:id,name', 'uploader:id,name']);
        if (! $actor->can('documents.view_all')) $query->where('owner_id', $actor->id);
        $query->when($request->filled('type'), fn (Builder $q) => $q->where('document_type', $request->string('type')->toString()))
            ->when($request->filled('category'), fn (Builder $q) => $q->where('category', $request->string('category')->toString()))
            ->when($request->filled('owner') && $actor->can('documents.view_all'), fn (Builder $q) => $q->where('owner_id', $request->integer('owner')));

        return DataTables::eloquent($query)
            ->editColumn('title', function (BusinessDocument $d): string {
                $details = $d->description ? '<span class="block text-xs text-muted-foreground">'.e($d->description).'</span>' : '';
                $tags = is_array($d->tags) && count($d->tags) ? '<span class="block text-xs text-muted-foreground">'.e(implode(', ', $d->tags)).'</span>' : '';
                return '<span class="font-semibold">'.e($d->title).'</span>'.$details.$tags;
            })
            ->filterColumn('title', function ($q, string $keyword): void {
                $like = '%'.mb_strtolower($keyword).'%';
                $q->where(function ($nested) use ($like): void {
                    $nested->whereRaw('LOWER(title) LIKE ?', [$like])->orWhereRaw('LOWER(original_name) LIKE ?', [$like]);
                });
            })
            ->addColumn('owner', fn (BusinessDocument $d) => e($d->owner?->name ?? 'Unknown'))
            ->addColumn('file', fn (BusinessDocument $d) => '<span class="font-medium">'.e($d->original_name).'</span><span class="block text-xs text-muted-foreground">'.number_format($d->size / 1024, 1).' KB</span>')
            ->addColumn('actions', function (BusinessDocument $d) use ($actor): string {
                $html = '<div class="flex justify-end gap-2">';
                if ($actor->can('documents.download')) $html .= '<a class="text-sm font-semibold text-primary underline" href="'.route('documents.download', $d).'">Download</a>';
                if ($actor->can('documents.update')) $html .= '<button class="text-sm font-semibold text-primary underline" data-action="edit" data-id="'.$d->id.'" data-title="'.e($d->title).'" data-description="'.e($d->description ?? '').'" data-category="'.e($d->category).'" data-type="'.e($d->document_type).'" data-owner="'.$d->owner_id.'">Edit</button>';
                if ($actor->can('documents.delete')) $html .= '<button class="text-sm font-semibold text-destructive underline" data-action="delete" data-id="'.$d->id.'">Archive</button>';
                return $html.'</div>';
            })
            ->editColumn('document_type', fn (BusinessDocument $d) => ucwords(str_replace('_', ' ', $d->document_type)))
            ->editColumn('created_at', fn (BusinessDocument $d) => $d->created_at?->format('Y-m-d') ?? '—')
            ->rawColumns(['title', 'file', 'actions'])
            ->only(['title', 'file', 'document_type', 'category', 'owner', 'created_at', 'actions'])
            ->toJson();
    }

    public function store(Request $request): RedirectResponse
    {
        abort_unless($request->user()->can('documents.upload'), 403);
        $data = $request->validate([
            'title' => ['required', 'string', 'max:255'], 'description' => ['nullable', 'string', 'max:5000'],
            'document_type' => ['required', Rule::in(self::TYPES)], 'category' => ['required', Rule::in(self::CATEGORIES)],
            'owner_id' => ['nullable', 'integer', 'exists:users,id'], 'tags' => ['nullable', 'string', 'max:500'],
            'file' => ['required', 'file', 'max:20480', 'mimes:pdf,doc,docx,xls,xlsx,csv,ppt,pptx,txt,rtf,odt,ods,odp,jpg,jpeg,png,gif,webp,svg'],
        ]);
        $actor = $request->user();
        $ownerId = $actor->can('documents.update') && ! empty($data['owner_id']) ? (int) $data['owner_id'] : $actor->id;
        $file = $request->file('file');
        $path = $file->store('business-documents', 'local');
        BusinessDocument::create([
            'title' => $data['title'], 'description' => $data['description'] ?? null, 'document_type' => $data['document_type'],
            'category' => $data['category'], 'tags' => isset($data['tags']) ? array_values(array_filter(array_map('trim', explode(',', $data['tags'])))) : [],
            'path' => $path, 'original_name' => $file->getClientOriginalName(), 'mime_type' => $file->getMimeType(), 'size' => $file->getSize(),
            'owner_id' => $ownerId, 'uploaded_by' => $actor->id,
        ]);
        return back()->with('status', 'Document uploaded successfully.');
    }

    public function update(Request $request, BusinessDocument $document): RedirectResponse
    {
        abort_unless($request->user()->can('documents.update'), 403);
        abort_unless($request->user()->can('documents.view_all') || $document->owner_id === $request->user()->id, 403);
        $data = $request->validate([
            'title' => ['required', 'string', 'max:255'], 'description' => ['nullable', 'string', 'max:5000'],
            'document_type' => ['required', Rule::in(self::TYPES)], 'category' => ['required', Rule::in(self::CATEGORIES)],
            'owner_id' => ['required', 'integer', 'exists:users,id'],
        ]);
        $document->update($data);
        return back()->with('status', 'Document details updated.');
    }

    public function download(Request $request, BusinessDocument $document): StreamedResponse
    {
        abort_unless($request->user()->can('documents.download'), 403);
        abort_unless($request->user()->can('documents.view_all') || $document->owner_id === $request->user()->id, 403);
        abort_unless(Storage::disk('local')->exists($document->path), 404);
        return Storage::disk('local')->download($document->path, $document->original_name);
    }

    public function destroy(Request $request, BusinessDocument $document): RedirectResponse
    {
        abort_unless($request->user()->can('documents.delete'), 403);
        abort_unless($request->user()->can('documents.view_all') || $document->owner_id === $request->user()->id, 403);
        $document->delete();
        return back()->with('status', 'Document archived. The file is retained.');
    }
}
