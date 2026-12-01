<?php

namespace App\Console\Commands;

use App\Services\Finance\FinanceNotificationService;
use Illuminate\Console\Command;

class FinanceDispatchDueReminders extends Command
{
    protected $signature = 'finance:dispatch-due-reminders';

    protected $description = 'Dispatch overdue customer invoice and upcoming/overdue vendor bill reminders';

    public function handle(FinanceNotificationService $notifications): int
    {
        $counts = $notifications->dispatchDueReminders();

        $this->info(sprintf(
            'Finance reminders processed: %d overdue invoice(s), %d bill(s) due soon, %d overdue bill(s).',
            $counts['invoices_notified'],
            $counts['bills_due_soon'],
            $counts['bills_overdue'],
        ));

        return self::SUCCESS;
    }
}
