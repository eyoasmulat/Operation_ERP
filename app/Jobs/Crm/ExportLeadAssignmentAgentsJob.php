<?php

namespace App\Jobs\Crm;

use App\Models\User;
use App\Notifications\OperationalAlert;
use App\Services\Crm\LeadAssignmentAgentExportService;
use App\Services\Crm\LeadAssignmentAgentTableQuery;
use App\Services\Crm\LeadAssignmentService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Storage;

class ExportLeadAssignmentAgentsJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $timeout = 300;

    public int $tries = 3;

    /**
     * @param  array{
     *     status?: ?string
     * }  $filters
     */
    public function __construct(
        public readonly User $user,
        public readonly array $filters,
        public readonly ?string $search = null,
        public readonly ?string $sortColumn = null,
        public readonly string $sortDirection = 'asc',
        public readonly string $format = 'csv',
        public readonly ?string $customFilename = null,
    ) {}

    public function handle(
        LeadAssignmentAgentTableQuery $tableQuery,
        LeadAssignmentAgentExportService $exportService,
        LeadAssignmentService $assignmentService
    ): void {
        $defaultCap = $assignmentService->maxActiveLeads();
        $query = $tableQuery->baseQuery();
        $query = $tableQuery->applyFilters($query, $this->filters, $defaultCap);
        $query = $tableQuery->applySearch($query, $this->search);
        $query = $tableQuery->applyOrder($query, $this->sortColumn, $this->sortDirection);

        $ext = strtolower($this->format) === 'xlsx' ? 'xlsx' : 'csv';
        $filename = $this->customFilename ?: 'agent-capacities-'.now()->format('Y-m-d-His').'.'.$ext;
        $relativeStoragePath = 'exports/'.$this->user->id.'/'.$filename;
        $absolutePath = Storage::disk('local')->path($relativeStoragePath);

        if ($ext === 'xlsx') {
            $exportService->writeXlsxToFile($query, $absolutePath);
        } else {
            $exportService->writeCsvToFile($query, $absolutePath);
        }

        $this->user->notify(new OperationalAlert(
            title: 'Agent Capacities Export Ready',
            message: "Your {$ext} export has completed.",
            actionUrl: route('crm.leads.assignment.agents.export.download', ['filename' => $filename]),
            actionText: 'Download Export',
        ));
    }
}
