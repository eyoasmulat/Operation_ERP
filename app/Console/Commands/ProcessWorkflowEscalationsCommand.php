<?php

namespace App\Console\Commands;

use App\Services\Workflow\WorkflowEngine;
use Illuminate\Console\Command;

class ProcessWorkflowEscalationsCommand extends Command
{
    protected $signature = 'workflow:process-escalations';

    protected $description = 'Send reminders for workflow review steps that exceeded their configured time.';

    public function handle(WorkflowEngine $engine): int
    {
        $result = $engine->processDueEscalations();

        $this->info("Notified: {$result['notified']}, failed: {$result['failed']}.");

        return $result['failed'] > 0 ? self::FAILURE : self::SUCCESS;
    }
}
