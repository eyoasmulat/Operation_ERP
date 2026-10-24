<?php

namespace App\Console\Commands;

use App\Services\Crm\FollowUpReminderService;
use Illuminate\Console\Command;

class DispatchCrmFollowUpsCommand extends Command
{
    protected $signature = 'crm:dispatch-follow-ups';

    protected $description = 'Notify assignees of due CRM follow-ups and escalate overdue ones to the owner (once each).';

    public function handle(FollowUpReminderService $reminders): int
    {
        $r = $reminders->run();

        $this->info("Reminded: {$r['reminded']}, escalated: {$r['escalated']}, failed: {$r['failed']}.");

        return $r['failed'] > 0 ? self::FAILURE : self::SUCCESS;
    }
}
