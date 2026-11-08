<?php

namespace App\Http\Controllers\Crm;

use App\Http\Controllers\Controller;
use App\Http\Requests\Crm\SegmentTableFilterRequest;
use App\Jobs\Crm\ExportSegmentsJob;
use App\Models\CrmSegment;
use App\Services\Crm\SegmentExportService;
use App\Services\Crm\SegmentTableQuery;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

class SegmentExportController extends Controller
{
    public const QUEUE_THRESHOLD = 500;

    public function export(
        SegmentTableFilterRequest $request,
        SegmentTableQuery $tableQuery,
        SegmentExportService $exportService
    ): StreamedResponse|JsonResponse|RedirectResponse {
        $user = $request->user();
        $this->authorize('viewAny', CrmSegment::class);

        $filters = $request->filters();
        $search = $request->input('search.value');
        if (! is_string($search) || $search === '') {
            $search = is_string($request->input('search')) ? $request->input('search') : null;
        }
        $sortColumn = $request->query('sort');
        $sortDirection = $request->query('direction', 'desc');
        $format = strtolower((string) $request->query('format', 'csv')) === 'xlsx' ? 'xlsx' : 'csv';

        $query = $tableQuery->baseQuery($user);
        $query = $tableQuery->applyFilters($query, $filters);
        $query = $tableQuery->applySearch($query, $search);
        $query = $tableQuery->applyOrder($query, $sortColumn, $sortDirection);

        $count = (clone $query)->count();

        if ($count > self::QUEUE_THRESHOLD || $request->boolean('queue')) {
            ExportSegmentsJob::dispatch(
                user: $user,
                filters: $filters,
                search: $search,
                sortColumn: $sortColumn,
                sortDirection: $sortDirection,
                format: $format,
            );

            if ($request->wantsJson()) {
                return response()->json([
                    'queued' => true,
                    'message' => 'Your export is being processed in the background. You will receive a notification when it is ready.',
                ]);
            }

            return back()->with('success', 'Segments export queued. You will be notified when download is ready.');
        }

        $filename = 'segments-export-'.now()->format('Y-m-d-His').'.'.$format;

        if ($format === 'xlsx') {
            return $exportService->streamXlsx($query, $filename);
        }

        return $exportService->streamCsv($query, $filename);
    }

    public function download(Request $request, string $filename): StreamedResponse
    {
        $this->authorize('viewAny', CrmSegment::class);

        $path = 'exports/segments/'.$filename;
        abort_unless(Storage::disk('local')->exists($path), 404);

        return Storage::disk('local')->download($path);
    }
}
