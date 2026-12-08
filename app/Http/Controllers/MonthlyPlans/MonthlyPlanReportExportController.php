<?php

namespace App\Http\Controllers\MonthlyPlans;

use App\Http\Controllers\Controller;
use App\Http\Requests\MonthlyPlans\MonthlyPlanReportTableFilterRequest;
use App\Jobs\MonthlyPlans\ExportMonthlyPlanReportsJob;
use App\Services\MonthlyPlans\MonthlyPlanReportExportService;
use App\Services\MonthlyPlans\MonthlyPlanReportTableQuery;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\StreamedResponse;

class MonthlyPlanReportExportController extends Controller
{
    public function export(
        MonthlyPlanReportTableFilterRequest $request,
        MonthlyPlanReportTableQuery $tableQuery,
        MonthlyPlanReportExportService $exportService
    ): StreamedResponse|RedirectResponse {
        $user = $request->user();
        abort_unless($user && $user->can('monthly_plans.view'), 403);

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
            ExportMonthlyPlanReportsJob::dispatch(
                user: $user,
                filters: $filters,
                search: $search,
                format: $format,
            );

            return back()->with('success', "Your monthly plan report export ({$format}) has been queued. You will be notified when it is ready.");
        }

        $filename = 'monthly-plan-reports-export-'.now()->format('Y-m-d-His').'.'.$format;

        if ($format === 'xlsx') {
            return $exportService->streamXlsx($query, $filename);
        }

        return $exportService->streamCsv($query, $filename);
    }

    public function download(string $filename): BinaryFileResponse
    {
        $user = request()->user();
        abort_unless($user && $user->can('monthly_plans.view'), 403);

        $path = 'exports/'.$user->id.'/'.$filename;
        abort_unless(Storage::disk('local')->exists($path), 404);

        return response()->download(Storage::disk('local')->path($path))->deleteFileAfterSend();
    }
}
