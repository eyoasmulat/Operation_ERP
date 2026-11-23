<?php

namespace App\Policies\Finance;

use App\Models\FinanceJournalEntry;
use App\Models\User;

class FinanceJournalEntryPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->can('finance_accounts.view');
    }

    public function view(User $user, FinanceJournalEntry $journalEntry): bool
    {
        return $user->can('finance_accounts.view');
    }
}
