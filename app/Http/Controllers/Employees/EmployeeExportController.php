<?php

namespace App\Http\Controllers\Employees;

use App\Http\Controllers\Controller;
use App\Http\Requests\Employees\EmployeeTableFilterRequest;
use App\Jobs\Employees\ExportEmployeesJob;
use App\Models\EmployeeProfile;
use App\Services\Employees\EmployeeExportService;
use App\Services\Employees\EmployeeTableQuery;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\StreamedResponse;

class EmployeeExportController extends Controller
{
    public function __invoke(
        EmployeeTableFilterRequest $request,
        EmployeeTableQuery $tableQuery,
        EmployeeExportService $exportService
    ): StreamedResponse|RedirectResponse {
        $actor = $request->user();
        $format = (string) $request->input('format', 'csv');
        $filters = $request->filters();
        $search = $request->input('search.value');
        if (! is_string($search) || $search === '') {
            $search = is_string($request->input('search')) ? $request->input('search') : '';
        }

        if ($request->boolean('queue')) {
            $exportId = (string) Str::uuid();
            ExportEmployeesJob::dispatch(
                $actor,
                $filters,
                $search && is_string($search) ? $search : null,
                $format,
                $exportId
            );

            return back()->with('success', 'Employee export has been queued. You will be notified when it is ready.');
        }

        $query = $tableQuery->baseQuery($actor);
        $tableQuery->applyFilters($query, $filters, $actor);
        if ($search && is_string($search)) {
            $tableQuery->applySearch($query, $search);
        }

        $query->orderBy('full_name');

        $filename = 'employees-export-'.now()->format('Y-m-d-His').'.'.$format;

        if ($format === 'xlsx') {
            return $exportService->streamXlsx($query, $filename);
        }

        return $exportService->streamCsv($query, $filename);
    }

    public function download(string $filename): BinaryFileResponse
    {
        $actor = auth()->user();
        abort_unless($actor, 403);
        abort_unless($actor->can('viewAny', EmployeeProfile::class), 403);

        $sanitized = basename($filename);
        $path = storage_path('app/exports/'.$sanitized);

        abort_unless(file_exists($path), 404, 'Export file not found.');

        return response()->download($path, $sanitized);
    }
}
