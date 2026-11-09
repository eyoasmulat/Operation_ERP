<?php

namespace App\Jobs\Crm;

use App\Models\User;
use App\Notifications\OperationalAlert;
use App\Services\Crm\CrmTicketExportService;
use App\Services\Crm\CrmTicketService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Storage;

class ExportCrmTicketsJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $timeout = 300;

    public int $tries = 3;

    /**
     * @param  array<string, mixed>  $filters
     */
    public function __construct(
        public readonly User $user,
        public readonly array $filters,
        public readonly string $format = 'csv',
        public readonly ?string $customFilename = null,
    ) {}

    public function handle(CrmTicketService $ticketService, CrmTicketExportService $exportService): void
    {
        $query = $ticketService->query($this->filters, $this->user);

        $filename = $this->customFilename ?? 'crm-tickets-export-'.now()->format('Y-m-d-His').'.'.$this->format;
        $directory = 'exports/crm-tickets';
        Storage::disk('local')->makeDirectory($directory);
        $filePath = $directory.'/'.$filename;
        $fullPath = Storage::disk('local')->path($filePath);

        if ($this->format === 'xlsx') {
            $exportService->writeXlsxToFile($query, $fullPath);
        } else {
            $exportService->writeCsvToFile($query, $fullPath);
        }

        $downloadUrl = route('crm.tickets.export.download', ['filename' => $filename]);

        $this->user->notify(new OperationalAlert(
            title: 'CRM Tickets Export Ready',
            message: "Your {$this->format} export of CRM tickets is ready for download.",
            actionUrl: $downloadUrl,
            actionText: 'Download Export',
            type: 'success',
        ));
    }
}
