<?php

namespace App\Http\Controllers\Crm;

use App\Http\Controllers\Controller;
use App\Http\Requests\Crm\StoreLeadImportRequest;
use App\Jobs\Crm\ImportLeadsJob;
use App\Models\LeadImportBatch;
use App\Services\Crm\LeadImportService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

class LeadImportController extends Controller
{
    private const DISK = 'local';

    public function __construct(
        private readonly LeadImportService $imports,
    ) {}

    public function index(Request $request): Response
    {
        abort_unless($request->user()?->can('crm_leads.import') ?? false, 403);

        $batchId = $request->integer('batch_id');
        $activeBatch = null;

        if ($batchId > 0) {
            $batch = LeadImportBatch::query()->find($batchId);

            if ($batch !== null) {
                $activeBatch = $this->presentBatch($batch);
            }
        }

        $recentBatches = LeadImportBatch::query()
            ->with('creator:id,name')
            ->latest('id')
            ->limit(25)
            ->get()
            ->map(fn (LeadImportBatch $batch): array => [
                'id' => $batch->id,
                'batch_number' => $batch->batch_number,
                'original_filename' => $batch->original_filename,
                'status' => $batch->status,
                'total_rows' => $batch->total_rows,
                'created_rows' => $batch->created_rows,
                'committed_at' => $batch->committed_at?->toDateTimeString(),
                'created_at' => $batch->created_at?->toDateTimeString(),
                'creator_name' => $batch->creator?->name,
            ])
            ->values();

        return Inertia::render('crm/leads/import/index', [
            'activeBatch' => $activeBatch,
            'recentBatches' => $recentBatches,
        ]);
    }

    public function template(): StreamedResponse
    {
        return $this->imports->template();
    }

    public function preview(StoreLeadImportRequest $request): RedirectResponse
    {
        $batch = $this->imports->previewUpload($request->file('file'), $request->user());

        $message = $batch->error_rows === 0 && $batch->duplicate_rows === 0
            ? "Preview {$batch->batch_number}: all {$batch->total_rows} row(s) look ready to import."
            : "Preview {$batch->batch_number}: {$batch->valid_rows} ready, {$batch->error_rows} with errors, {$batch->duplicate_rows} duplicate(s).";

        return to_route('crm.leads.import.index', ['batch_id' => $batch->id])
            ->with('success', $message);
    }

    public function commit(Request $request, LeadImportBatch $batch): RedirectResponse
    {
        abort_unless($request->user()?->can('crm_leads.import') ?? false, 403);

        if (! $batch->canCommit()) {
            return back()->withErrors([
                'batch' => "Batch {$batch->batch_number} cannot be committed (status: {$batch->status}).",
            ]);
        }

        ImportLeadsJob::dispatch($batch->getKey(), $request->user()->getKey());

        return to_route('crm.leads.import.index', ['batch_id' => $batch->id])
            ->with('success', "Import job queued for batch {$batch->batch_number}.");
    }

    public function report(Request $request, LeadImportBatch $batch, string $type): StreamedResponse
    {
        abort_unless($request->user()?->can('crm_leads.import') ?? false, 403);

        $path = match ($type) {
            'errors' => $batch->error_report_path,
            'skipped' => $batch->skipped_report_path,
            default => null,
        };

        if ($path === null || ! Storage::disk(self::DISK)->exists($path)) {
            abort(404, 'Report file not found or not generated yet.');
        }

        $filename = $batch->batch_number.'-'.($type === 'skipped' ? 'skipped-duplicates' : 'errors').'.csv';

        return Storage::disk(self::DISK)->download($path, $filename, ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    /**
     * @return array<string, mixed>
     */
    private function presentBatch(LeadImportBatch $batch): array
    {
        $payload = (array) ($batch->payload_json ?? []);

        return [
            'id' => $batch->getKey(),
            'batch_number' => $batch->batch_number,
            'original_filename' => $batch->original_filename,
            'status' => $batch->status,
            'total_rows' => $batch->total_rows,
            'valid_rows' => $batch->valid_rows,
            'error_rows' => $batch->error_rows,
            'duplicate_rows' => $batch->duplicate_rows,
            'processed_rows' => $batch->processed_rows,
            'created_rows' => $batch->created_rows,
            'failure_reason' => $batch->failure_reason,
            'committed_at' => $batch->committed_at?->toDateTimeString(),
            'created_at' => $batch->created_at?->toDateTimeString(),
            'creator_name' => $batch->creator?->name,
            'errors' => array_values((array) ($payload['errors'] ?? [])),
            'duplicates' => array_values((array) ($payload['duplicates'] ?? [])),
            'warnings' => array_values((array) ($payload['warnings'] ?? [])),
            'ignored_columns' => array_values((array) ($payload['ignored_columns'] ?? [])),
            'truncated' => (array) ($payload['truncated'] ?? []),
            'has_error_report' => $batch->error_report_path !== null,
            'has_skipped_report' => $batch->skipped_report_path !== null,
        ];
    }
}
