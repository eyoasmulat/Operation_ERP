<?php

namespace App\Jobs\Workflow;

use App\Models\User;
use App\Notifications\OperationalAlert;
use App\Services\Workflow\WorkflowTransitionExportService;
use App\Services\Workflow\WorkflowTransitionTableQuery;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Storage;

class ExportWorkflowTransitionsJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $timeout = 300;

    public int $tries = 3;

    /**
     * @param  array{
     *     from?: ?string,
     *     to?: ?string
     * }  $filters
     */
    public function __construct(
        public readonly User $user,
        public readonly string $type,
        public readonly array $filters,
        public readonly ?string $search = null,
        public readonly ?string $sortColumn = null,
        public readonly string $sortDirection = 'asc',
        public readonly string $format = 'csv',
        public readonly ?string $customFilename = null,
    ) {}

    public function handle(WorkflowTransitionTableQuery $tableQuery, WorkflowTransitionExportService $exportService): void
    {
        $query = $tableQuery->baseQuery($this->type);
        $query = $tableQuery->applyFilters($query, $this->filters);
        $query = $tableQuery->applySearch($query, $this->search);
        $query = $tableQuery->applyOrder($query, $this->sortColumn, $this->sortDirection);

        $ext = strtolower($this->format) === 'xlsx' ? 'xlsx' : 'csv';
        $filename = $this->customFilename ?: 'workflow-transitions-'.$this->type.'-'.now()->format('Y-m-d-His').'.'.$ext;
        $relativeStoragePath = 'exports/'.$this->user->id.'/'.$filename;
        $absolutePath = Storage::disk('local')->path($relativeStoragePath);

        if ($ext === 'xlsx') {
            $exportService->writeXlsxToFile($query, $absolutePath);
        } else {
            $exportService->writeCsvToFile($query, $absolutePath);
        }

        $this->user->notify(new OperationalAlert(
            title: 'Workflow Transitions Export Ready',
            message: "Your {$this->type} ({$ext}) export has completed.",
            actionUrl: route('workflow.transitions.export.download', ['type' => $this->type, 'filename' => $filename]),
            actionText: 'Download Export',
        ));
    }
}
