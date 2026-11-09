<?php

namespace App\Jobs\Crm;

use App\Models\User;
use App\Notifications\OperationalAlert;
use App\Services\Crm\SegmentExportService;
use App\Services\Crm\SegmentTableQuery;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Storage;

class ExportSegmentsJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $timeout = 300;

    public int $tries = 3;

    /**
     * @param  array{
     *     entity_type?: ?string,
     *     segment_type?: ?string,
     *     is_active?: ?string,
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

    public function handle(SegmentTableQuery $tableQuery, SegmentExportService $exportService): void
    {
        $query = $tableQuery->baseQuery($this->user);
        $query = $tableQuery->applyFilters($query, $this->filters);
        $query = $tableQuery->applySearch($query, $this->search);
        $query = $tableQuery->applyOrder($query, $this->sortColumn, $this->sortDirection);

        $filename = $this->customFilename ?? 'segments-export-'.now()->format('Y-m-d-His').'.'.$this->format;
        $directory = 'exports/segments';
        Storage::disk('local')->makeDirectory($directory);
        $filePath = $directory.'/'.$filename;
        $fullPath = Storage::disk('local')->path($filePath);

        if ($this->format === 'xlsx') {
            $exportService->writeXlsxToFile($query, $fullPath);
        } else {
            $exportService->writeCsvToFile($query, $fullPath);
        }

        $downloadUrl = route('crm.segments.export.download', ['filename' => $filename]);

        $this->user->notify(new OperationalAlert(
            title: 'Audience Segments Export Ready',
            message: "Your {$this->format} export of audience segments is ready for download.",
            actionUrl: $downloadUrl,
            actionText: 'Download Export',
            type: 'success',
        ));
    }
}
