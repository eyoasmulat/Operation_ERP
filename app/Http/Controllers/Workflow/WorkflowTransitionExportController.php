<?php

namespace App\Http\Controllers\Workflow;

use App\Http\Controllers\Controller;
use App\Http\Requests\Workflow\WorkflowTransitionTableFilterRequest;
use App\Jobs\Workflow\ExportWorkflowTransitionsJob;
use App\Services\Workflow\WorkflowService;
use App\Services\Workflow\WorkflowTransitionExportService;
use App\Services\Workflow\WorkflowTransitionTableQuery;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\StreamedResponse;

class WorkflowTransitionExportController extends Controller
{
    public function export(
        WorkflowTransitionTableFilterRequest $request,
        string $type,
        WorkflowTransitionTableQuery $tableQuery,
        WorkflowTransitionExportService $exportService
    ): StreamedResponse|RedirectResponse {
        $user = $request->user();
        abort_unless($user && ($user->can('workflow.view') || ($type === 'lead' && $user->can('crm_leads.manage_settings'))), 403);
        abort_unless(isset(WorkflowService::TYPES[$type]), 404);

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
            ExportWorkflowTransitionsJob::dispatch(
                user: $user,
                type: $type,
                filters: $filters,
                search: $search,
                format: $format,
            );

            return back()->with('success', "Your workflow transitions export ({$format}) has been queued. You will be notified when it is ready.");
        }

        $filename = 'workflow-transitions-'.$type.'-'.now()->format('Y-m-d-His').'.'.$format;

        if ($format === 'xlsx') {
            return $exportService->streamXlsx($query, $filename);
        }

        return $exportService->streamCsv($query, $filename);
    }

    public function download(string $type, string $filename): BinaryFileResponse
    {
        $user = request()->user();
        abort_unless($user && $user->can('workflow.view'), 403);

        $path = 'exports/'.$user->id.'/'.$filename;
        abort_unless(Storage::disk('local')->exists($path), 404);

        return response()->download(Storage::disk('local')->path($path))->deleteFileAfterSend();
    }
}
