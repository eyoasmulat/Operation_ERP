<?php

namespace App\Http\Controllers\Crm;

use App\Http\Controllers\Controller;
use App\Http\Requests\Crm\LeadAssignmentAgentTableFilterRequest;
use App\Jobs\Crm\ExportLeadAssignmentAgentsJob;
use App\Services\Crm\LeadAssignmentAgentExportService;
use App\Services\Crm\LeadAssignmentAgentTableQuery;
use App\Services\Crm\LeadAssignmentService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\StreamedResponse;

class LeadAssignmentAgentExportController extends Controller
{
    public function export(
        LeadAssignmentAgentTableFilterRequest $request,
        LeadAssignmentAgentTableQuery $tableQuery,
        LeadAssignmentAgentExportService $exportService,
        LeadAssignmentService $assignmentService
    ): StreamedResponse|RedirectResponse {
        $actor = $request->user();
        abort_unless(
            $actor && (
                $actor->can('crm_leads.manage') ||
                $actor->can('crm_settings.manage') ||
                $actor->can('crm_leads.edit')
            ),
            403
        );

        $defaultCap = $assignmentService->maxActiveLeads();
        $filters = $request->filters();
        $search = is_array($request->input('search'))
            ? ($request->input('search.value') ?: null)
            : ($request->input('search') ?: null);

        $format = strtolower((string) $request->input('format', 'csv')) === 'xlsx' ? 'xlsx' : 'csv';

        $query = $tableQuery->baseQuery();
        $query = $tableQuery->applyFilters($query, $filters, $defaultCap);
        $query = $tableQuery->applySearch($query, $search);

        $shouldQueue = $request->boolean('queue');
        $count = (clone $query)->count();

        if ($shouldQueue || $count > 500) {
            ExportLeadAssignmentAgentsJob::dispatch(
                user: $actor,
                filters: $filters,
                search: $search,
                format: $format,
            );

            return back()->with('success', "Your agent capacities export ({$format}) has been queued. You will be notified when it is ready.");
        }

        $filename = 'agent-capacities-'.now()->format('Y-m-d-His').'.'.$format;

        if ($format === 'xlsx') {
            return $exportService->streamXlsx($query, $filename);
        }

        return $exportService->streamCsv($query, $filename);
    }

    public function download(string $filename): BinaryFileResponse
    {
        $actor = request()->user();
        abort_unless(
            $actor && (
                $actor->can('crm_leads.manage') ||
                $actor->can('crm_settings.manage') ||
                $actor->can('crm_leads.edit')
            ),
            403
        );

        $path = 'exports/'.$actor->id.'/'.$filename;
        abort_unless(Storage::disk('local')->exists($path), 404);

        return response()->download(Storage::disk('local')->path($path))->deleteFileAfterSend();
    }
}
