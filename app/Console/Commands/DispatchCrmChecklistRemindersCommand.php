<?php

namespace App\Console\Commands;

use App\Services\Crm\SchoolChecklistReminderService;
use Illuminate\Console\Command;

class DispatchCrmChecklistRemindersCommand extends Command
{
    protected $signature = 'crm:dispatch-checklist-reminders';

    protected $description = 'Notify responsible users of school checklist items entering their reminder window (once each).';

    public function handle(SchoolChecklistReminderService $reminders): int
    {
        $r = $reminders->run();

        $this->info("Reminded: {$r['reminded']}, skipped: {$r['skipped']}, failed: {$r['failed']}.");

        return $r['failed'] > 0 ? self::FAILURE : self::SUCCESS;
    }
}
