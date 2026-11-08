<?php

namespace App\Http\Controllers\Crm;

use App\Http\Controllers\Controller;
use App\Http\Requests\Crm\OpportunityTableFilterRequest;
use App\Jobs\Crm\ExportOpportunitiesJob;
use App\Models\Opportunity;
use App\Services\Crm\OpportunityExportService;
use App\Services\Crm\OpportunityTableQuery;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\StreamedResponse;

class OpportunityExportController extends Controller
{
    public function __invoke(
        OpportunityTableFilterRequest $request,
        OpportunityTableQuery $tableQuery,
        OpportunityExportService $exportService
    ): StreamedResponse|RedirectResponse {
        $this->authorize('viewAny', Opportunity::class);

        $filters = $request->filters();
        $search = is_array($request->input('search'))
            ? ($request->input('search.value') ?: null)
            : ($request->input('search') ?: null);

        $format = strtolower((string) $request->input('format', 'csv')) === 'xlsx' ? 'xlsx' : 'csv';

        $query = $tableQuery->baseQuery($request->user());
        $query = $tableQuery->applyFilters($query, $filters);
        $query = $tableQuery->applySearch($query, $search);

        $shouldQueue = $request->boolean('queue');
        $count = (clone $query)->count();

        if ($shouldQueue || $count > 500) {
            ExportOpportunitiesJob::dispatch(
                user: $request->user(),
                filters: $filters,
                search: $search,
                format: $format,
            );

            return back()->with('success', "Your opportunity export ({$format}) has been queued. You will be notified when it is ready.");
        }

        $filename = 'opportunities-export-'.now()->format('Y-m-d-His').'.'.$format;

        if ($format === 'xlsx') {
            return $exportService->streamXlsx($query, $filename);
        }

        return $exportService->streamCsv($query, $filename);
    }

    public function download(string $filename): BinaryFileResponse
    {
        $this->authorize('viewAny', Opportunity::class);

        $user = auth()->user();
        abort_unless($user, 403);

        $sanitized = basename($filename);
        $relativeStoragePath = 'exports/'.$user->id.'/'.$sanitized;

        abort_unless(Storage::disk('local')->exists($relativeStoragePath), 404, 'Export file not found or expired.');

        return response()->download(
            Storage::disk('local')->path($relativeStoragePath),
            $sanitized
        );
    }
}

