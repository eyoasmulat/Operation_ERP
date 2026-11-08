<?php

namespace App\Jobs\Crm;

use App\Models\User;
use App\Notifications\OperationalAlert;
use App\Services\Crm\LeadAssignmentHistoryExportService;
use App\Services\Crm\LeadAssignmentHistoryTableQuery;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Storage;

class ExportLeadAssignmentHistoryJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $timeout = 300;

    public int $tries = 3;

    /**
     * @param  array{
     *     strategy?: ?string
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

    public function handle(
        LeadAssignmentHistoryTableQuery $tableQuery,
        LeadAssignmentHistoryExportService $exportService
    ): void {
        $query = $tableQuery->baseQuery();
        $query = $tableQuery->applyFilters($query, $this->filters);
        $query = $tableQuery->applySearch($query, $this->search);
        $query = $tableQuery->applyOrder($query, $this->sortColumn, $this->sortDirection);

        $ext = strtolower($this->format) === 'xlsx' ? 'xlsx' : 'csv';
        $filename = $this->customFilename ?: 'assignment-history-'.now()->format('Y-m-d-His').'.'.$ext;
        $relativeStoragePath = 'exports/'.$this->user->id.'/'.$filename;
        $absolutePath = Storage::disk('local')->path($relativeStoragePath);

        if ($ext === 'xlsx') {
            $exportService->writeXlsxToFile($query, $absolutePath);
        } else {
            $exportService->writeCsvToFile($query, $absolutePath);
        }

        $this->user->notify(new OperationalAlert(
            title: 'Assignment History Export Ready',
            message: "Your {$ext} export has completed.",
            actionUrl: route('crm.leads.assignment.history.export.download', ['filename' => $filename]),
            actionText: 'Download Export',
        ));
    }
}
