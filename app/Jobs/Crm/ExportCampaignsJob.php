<?php

namespace App\Jobs\Crm;

use App\Models\User;
use App\Notifications\OperationalAlert;
use App\Services\Crm\CampaignExportService;
use App\Services\Crm\CampaignTableQuery;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Storage;

class ExportCampaignsJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $timeout = 300;

    public int $tries = 3;

    /**
     * @param  array{
     *     status?: ?string,
     *     type?: ?string,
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

    public function handle(CampaignTableQuery $tableQuery, CampaignExportService $exportService): void
    {
        $query = $tableQuery->baseQuery($this->user);
        $query = $tableQuery->applyFilters($query, $this->filters);
        $query = $tableQuery->applySearch($query, $this->search);
        $query = $tableQuery->applyOrder($query, $this->sortColumn, $this->sortDirection);

        $filename = $this->customFilename ?? 'campaigns-export-'.now()->format('Y-m-d-His').'.'.$this->format;
        $directory = 'exports/campaigns';
        Storage::disk('local')->makeDirectory($directory);
        $filePath = $directory.'/'.$filename;
        $fullPath = Storage::disk('local')->path($filePath);

        if ($this->format === 'xlsx') {
            $exportService->writeXlsxToFile($query, $fullPath);
        } else {
            $exportService->writeCsvToFile($query, $fullPath);
        }

        $downloadUrl = route('crm.campaigns.export.download', ['filename' => $filename]);

        $this->user->notify(new OperationalAlert(
            title: 'Campaigns Export Ready',
            message: "Your {$this->format} export of campaigns is ready for download.",
            actionUrl: $downloadUrl,
            actionText: 'Download Export',
            type: 'success',
        ));
    }
}
