<?php

namespace App\Http\Controllers\Meetings;

use App\Http\Controllers\Controller;
use App\Http\Requests\Meetings\MeetingTableFilterRequest;
use App\Jobs\Meetings\ExportMeetingsJob;
use App\Models\Meeting;
use App\Services\Meetings\MeetingExportService;
use App\Services\Meetings\MeetingTableQuery;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\StreamedResponse;

class MeetingExportController extends Controller
{
    public function __invoke(
        MeetingTableFilterRequest $request,
        MeetingTableQuery $tableQuery,
        MeetingExportService $exportService
    ): StreamedResponse|RedirectResponse {
        $this->authorize('viewAny', Meeting::class);

        $filters = $request->filters();
        $search = is_array($request->input('search'))
            ? ($request->input('search.value') ?: null)
            : ($request->input('search') ?: null);

        $format = strtolower((string) $request->input('format', 'csv')) === 'xlsx' ? 'xlsx' : 'csv';

        $query = $tableQuery->baseQuery($request->user());
        $query = $tableQuery->applyFilters($query, $filters, $request->user());
        $query = $tableQuery->applySearch($query, $search);

        $shouldQueue = $request->boolean('queue');
        $count = (clone $query)->count();

        if ($shouldQueue || $count > 500) {
            ExportMeetingsJob::dispatch(
                user: $request->user(),
                filters: $filters,
                search: $search,
                format: $format,
            );

            return back()->with('success', "Your meeting export ({$format}) has been queued. You will be notified when it is ready.");
        }

        $filename = 'meetings-export-'.now()->format('Y-m-d-His').'.'.$format;

        if ($format === 'xlsx') {
            return $exportService->streamXlsx($query, $filename);
        }

        return $exportService->streamCsv($query, $filename);
    }

    public function download(string $filename): BinaryFileResponse
    {
        $this->authorize('viewAny', Meeting::class);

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
