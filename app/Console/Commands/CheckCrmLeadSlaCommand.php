<?php

namespace App\Console\Commands;

use App\Services\Crm\LeadSlaMonitorService;
use Illuminate\Console\Command;

class CheckCrmLeadSlaCommand extends Command
{
    protected $signature = 'crm:check-lead-sla';

    protected $description = 'Detect breached lead first-response SLAs and stale leads, sending notifications and emails.';

    public function handle(LeadSlaMonitorService $monitor): int
    {
        $result = $monitor->run();
        $this->info("Lead SLA alerts sent — breached: {$result['breached_alerted']}, stale: {$result['stale_alerted']}.");

        return self::SUCCESS;
    }
}
