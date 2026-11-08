<?php

namespace App\Jobs\Attendance;

use App\Models\User;
use App\Notifications\OperationalAlert;
use App\Services\Attendance\AttendanceExportService;
use App\Services\Attendance\AttendanceTableQuery;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Storage;

class ExportAttendanceJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $timeout = 300;

    public int $tries = 3;

    /**
     * @param  array{
     *     date?: ?string,
     *     month?: ?string,
     *     employee?: ?int,
     *     unit?: ?int,
     *     schedule?: ?int,
     *     status?: ?string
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

    public function handle(AttendanceTableQuery $tableQuery, AttendanceExportService $exportService): void
    {
        $query = $tableQuery->baseQuery($this->user);
        $query = $tableQuery->applyFilters($query, $this->filters, $this->user);
        $query = $tableQuery->applySearch($query, $this->search);
        $query = $tableQuery->applyOrder($query, $this->sortColumn, $this->sortDirection);

        $ext = strtolower($this->format) === 'xlsx' ? 'xlsx' : 'csv';
        $filename = $this->customFilename ?: 'attendance-export-'.now()->format('Y-m-d-His').'.'.$ext;
        $relativeStoragePath = 'exports/'.$this->user->id.'/'.$filename;
        $absolutePath = Storage::disk('local')->path($relativeStoragePath);

        if ($ext === 'xlsx') {
            $exportService->writeXlsxToFile($query, $absolutePath);
        } else {
            $exportService->writeCsvToFile($query, $absolutePath);
        }

        $downloadUrl = route('attendance.export.download', ['filename' => $filename]);

        $this->user->notify(new OperationalAlert(
            eventKey: 'attendance.export_ready',
            title: 'Attendance Records Export Ready',
            body: "Your {$ext} export of attendance records is ready to download.",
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
