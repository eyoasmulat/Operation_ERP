<?php

namespace App\Jobs\Employees;

use App\Models\User;
use App\Services\Employees\EmployeeExportService;
use App\Services\Employees\EmployeeTableQuery;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;

class ExportEmployeesJob implements ShouldQueue
{
    use InteractsWithQueue, Queueable, SerializesModels;

    /**
     * @param  array{
     *     status?: ?string,
     *     unit?: ?int,
     *     archived?: bool
     * }  $filters
     */
    public function __construct(
        public readonly User $actor,
        public readonly array $filters,
        public readonly ?string $search,
        public readonly string $format,
        public readonly string $exportId
    ) {}

    public function handle(
        EmployeeTableQuery $tableQuery,
        EmployeeExportService $exportService
    ): void {
        $query = $tableQuery->baseQuery($this->actor);
        $tableQuery->applyFilters($query, $this->filters, $this->actor);
        if ($this->search) {
            $tableQuery->applySearch($query, $this->search);
        }

        $query->orderBy('full_name');

        $filename = $exportService->filenamePrefix().'-'.$this->exportId.'.'.$this->format;
        $path = storage_path('app/exports/'.$filename);

        if (! is_dir(dirname($path))) {
            mkdir(dirname($path), 0755, true);
        }

        if ($this->format === 'xlsx') {
            $exportService->writeXlsxToFile($query, $path);
        } else {
            $exportService->writeCsvToFile($query, $path);
        }
    }
}
