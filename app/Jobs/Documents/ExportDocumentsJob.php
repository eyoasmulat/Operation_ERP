<?php

namespace App\Jobs\Documents;

use App\Models\User;
use App\Notifications\OperationalAlert;
use App\Services\Documents\DocumentExportService;
use App\Services\Documents\DocumentTableQuery;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Storage;

class ExportDocumentsJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $timeout = 300;

    public int $tries = 3;

    /**
     * @param  array{
     *     type?: ?string,
     *     category?: ?string,
     *     status?: ?string,
     *     unit?: ?int,
     *     owner?: ?int,
     *     mine?: bool,
     *     awaiting?: bool,
     *     expiring?: bool,
     *     review_due?: bool,
     *     archived_only?: bool,
     *     project?: ?int,
     *     task?: ?int,
     *     ticket?: ?int,
     *     employee?: ?int
     * }  $filters
     */
    public function __construct(
        public readonly User $user,
        public readonly array $filters,
        public readonly ?string $search = null,
        public readonly ?string $sortColumn = null,
        public readonly string $sortDirection = 'desc',
        public readonly string $format = 'csv',
        public readonly ?string $customFilename = null,
    ) {}

    public function handle(DocumentTableQuery $tableQuery, DocumentExportService $exportService): void
    {
        $query = $tableQuery->baseQuery($this->user);
        $query = $tableQuery->applyFilters($query, $this->filters, $this->user);
        $query = $tableQuery->applySearch($query, $this->search);
        $query = $tableQuery->applyOrder($query, $this->sortColumn, $this->sortDirection);

        $ext = strtolower($this->format) === 'xlsx' ? 'xlsx' : 'csv';
        $filename = $this->customFilename ?: 'documents-export-'.now()->format('Y-m-d-His').'.'.$ext;
        $relativeStoragePath = 'exports/'.$this->user->id.'/'.$filename;
        $absolutePath = Storage::disk('local')->path($relativeStoragePath);

        if ($ext === 'xlsx') {
            $exportService->writeXlsxToFile($query, $absolutePath);
        } else {
            $exportService->writeCsvToFile($query, $absolutePath);
        }

        $downloadUrl = route('documents.export.download', ['filename' => $filename]);

        $this->user->notify(new OperationalAlert(
            eventKey: 'document.export_ready',
            title: 'Documents Export Ready',
            body: "Your {$ext} export of documents is ready to download.",
            url: $downloadUrl,
            meta: [
                'filename' => $filename,
                'format' => $ext,
                'download_url' => $downloadUrl,
            ],
            channels: ['database'],
        ));
    }
}

