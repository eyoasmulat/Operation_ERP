<?php

namespace App\Console\Commands\Notifications;

use App\Services\Notifications\ReminderScanner;
use Illuminate\Console\Command;

class DispatchRemindersCommand extends Command
{
    protected $signature = 'notifications:dispatch-reminders';

    protected $description = 'Scan for upcoming deadlines, overdue work, meetings, and expiry reminders';

    public function handle(ReminderScanner $scanner): int
    {
        $sent = $scanner->run();
        $this->info("Notification reminder scan finished ({$sent} subject(s) processed).");

        return self::SUCCESS;
    }
}
