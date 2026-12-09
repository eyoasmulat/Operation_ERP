<?php

namespace App\Console\Commands;

use App\Services\Projects\ProjectTaskEscalationService;
use Illuminate\Console\Command;

class CheckOperationsMonitoringSlas extends Command
{
    protected $signature = 'operations:check-monitoring-slas';

    protected $description = 'Send idempotent reminders for stale monitored items (3+ days) and unanswered Operations questions (24h+).';

    public function handle(ProjectTaskEscalationService $escalations): int
    {
        $result = $escalations->checkStaleAndOverdueSlas();

        $this->info("Checked Operations Monitoring SLAs: {$result['stale_notified']} stale reminder(s), {$result['overdue_questions_notified']} overdue question alert(s).");

        return self::SUCCESS;
    }
}
