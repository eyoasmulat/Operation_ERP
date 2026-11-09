<?php

namespace App\Http\Controllers\WeeklyPlans;

use App\Http\Controllers\Controller;
use App\Http\Requests\WeeklyPlans\WeeklyPlanReportTableFilterRequest;
use App\Jobs\WeeklyPlans\ExportWeeklyPlanReportsJob;
use App\Services\WeeklyPlans\WeeklyPlanReportExportService;
use App\Services\WeeklyPlans\WeeklyPlanReportTableQuery;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\StreamedResponse;

class WeeklyPlanReportExportController extends Controller
{
    public function export(
        WeeklyPlanReportTableFilterRequest $request,
        WeeklyPlanReportTableQuery $tableQuery,
        WeeklyPlanReportExportService $exportService
    ): StreamedResponse|RedirectResponse {
        $user = $request->user();
        abort_unless($user && $user->can('weekly_plans.view'), 403);

        $filters = $request->filters();
        $search = is_array($request->input('search'))
            ? ($request->input('search.value') ?: null)
            : ($request->input('search') ?: null);

        $format = strtolower((string) $request->input('format', 'csv')) === 'xlsx' ? 'xlsx' : 'csv';

        $query = $tableQuery->baseQuery($user);
        $query = $tableQuery->applyFilters($query, $filters);
        $query = $tableQuery->applySearch($query, $search);

        $shouldQueue = $request->boolean('queue');
        $count = (clone $query)->count();

        if ($shouldQueue || $count > 500) {
            ExportWeeklyPlanReportsJob::dispatch(
                user: $user,
                filters: $filters,
                search: $search,
                format: $format,
            );

            return back()->with('success', "Your weekly plan report export ({$format}) has been queued. You will be notified when it is ready.");
        }

        $filename = 'weekly-plan-reports-export-'.now()->format('Y-m-d-His').'.'.$format;

        if ($format === 'xlsx') {
            return $exportService->streamXlsx($query, $filename);
        }

        return $exportService->streamCsv($query, $filename);
    }

    public function download(string $filename): BinaryFileResponse
    {
        $user = request()->user();
        abort_unless($user && $user->can('weekly_plans.view'), 403);

        $path = 'exports/'.$user->id.'/'.$filename;
        abort_unless(Storage::disk('local')->exists($path), 404);

        return response()->download(Storage::disk('local')->path($path))->deleteFileAfterSend();
    }
}
