<?php

namespace App\Console\Commands;

use App\Services\Tickets\TicketService;
use Illuminate\Console\Command;

class CheckTicketSlaCommand extends Command
{
    protected $signature = 'tickets:check-sla';

    protected $description = 'Scan open tickets for SLA breaches, mark breached status, and dispatch alerts.';

    public function handle(TicketService $ticketService): int
    {
        $this->info('Checking open tickets for SLA breaches...');

        $breached = $ticketService->checkSlaBreaches();

        $this->info("Completed SLA check. Newly breached tickets: {$breached}.");

        return self::SUCCESS;
    }
}
