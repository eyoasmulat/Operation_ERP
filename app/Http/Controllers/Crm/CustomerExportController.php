<?php

namespace App\Http\Controllers\Crm;

use App\Http\Controllers\Controller;
use App\Http\Requests\Crm\CustomerTableFilterRequest;
use App\Jobs\Crm\ExportCustomersJob;
use App\Models\Customer;
use App\Services\Crm\CustomerExportService;
use App\Services\Crm\CustomerTableQuery;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\StreamedResponse;

class CustomerExportController extends Controller
{
    public function __invoke(
        CustomerTableFilterRequest $request,
        CustomerTableQuery $tableQuery,
        CustomerExportService $exportService
    ): StreamedResponse|RedirectResponse {
        $this->authorize('viewAny', Customer::class);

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
            ExportCustomersJob::dispatch(
                user: $request->user(),
                filters: $filters,
                search: $search,
                format: $format,
            );

            return back()->with('success', "Your customer export ({$format}) has been queued. You will be notified when it is ready.");
        }

        $filename = 'customers-export-'.now()->format('Y-m-d-His').'.'.$format;

        if ($format === 'xlsx') {
            return $exportService->streamXlsx($query, $filename);
        }

        return $exportService->streamCsv($query, $filename);
    }

    public function download(string $filename): BinaryFileResponse
    {
        $this->authorize('viewAny', Customer::class);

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

