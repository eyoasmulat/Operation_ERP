<?php

namespace App\Console\Commands\Audit;

use App\Services\Audit\AuditAlertEvaluator;
use Illuminate\Console\Command;

class AuditEvaluateAlertsCommand extends Command
{
    protected $signature = 'audit:evaluate-alerts';

    protected $description = 'Check the audit alert rules and notify the people holding audit_alerts.manage';

    public function handle(AuditAlertEvaluator $evaluator): int
    {
        $this->info($evaluator->evaluate().' alert(s) raised.');

        return self::SUCCESS;
    }
}
