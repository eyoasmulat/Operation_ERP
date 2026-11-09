<?php

namespace App\Jobs\Projects;

use App\Models\User;
use App\Notifications\OperationalAlert;
use App\Services\Projects\ProjectExportService;
use App\Services\Projects\ProjectTableQuery;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Storage;

class ExportProjectsJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $timeout = 300;

    public int $tries = 3;

    /**
     * @param  array{
     *     status?: ?string,
     *     priority?: ?string,
     *     unit?: ?int,
     *     mine?: bool,
     *     open?: bool,
     *     risk?: bool,
     *     archived?: bool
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

    public function handle(ProjectTableQuery $tableQuery, ProjectExportService $exportService): void
    {
        $query = $tableQuery->baseQuery($this->user);
        $query = $tableQuery->applyFilters($query, $this->filters, $this->user);
        $query = $tableQuery->applySearch($query, $this->search);
        $query = $tableQuery->applyOrder($query, $this->sortColumn, $this->sortDirection);

        $ext = strtolower($this->format) === 'xlsx' ? 'xlsx' : 'csv';
        $filename = $this->customFilename ?: 'projects-export-'.now()->format('Y-m-d-His').'.'.$ext;
        $relativeStoragePath = 'exports/'.$this->user->id.'/'.$filename;
        $absolutePath = Storage::disk('local')->path($relativeStoragePath);

        if ($ext === 'xlsx') {
            $exportService->writeXlsxToFile($query, $absolutePath);
        } else {
            $exportService->writeCsvToFile($query, $absolutePath);
        }

        $downloadUrl = route('projects.export.download', ['filename' => $filename]);

        $this->user->notify(new OperationalAlert(
            eventKey: 'project.export_ready',
            title: 'Projects Export Ready',
            body: "Your {$ext} export of projects is ready to download.",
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
