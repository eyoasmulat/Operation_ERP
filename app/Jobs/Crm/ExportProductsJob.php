<?php

namespace App\Jobs\Crm;

use App\Models\User;
use App\Notifications\OperationalAlert;
use App\Services\Crm\ProductExportService;
use App\Services\Crm\ProductTableQuery;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Storage;

class ExportProductsJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $timeout = 300;

    public int $tries = 3;

    /**
     * @param  array{
     *     status?: ?string,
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

    public function handle(ProductTableQuery $tableQuery, ProductExportService $exportService): void
    {
        $query = $tableQuery->baseQuery($this->user);
        $query = $tableQuery->applyFilters($query, $this->filters);
        $query = $tableQuery->applySearch($query, $this->search);
        $query = $tableQuery->applyOrder($query, $this->sortColumn, $this->sortDirection);

        $filename = $this->customFilename ?? 'products-export-'.now()->format('Y-m-d-His').'.'.$this->format;
        $directory = 'exports/products';
        Storage::disk('local')->makeDirectory($directory);
        $filePath = $directory.'/'.$filename;
        $fullPath = Storage::disk('local')->path($filePath);

        if ($this->format === 'xlsx') {
            $exportService->writeXlsxToFile($query, $fullPath);
        } else {
            $exportService->writeCsvToFile($query, $fullPath);
        }

        $downloadUrl = route('crm.products.export.download', ['filename' => $filename]);

        $this->user->notify(new OperationalAlert(
            title: 'Products Export Ready',
            message: "Your {$this->format} export of products is ready for download.",
            actionUrl: $downloadUrl,
            actionText: 'Download Export',
            type: 'success',
        ));
    }
}
