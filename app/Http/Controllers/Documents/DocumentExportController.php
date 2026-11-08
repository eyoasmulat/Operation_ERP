<?php

namespace App\Http\Controllers\Documents;

use App\Http\Controllers\Controller;
use App\Http\Requests\Documents\DocumentTableFilterRequest;
use App\Jobs\Documents\ExportDocumentsJob;
use App\Services\Documents\DocumentExportService;
use App\Services\Documents\DocumentTableQuery;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\StreamedResponse;

class DocumentExportController extends Controller
{
    public function __invoke(
        DocumentTableFilterRequest $request,
        DocumentTableQuery $tableQuery,
        DocumentExportService $exportService
    ): StreamedResponse|RedirectResponse {
        $actor = $request->user();
        abort_unless($actor->can('documents.view'), 403);

        $filters = $request->filters();
        $search = is_array($request->input('search'))
            ? ($request->input('search.value') ?: null)
            : ($request->input('search') ?: null);

        $format = strtolower((string) $request->input('format', 'csv')) === 'xlsx' ? 'xlsx' : 'csv';

        $query = $tableQuery->baseQuery($actor);
        $query = $tableQuery->applyFilters($query, $filters, $actor);
        $query = $tableQuery->applySearch($query, $search);

        $shouldQueue = $request->boolean('queue');
        $count = (clone $query)->count();

        if ($shouldQueue || $count > 500) {
            ExportDocumentsJob::dispatch(
                user: $actor,
                filters: $filters,
                search: $search,
                format: $format,
            );

            return back()->with('success', "Your document export ({$format}) has been queued. You will be notified when it is ready.");
        }

        $filename = 'documents-export-'.now()->format('Y-m-d-His').'.'.$format;

        if ($format === 'xlsx') {
            return $exportService->streamXlsx($query, $filename);
        }

        return $exportService->streamCsv($query, $filename);
    }

    public function download(string $filename): BinaryFileResponse
    {
        $user = auth()->user();
        abort_unless($user, 403);
        abort_unless($user->can('documents.view'), 403);

        $sanitized = basename($filename);
        $relativeStoragePath = 'exports/'.$user->id.'/'.$sanitized;

        abort_unless(Storage::disk('local')->exists($relativeStoragePath), 404, 'Export file not found or expired.');

        return response()->download(
            Storage::disk('local')->path($relativeStoragePath),
            $sanitized
        );
    }
}
