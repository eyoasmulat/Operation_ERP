<?php

namespace App\Console\Commands;

use App\Services\Tickets\TicketService;
use Illuminate\Console\Command;

class AutoCloseResolvedTicketsCommand extends Command
{
    protected $signature = 'tickets:auto-close-resolved {--days= : Override configured auto-close days threshold}';

    protected $description = 'Automatically close tickets that have remained in resolved status past the configured threshold.';

    public function handle(TicketService $ticketService): int
    {
        $daysOption = $this->option('days');
        $days = $daysOption !== null && $daysOption !== '' ? (int) $daysOption : null;

        $closed = $ticketService->autoCloseResolvedTickets($days);

        $this->info("Auto-closed {$closed} resolved ticket(s).");

        return self::SUCCESS;
    }
}
