<?php

namespace App\Http\Controllers\Crm;

use App\Http\Controllers\Controller;
use App\Http\Requests\Crm\CrmTicketTableFilterRequest;
use App\Jobs\Crm\ExportCrmTicketsJob;
use App\Services\Crm\CrmTicketExportService;
use App\Services\Crm\CrmTicketService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

class CrmTicketExportController extends Controller
{
    public const QUEUE_THRESHOLD = 500;

    public function export(
        CrmTicketTableFilterRequest $request,
        CrmTicketService $ticketService,
        CrmTicketExportService $exportService
    ): StreamedResponse|JsonResponse|RedirectResponse {
        $actor = $request->user();
        if ($actor && ! ($actor->can('tickets.view') || $actor->can('crm_customers.view'))) {
            abort(403);
        }

        $filters = $request->filters();
        $format = strtolower((string) $request->query('format', 'csv')) === 'xlsx' ? 'xlsx' : 'csv';

        $query = $ticketService->query($filters, $actor);
        $count = (clone $query)->count();

        if ($count > self::QUEUE_THRESHOLD || $request->boolean('queue')) {
            ExportCrmTicketsJob::dispatch(
                user: $actor,
                filters: $filters,
                format: $format,
            );

            if ($request->wantsJson()) {
                return response()->json([
                    'queued' => true,
                    'message' => 'Your export is being processed in the background. You will receive a notification when it is ready.',
                ]);
            }

            return back()->with('success', 'Tickets export queued. You will be notified when download is ready.');
        }

        $filename = 'crm-tickets-export-'.now()->format('Y-m-d-His').'.'.$format;

        if ($format === 'xlsx') {
            return $exportService->streamXlsx($query, $filename);
        }

        return $exportService->streamCsv($query, $filename);
    }

    public function download(Request $request, string $filename): StreamedResponse
    {
        $actor = $request->user();
        if ($actor && ! ($actor->can('tickets.view') || $actor->can('crm_customers.view'))) {
            abort(403);
        }

        $path = 'exports/crm-tickets/'.$filename;
        abort_unless(Storage::disk('local')->exists($path), 404);

        return Storage::disk('local')->download($path);
    }
}
