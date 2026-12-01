<?php

namespace App\Http\Controllers\Finance;

use App\Http\Controllers\Controller;
use App\Models\FinanceFiscalYear;
use App\Models\FinanceImportBatch;
use App\Services\Finance\FinanceLegacyImportService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

class FinanceLegacyImportController extends Controller
{
    public function __construct(
        private readonly FinanceLegacyImportService $imports,
    ) {}

    public function index(Request $request): Response
    {
        $fiscalYears = FinanceFiscalYear::query()
            ->orderByDesc('starts_on')
            ->get()
            ->map(fn (FinanceFiscalYear $fy): array => [
                'id' => $fy->id,
                'name' => $fy->name,
                'starts_on' => $fy->starts_on->toDateString(),
                'ends_on' => $fy->ends_on->toDateString(),
                'status' => $fy->status->value,
                'legacy_gross_turnover' => $fy->legacy_gross_turnover !== null ? (float) $fy->legacy_gross_turnover : null,
                'legacy_final_tax_amount' => $fy->legacy_final_tax_amount !== null ? (float) $fy->legacy_final_tax_amount : null,
            ])
            ->values();

        $previewBatchId = $request->integer('batch_id');
        $activeBatch = null;

        if ($previewBatchId > 0) {
            $batch = FinanceImportBatch::query()->with('creator:id,name')->find($previewBatchId);
            if ($batch !== null) {
                $payload = (array) ($batch->payload_json ?? []);
                $activeBatch = [
                    'id' => $batch->id,
                    'batch_number' => $batch->batch_number,
                    'import_type' => $batch->import_type,
                    'original_filename' => $batch->original_filename,
                    'total_rows' => $batch->total_rows,
                    'valid_rows' => $batch->valid_rows,
                    'error_rows' => $batch->error_rows,
                    'status' => $batch->status,
                    'committed_at' => $batch->committed_at?->toDateTimeString(),
                    'rows' => array_slice(array_values((array) ($payload['rows'] ?? [])), 0, 100),
                    'errors' => array_values((array) ($payload['errors'] ?? [])),
                    'summary' => (array) ($payload['summary'] ?? []),
                    'commit_result' => $payload['commit_result'] ?? null,
                ];
            }
        }

        $recentBatches = FinanceImportBatch::query()
            ->with('creator:id,name')
            ->latest('id')
            ->limit(25)
            ->get()
            ->map(fn (FinanceImportBatch $b): array => [
                'id' => $b->id,
                'batch_number' => $b->batch_number,
                'import_type' => $b->import_type,
                'original_filename' => $b->original_filename,
                'total_rows' => $b->total_rows,
                'valid_rows' => $b->valid_rows,
                'error_rows' => $b->error_rows,
                'status' => $b->status,
                'committed_at' => $b->committed_at?->toDateTimeString(),
                'created_at' => $b->created_at?->toDateTimeString(),
                'creator_name' => $b->creator?->name,
            ])
            ->values();

        return Inertia::render('finance/migration-import/index', [
            'fiscalYears' => $fiscalYears,
            'importTypes' => $this->imports->supportedTypes(),
            'activeBatch' => $activeBatch,
            'recentBatches' => $recentBatches,
            'can' => [
                'manage' => $request->user()->can('finance_settings.manage'),
            ],
        ]);
    }

    public function updateTaxBaseline(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'fiscal_year_id' => ['required', 'integer', 'exists:finance_fiscal_years,id'],
            'legacy_gross_turnover' => ['nullable', 'numeric', 'min:0'],
            'legacy_final_tax_amount' => ['nullable', 'numeric', 'min:0'],
        ]);

        $fy = FinanceFiscalYear::query()->findOrFail((int) $validated['fiscal_year_id']);

        $this->imports->updateFiscalYearBaseline(
            fiscalYear: $fy,
            legacyGrossTurnover: $validated['legacy_gross_turnover'] !== null && $validated['legacy_gross_turnover'] !== ''
                ? (float) $validated['legacy_gross_turnover']
                : null,
            legacyFinalTaxAmount: $validated['legacy_final_tax_amount'] !== null && $validated['legacy_final_tax_amount'] !== ''
                ? (float) $validated['legacy_final_tax_amount']
                : null,
            actor: $request->user(),
        );

        return back()->with('success', "Legacy prior-year tax baseline saved for {$fy->name}.");
    }

    public function template(Request $request, string $type): StreamedResponse
    {
        $format = strtolower((string) $request->query('format', 'csv')) === 'xlsx' ? 'xlsx' : 'csv';

        return $this->imports->downloadTemplate($type, $format);
    }

    public function preview(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'import_type' => ['required', 'string', Rule::in($this->imports->validTypeKeys())],
            'file' => ['required', 'file', 'max:10240'],
        ]);

        $file = $request->file('file');
        $ext = strtolower($file->getClientOriginalExtension() ?: '');
        if (! in_array($ext, ['csv', 'txt', 'xlsx'], true)) {
            return back()->withErrors([
                'file' => 'Please upload a .csv or .xlsx spreadsheet file.',
            ]);
        }

        $batch = $this->imports->previewUpload(
            type: (string) $validated['import_type'],
            file: $file,
            actor: $request->user(),
        );

        $message = $batch->error_rows === 0
            ? "Dry-run preview {$batch->batch_number} ready: {$batch->valid_rows} valid row(s), 0 errors."
            : "Dry-run preview {$batch->batch_number} found {$batch->error_rows} error(s) — please review before importing.";

        return to_route('finance.migration-import.index', ['batch_id' => $batch->id])
            ->with($batch->error_rows === 0 ? 'success' : 'warning', $message);
    }

    public function commit(Request $request, FinanceImportBatch $batch): RedirectResponse
    {
        $committed = $this->imports->commitBatch($batch, $request->user());

        return to_route('finance.migration-import.index', ['batch_id' => $committed->id])
            ->with('success', "Import batch {$committed->batch_number} committed successfully ({$committed->valid_rows} row(s) imported).");
    }

    public function cancel(FinanceImportBatch $batch): RedirectResponse
    {
        if ($batch->status === 'committed') {
            return back()->withErrors([
                'batch' => 'Committed import batches cannot be deleted.',
            ]);
        }

        $number = $batch->batch_number;
        $batch->delete();

        return to_route('finance.migration-import.index')
            ->with('success', "Preview batch {$number} discarded.");
    }
}
