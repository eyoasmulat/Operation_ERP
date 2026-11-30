<?php

namespace App\Http\Controllers\Settings;

use App\Http\Controllers\Controller;
use App\Http\Requests\Settings\LookupTableFilterRequest;
use App\Jobs\Settings\ExportLookupsJob;
use App\Services\Settings\LookupExportService;
use App\Services\Settings\LookupTableQuery;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\StreamedResponse;

class LookupExportController extends Controller
{
    public function export(
        LookupTableFilterRequest $request,
        string $type,
        LookupTableQuery $tableQuery,
        LookupExportService $exportService
    ): StreamedResponse|RedirectResponse {
        $user = $request->user();
        abort_unless($user, 403);
        abort_unless(isset(LookupController::TYPES[$type]), 404);
        abort_unless(LookupController::canAccessType($user, $type), 403);

        $filters = $request->filters();
        $search = is_array($request->input('search'))
            ? ($request->input('search.value') ?: null)
            : ($request->input('search') ?: null);

        $format = strtolower((string) $request->input('format', 'csv')) === 'xlsx' ? 'xlsx' : 'csv';

        $query = $tableQuery->baseQuery($type);
        $query = $tableQuery->applyFilters($query, $filters);
        $query = $tableQuery->applySearch($query, $search);

        $shouldQueue = $request->boolean('queue');
        $count = (clone $query)->count();

        if ($shouldQueue || $count > 500) {
            ExportLookupsJob::dispatch(
                user: $user,
                type: $type,
                filters: $filters,
                search: $search,
                format: $format,
            );

            return back()->with('success', "Your lookup export ({$format}) has been queued. You will be notified when it is ready.");
        }

        $filename = 'lookups-'.$type.'-'.now()->format('Y-m-d-His').'.'.$format;

        if ($format === 'xlsx') {
            return $exportService->streamXlsx($query, $filename);
        }

        return $exportService->streamCsv($query, $filename);
    }

    public function download(string $type, string $filename): BinaryFileResponse
    {
        $user = request()->user();
        abort_unless($user, 403);

        $path = 'exports/'.$user->id.'/'.$filename;
        abort_unless(Storage::disk('local')->exists($path), 404);

        return response()->download(Storage::disk('local')->path($path))->deleteFileAfterSend();
    }
}
