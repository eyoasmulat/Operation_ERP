<?php

namespace App\Http\Controllers\Crm;

use App\Http\Controllers\Controller;
use App\Http\Requests\Crm\LeadTableFilterRequest;
use App\Jobs\Crm\ExportLeadsJob;
use App\Models\Lead;
use App\Services\Crm\LeadExportService;
use App\Services\Crm\LeadTableQuery;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

class LeadExportController extends Controller
{
    /**
     * Threshold where exports are processed via background queue.
     */
    public const QUEUE_THRESHOLD = 500;

    public function export(
        LeadTableFilterRequest $request,
        LeadTableQuery $tableQuery,
        LeadExportService $exportService
    ): StreamedResponse|JsonResponse|RedirectResponse {
        $user = $request->user();
        $this->authorize('viewAny', Lead::class);

        $filters = $request->filters();
        $search = is_array($request->input('search'))
            ? ($request->input('search.value') ?: null)
            : ($request->input('search') ?: null);
        $sortColumn = $request->query('sort');
        $sortDirection = $request->query('direction', 'desc');
        $format = strtolower((string) $request->query('format', 'csv')) === 'xlsx' ? 'xlsx' : 'csv';

        $query = $tableQuery->baseQuery($user);
        $query = $tableQuery->applyFilters($query, $filters, $user);
        $query = $tableQuery->applySearch($query, $search);
        $query = $tableQuery->applyOrder($query, $sortColumn, $sortDirection);

        $count = (clone $query)->count();

        // If dataset exceeds threshold or client requested background queuing
        if ($count > self::QUEUE_THRESHOLD || $request->boolean('queue')) {
            ExportLeadsJob::dispatch(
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
                    'count' => $count,
                    'message' => "Your export of {$count} leads is being processed in the background. You will receive a notification with the download link once ready.",
                ]);
            }

            return back()->with('status', "Your export of {$count} leads has been queued. You will be notified when it is ready.");
        }

        $filename = 'leads-'.now()->format('Y-m-d-His').'.'.$format;

        if ($format === 'xlsx') {
            return $exportService->streamXlsx($query, $filename);
        }

        return $exportService->streamCsv($query, $filename);
    }

    public function download(Request $request, string $filename): StreamedResponse
    {
        $user = $request->user();
        $this->authorize('viewAny', Lead::class);

        $cleanFilename = basename($filename);
        $relativeStoragePath = 'exports/'.$user->id.'/'.$cleanFilename;

        if (! Storage::disk('local')->exists($relativeStoragePath)) {
            abort(404, 'Export file not found or expired.');
        }

        return Storage::disk('local')->download($relativeStoragePath, $cleanFilename);
    }
}
